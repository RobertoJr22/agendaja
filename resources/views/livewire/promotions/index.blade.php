<?php

use App\Models\PromoType;
use App\Models\Promotion;
use App\Support\Alerts;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Promoções do dono: escolhe um tipo que a equipa do AgendaJá oferece e diz a oferta.
 * A equipa revê, escreve a publicidade, aprova e avisa os clientes.
 */
new #[Title('Promoções')] class extends Component {
    public ?int $typeId = null;
    public ?int $editingId = null;

    public string $offer = '';
    public string $conditions = '';
    public int $validDays = 7;
    public string $startsOn = '';
    public string $endsOn = '';
    public string $ownerNote = '';

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function promotions()
    {
        return $this->business->promotions()->with('type')
            ->orderByRaw("case status when 'pending' then 0 when 'active' then 1 when 'paused' then 2 when 'rejected' then 3 else 4 end")
            ->latest()->get();
    }

    /** Tipos que ainda pode pedir (um aberto de cada tipo). */
    #[Computed]
    public function types()
    {
        $taken = $this->promotions->filter(fn (Promotion $p) => in_array($p->status, ['pending', 'active', 'paused'], true))->pluck('promo_type_id');

        return PromoType::query()->active()->ordered()->whereNotIn('id', $taken)->get();
    }

    #[Computed]
    public function type(): ?PromoType
    {
        return $this->typeId ? PromoType::query()->find($this->typeId) : null;
    }

    public function choose(int $typeId): void
    {
        $type = PromoType::query()->active()->findOrFail($typeId);
        $this->reset('editingId', 'offer', 'conditions', 'startsOn', 'endsOn', 'ownerNote');
        $this->resetValidation();
        $this->typeId = $type->id;
        $this->validDays = 7;
        if ($type->mechanic === 'limited') {
            $this->startsOn = today()->toDateString();
            $this->endsOn = today()->addDays(7)->toDateString();
        }
        Flux::modal('promo-form')->show();
    }

    public function edit(int $id): void
    {
        $p = $this->mine($id);
        abort_if($p->status === 'ended', 403);

        $this->resetValidation();
        $this->editingId = $p->id;
        $this->typeId = $p->promo_type_id;
        $this->offer = $p->offer;
        $this->conditions = (string) $p->conditions;
        $this->validDays = $p->valid_days ?: 7;
        $this->startsOn = (string) $p->starts_on?->toDateString();
        $this->endsOn = (string) $p->ends_on?->toDateString();
        $this->ownerNote = (string) $p->owner_note;
        Flux::modal('promo-form')->show();
    }

    public function save(): void
    {
        $type = $this->type;
        abort_unless($type, 404);
        $limited = $type->mechanic === 'limited';

        $this->validate([
            'offer' => ['required', 'string', 'min:3', 'max:120'],
            'conditions' => ['nullable', 'string', 'max:300'],
            'validDays' => [Rule::requiredIf($type->mechanic === 'birthday'), 'integer', Rule::in(Promotion::BIRTHDAY_DAYS)],
            'startsOn' => [Rule::requiredIf($limited), 'nullable', 'date', 'after_or_equal:today'],
            'endsOn' => [Rule::requiredIf($limited), 'nullable', 'date', 'after_or_equal:startsOn', 'before_or_equal:'.today()->addDays(90)->toDateString()],
            'ownerNote' => ['nullable', 'string', 'max:500'],
        ], [
            'offer.required' => 'Diga qual é a oferta.',
            'endsOn.before_or_equal' => 'Uma promoção pode durar até 90 dias.',
            'startsOn.after_or_equal' => 'A promoção não pode começar no passado.',
            'endsOn.after_or_equal' => 'O fim tem de ser depois do início.',
        ]);

        $data = [
            'promo_type_id' => $type->id,
            'offer' => trim($this->offer),
            'conditions' => trim($this->conditions) ?: null,
            'valid_days' => $type->mechanic === 'birthday' ? $this->validDays : null,
            'starts_on' => $limited ? $this->startsOn : null,
            'ends_on' => $limited ? $this->endsOn : null,
            'owner_note' => trim($this->ownerNote) ?: null,
            'status' => 'pending',
            'reject_reason' => null,
        ];

        if ($this->editingId) {
            $p = $this->mine($this->editingId);
            abort_if($p->status === 'ended', 403);
            $p->update($data); // qualquer mudança volta à equipa
        } else {
            abort_if($this->business->promotions()->open()->where('promo_type_id', $type->id)->exists(), 422, 'Já tem uma promoção deste tipo.');
            $p = $this->business->promotions()->create($data);
        }

        Alerts::admins('gift', 'Promoção para rever: '.$this->business->name, $type->name.' · '.$p->offer, route('admin.promotions'));

        Flux::modal('promo-form')->close();
        $this->reset('typeId', 'editingId');
        unset($this->promotions, $this->types);
        Flux::toast(variant: 'success', text: 'Enviado à equipa do AgendaJá. Avisamos quando estiver publicada.');
    }

    public function pause(int $id): void
    {
        $p = $this->mine($id);
        abort_unless($p->status === 'active', 403);
        $p->forceFill(['status' => 'paused'])->save();
        unset($this->promotions);
    }

    /** Voltar a ativar: só a que a equipa já aprovou (e ainda não acabou). */
    public function resume(int $id): void
    {
        $p = $this->mine($id);
        abort_unless($p->status === 'paused' && $p->approved_at, 403);
        $p->forceFill(['status' => 'active'])->save();
        unset($this->promotions);
    }

    public function end(int $id): void
    {
        $p = $this->mine($id);
        abort_unless(in_array($p->status, ['active', 'paused'], true), 403);
        $p->forceFill(['status' => 'ended'])->save();
        unset($this->promotions, $this->types);
    }

    /** Apagar: as que nunca valeram (em análise ou recusadas) e as terminadas. */
    public function remove(int $id): void
    {
        $p = $this->mine($id);
        abort_unless(in_array($p->status, ['pending', 'rejected', 'ended'], true), 403);
        $p->delete();
        unset($this->promotions, $this->types);
    }

    private function mine(int $id): Promotion
    {
        return $this->business->promotions()->with('type')->findOrFail($id);
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="animate-fade-up">
        <flux:heading size="xl" class="!font-extrabold">Promoções</flux:heading>
        <flux:text class="mt-1 max-w-xl">Escolha um tipo e diga qual é a oferta. A equipa do AgendaJá revê, escreve a publicidade e avisa os clientes por si. A oferta fica apontada em cada marcação; aplica-a quando o cliente pagar.</flux:text>
    </div>

    @if ($this->promotions->isNotEmpty())
        <section class="space-y-3">
            <flux:heading size="lg">As suas promoções</flux:heading>
            @foreach ($this->promotions as $p)
                <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-start" wire:key="promo-{{ $p->id }}">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300">
                        <flux:icon :name="$p->type->icon()" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{ $p->type->name }}</span>
                            <flux:badge size="sm" :color="$p->statusColor()">{{ $p->statusLabel() }}</flux:badge>
                        </div>
                        <p class="mt-1 text-sm">🎁 {{ $p->offer }} <span class="text-zinc-500">· {{ $p->whenLine() }}</span></p>
                        @if ($p->conditions)
                            <p class="mt-0.5 text-xs text-zinc-500">{{ $p->conditions }}</p>
                        @endif
                        @if ($p->status === 'pending')
                            <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">A equipa do AgendaJá está a preparar a publicidade. Costuma demorar menos de um dia.</p>
                        @elseif ($p->status === 'rejected')
                            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-200"><strong>Motivo:</strong> {{ $p->reject_reason }}</p>
                        @elseif ($p->isLive() && $p->headline)
                            <p class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">Os clientes veem: <strong>{{ $p->title() }}</strong>{{ $p->text ? ' — '.$p->text : '' }}</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-1">
                        @if ($p->status !== 'ended')
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $p->id }})">{{ $p->status === 'rejected' ? 'Corrigir' : 'Editar' }}</flux:button>
                        @endif
                        @if ($p->status === 'active' && $p->isLive())
                            <flux:button size="sm" variant="ghost" icon="pause" wire:click="pause({{ $p->id }})">Pausar</flux:button>
                        @endif
                        @if ($p->status === 'paused' && $p->approved_at)
                            <flux:button size="sm" variant="ghost" icon="play" wire:click="resume({{ $p->id }})">Retomar</flux:button>
                        @endif
                        @if (in_array($p->status, ['active', 'paused'], true))
                            <flux:button size="sm" variant="ghost" icon="stop" wire:click="end({{ $p->id }})" wire:confirm="Terminar esta promoção? Deixa de aparecer aos clientes.">Terminar</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $p->id }})" wire:confirm="Apagar esta promoção?">Apagar</flux:button>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    <section class="space-y-3">
        <flux:heading size="lg">{{ $this->promotions->isEmpty() ? 'Escolha uma promoção' : 'Criar outra promoção' }}</flux:heading>
        @if ($this->types->isEmpty())
            <flux:text>Já usa todos os tipos de promoção disponíveis. A equipa do AgendaJá junta novos tipos de vez em quando.</flux:text>
        @else
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($this->types as $type)
                    <button type="button" wire:click="choose({{ $type->id }})" class="card group flex items-start gap-3 p-4 text-left transition hover:ring-brand-300" wire:key="type-{{ $type->id }}">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300">
                            <flux:icon :name="$type->icon()" />
                        </div>
                        <div class="min-w-0">
                            <div class="font-semibold group-hover:text-brand-700 dark:group-hover:text-brand-300">{{ $type->name }}</div>
                            <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $type->description }}</p>
                            @if ($type->example)
                                <p class="mt-1 text-xs text-zinc-500">Ex.: {{ $type->example }}</p>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>
        @endif
    </section>

    <flux:modal name="promo-form" class="w-full max-w-lg">
        @if ($this->type)
            <form wire:submit="save" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $this->type->name }}</flux:heading>
                    <flux:text class="mt-1">{{ $this->type->description }}</flux:text>
                </div>

                <flux:input wire:model="offer" label="Qual é a oferta?" maxlength="120" :placeholder="$this->type->example ? 'Ex.: '.$this->type->example : 'Ex.: 20% de desconto'" />

                @if ($this->type->mechanic === 'birthday')
                    <flux:select wire:model="validDays" label="Quanto tempo vale, a contar do dia dos anos?">
                        @foreach (\App\Models\Promotion::BIRTHDAY_DAYS as $d)
                            <flux:select.option :value="$d">{{ $d === 1 ? 'Só no dia' : ($d === 7 ? '7 dias (uma semana)' : $d.' dias') }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @elseif ($this->type->mechanic === 'limited')
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input type="date" wire:model="startsOn" label="Começa" :min="today()->toDateString()" />
                        <flux:input type="date" wire:model="endsOn" label="Acaba" :min="today()->toDateString()" />
                    </div>
                @endif

                <flux:textarea wire:model="conditions" label="Condições (opcional)" rows="2" maxlength="300" placeholder="Ex.: Só às terças e quartas. Não junta com outras ofertas." />
                <flux:textarea wire:model="ownerNote" label="Nota para a equipa (opcional)" rows="2" maxlength="500" placeholder="Algo que a equipa deva saber para fazer a publicidade." />

                <flux:callout icon="information-circle" color="zinc" class="text-sm">
                    <flux:callout.text>A equipa do AgendaJá escreve o título e o texto que os clientes veem. {{ $editingId ? 'Ao guardar, volta a ser revista.' : '' }}</flux:callout.text>
                </flux:callout>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Enviar à equipa</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
