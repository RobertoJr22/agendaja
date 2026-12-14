<?php

use App\Jobs\NotifyPromotionAudience;
use App\Models\PromoType;
use App\Models\Promotion;
use App\Support\ImageUpload;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Promoções do dono: escolhe um modelo da equipa do AgendaJá (ou cria a sua), preenche e publica logo.
 * O sistema escreve o texto, calcula o desconto em cada marcação e avisa os clientes.
 */
new #[Title('Promoções')] class extends Component {
    use WithFileUploads;

    public ?int $editingId = null;
    public ?int $typeId = null;
    public string $mechanic = '';

    public string $benefit = 'percent';
    public string $value = '';
    public string $gift = '';
    public string $serviceScope = 'all'; // all | some
    public array $serviceIds = [];
    public int $validDays = 7;
    public string $startsOn = '';
    public string $endsOn = '';
    public array $weekdays = [];
    public string $timeFrom = '';
    public string $timeTo = '';
    public string $title = '';
    public string $description = '';
    public string $conditions = '';
    public $image = null;
    public bool $announce = true;

    /** Dias que um negócio espera entre dois avisos aos clientes (para não os cansar). */
    public const ANNOUNCE_EVERY_DAYS = 7;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function promotions()
    {
        return $this->business->promotions()->with('type')
            ->orderByRaw("case status when 'active' then 0 when 'paused' then 1 else 2 end")
            ->latest()->get();
    }

    /** Modelos que ainda pode usar (um em curso de cada). */
    #[Computed]
    public function types()
    {
        $taken = $this->promotions->filter(fn (Promotion $p) => $p->status !== 'ended')->pluck('promo_type_id')->filter();

        return PromoType::query()->active()->ordered()->whereNotIn('id', $taken)->get();
    }

    #[Computed]
    public function type(): ?PromoType
    {
        return $this->typeId ? PromoType::query()->find($this->typeId) : null;
    }

    /** Serviços (só nos negócios por serviço). */
    #[Computed]
    public function services()
    {
        return $this->business->usesStays() || $this->business->usesTables()
            ? collect()
            : $this->business->services()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']);
    }

    /** Nas mesas não há preço marcado: só ofertas. */
    #[Computed]
    public function benefits(): array
    {
        return $this->business->usesTables() ? ['gift' => Promotion::BENEFITS['gift']] : Promotion::BENEFITS;
    }

    /** Pode avisar os clientes agora? (uma vez por semana) */
    #[Computed]
    public function canAnnounce(): bool
    {
        return ! $this->business->promotions()->where('published_at', '>=', now()->subDays(self::ANNOUNCE_EVERY_DAYS))->exists();
    }

    /** O que os clientes vão ver, enquanto o dono preenche. */
    #[Computed]
    public function preview(): Promotion
    {
        return new Promotion($this->fields() + ['mechanic' => $this->mechanic]);
    }

    public function choose(?int $typeId = null): void
    {
        $type = $typeId ? PromoType::query()->active()->findOrFail($typeId) : null;
        $this->resetForm();
        $this->typeId = $type?->id;
        $this->mechanic = $type->mechanic ?? 'custom';
        $this->benefit = array_key_first($this->benefits);

        if ($this->mechanic === 'limited') {
            $this->startsOn = today()->toDateString();
            $this->endsOn = today()->addDays(7)->toDateString();
        }
        if ($this->mechanic === 'weekdays') {
            $this->weekdays = [2, 3];
        }

        Flux::modal('promo-form')->show();
    }

    public function edit(int $id): void
    {
        $p = $this->mine($id);
        abort_if($p->status === 'ended', 403);

        $this->resetForm();
        $this->editingId = $p->id;
        $this->typeId = $p->promo_type_id;
        $this->mechanic = $p->mechanic;
        $this->benefit = $p->benefit;
        $this->value = $p->value ? rtrim(rtrim(number_format($p->value, 2, '.', ''), '0'), '.') : '';
        $this->gift = (string) $p->gift;
        $this->serviceIds = array_map('strval', $p->service_ids ?? []);
        $this->serviceScope = $this->serviceIds ? 'some' : 'all';
        $this->validDays = $p->valid_days ?: 7;
        $this->startsOn = (string) $p->starts_on?->toDateString();
        $this->endsOn = (string) $p->ends_on?->toDateString();
        $this->weekdays = array_map('intval', $p->weekdays ?? []);
        $this->timeFrom = $p->time_from ? substr($p->time_from, 0, 5) : '';
        $this->timeTo = $p->time_to ? substr($p->time_to, 0, 5) : '';
        $this->title = (string) $p->title;
        $this->description = (string) $p->description;
        $this->conditions = (string) $p->conditions;
        $this->announce = false;
        Flux::modal('promo-form')->show();
    }

    public function publish(): void
    {
        abort_unless($this->mechanic !== '', 404);
        $m = $this->mechanic;

        $this->validate([
            'benefit' => ['required', Rule::in(array_keys($this->benefits))],
            'value' => [Rule::requiredIf($this->benefit !== 'gift'), 'nullable', 'numeric', $this->benefit === 'percent' ? 'between:1,90' : 'min:1', 'max:10000000'],
            'gift' => [Rule::requiredIf($this->benefit === 'gift'), 'nullable', 'string', 'max:120', new \App\Rules\CleanContent],
            'serviceIds' => [Rule::requiredIf($this->serviceScope === 'some' && $this->services->isNotEmpty()), 'array'],
            'serviceIds.*' => [Rule::in($this->services->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'validDays' => [Rule::in(Promotion::BIRTHDAY_DAYS)],
            'startsOn' => [Rule::requiredIf($m === 'limited'), 'nullable', 'date', $this->editingId ? 'date' : 'after_or_equal:today'],
            'endsOn' => [Rule::requiredIf($m === 'limited'), 'nullable', 'date', 'after_or_equal:today', 'after_or_equal:startsOn', 'before_or_equal:'.today()->addYear()->toDateString()],
            'weekdays' => [Rule::requiredIf($m === 'weekdays'), 'array'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'timeFrom' => ['nullable', 'required_with:timeTo', 'date_format:H:i'],
            'timeTo' => ['nullable', 'required_with:timeFrom', 'date_format:H:i', 'after:timeFrom'],
            'title' => [Rule::requiredIf($m === 'custom'), 'nullable', 'string', 'max:80', new \App\Rules\CleanContent],
            'description' => ['nullable', 'string', 'max:300', new \App\Rules\CleanContent],
            'conditions' => ['nullable', 'string', 'max:255', new \App\Rules\CleanContent],
            'image' => ['nullable', 'image', 'max:8192'],
        ], [
            'value.required' => 'Diga quanto é o desconto.',
            'value.between' => 'O desconto vai de 1% a 90%.',
            'gift.required' => 'Diga qual é a oferta.',
            'serviceIds.required' => 'Escolha pelo menos um serviço.',
            'startsOn.after_or_equal' => 'Não pode começar no passado.',
            'endsOn.after_or_equal' => 'O fim tem de ser hoje ou depois do início.',
            'weekdays.required' => 'Escolha pelo menos um dia.',
            'timeTo.after' => 'A hora do fim tem de ser depois da do início.',
            'title.required' => 'Dê um título à sua promoção.',
        ]);

        $data = $this->fields();

        if ($this->editingId) {
            $p = $this->mine($this->editingId);
            abort_if($p->status === 'ended', 403);
            $p->update($data);
        } else {
            abort_if($this->typeId && $this->business->promotions()->open()->where('promo_type_id', $this->typeId)->exists(), 422, 'Já tem uma promoção deste modelo.');
            $p = $this->business->promotions()->create($data + ['promo_type_id' => $this->typeId, 'mechanic' => $this->mechanic, 'status' => 'active']);
        }

        if ($this->image) {
            ImageUpload::delete($p->image_path);
            $p->forceFill(['image_path' => ImageUpload::store($this->image, 'promotions', 1600, small: 600)])->save();
        }

        // Avisar quem segue e quem já lá foi (não no aniversário: aí vão os parabéns no dia).
        $announced = false;
        if ($this->announce && $this->canAnnounce && $p->mechanic !== 'birthday' && ! $p->published_at) {
            $p->forceFill(['published_at' => now()])->save();
            NotifyPromotionAudience::dispatch($p);
            $announced = true;
        }

        Flux::modal('promo-form')->close();
        $this->resetForm();
        unset($this->promotions, $this->types, $this->canAnnounce);
        Flux::toast(variant: 'success', text: $announced ? 'Publicada! Os seus clientes estão a ser avisados.' : 'Publicada! Já aparece na sua página e no Explorar.');
    }

    public function pause(int $id): void
    {
        $p = $this->mine($id);
        abort_unless($p->status === 'active', 403);
        $p->forceFill(['status' => 'paused'])->save();
        unset($this->promotions);
    }

    public function resume(int $id): void
    {
        $p = $this->mine($id);
        abort_unless($p->status === 'paused' && ! $p->removed_reason, 403);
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

    /** Apagar só as terminadas (as outras terminam-se primeiro; as marcações guardam o desconto). */
    public function remove(int $id): void
    {
        $p = $this->mine($id);
        abort_unless($p->status === 'ended', 403);
        $p->delete();
        unset($this->promotions, $this->types);
    }

    /** Os campos do formulário, prontos a guardar. */
    private function fields(): array
    {
        $m = $this->mechanic;
        $timed = in_array($m, ['limited', 'weekdays', 'custom'], true);

        return [
            'benefit' => $this->benefit,
            'value' => $this->benefit === 'gift' || $this->value === '' ? null : (float) $this->value,
            'gift' => $this->benefit === 'gift' ? (trim($this->gift) ?: null) : null,
            'service_ids' => $this->serviceScope === 'some' && $this->serviceIds ? array_map('intval', $this->serviceIds) : null,
            'valid_days' => $m === 'birthday' ? $this->validDays : null,
            'starts_on' => $timed && $this->startsOn && in_array($m, ['limited', 'custom'], true) ? $this->startsOn : null,
            'ends_on' => $timed && $this->endsOn && in_array($m, ['limited', 'custom'], true) ? $this->endsOn : null,
            'weekdays' => in_array($m, ['weekdays', 'custom'], true) && $this->weekdays ? array_values(array_map('intval', $this->weekdays)) : null,
            'time_from' => $timed && $this->timeFrom && $this->timeTo ? $this->timeFrom : null,
            'time_to' => $timed && $this->timeFrom && $this->timeTo ? $this->timeTo : null,
            'title' => trim($this->title) ?: null,
            'description' => trim($this->description) ?: null,
            'conditions' => trim($this->conditions) ?: null,
        ];
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'typeId', 'mechanic', 'benefit', 'value', 'gift', 'serviceScope', 'serviceIds', 'validDays',
            'startsOn', 'endsOn', 'weekdays', 'timeFrom', 'timeTo', 'title', 'description', 'conditions', 'image', 'announce');
        $this->resetValidation();
    }

    private function mine(int $id): Promotion
    {
        return $this->business->promotions()->with('type')->findOrFail($id);
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="animate-fade-up">
        <flux:heading size="xl" class="!font-extrabold">Promoções</flux:heading>
        <flux:text class="mt-1 max-w-xl">Escolha um modelo, ou crie a sua, e publique. O AgendaJá escreve o anúncio, mostra-o na sua página e no Explorar, avisa os seus clientes e tira o desconto do preço em cada marcação.</flux:text>
    </div>

    @if ($this->promotions->isNotEmpty())
        <section class="space-y-3">
            <flux:heading size="lg">As suas promoções</flux:heading>
            @foreach ($this->promotions as $p)
                <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-start" wire:key="promo-{{ $p->id }}">
                    @if ($p->imageUrl())
                        <img src="{{ $p->imageUrl() }}" alt="" class="size-11 shrink-0 rounded-xl object-cover">
                    @else
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300"><flux:icon :name="$p->icon()" /></div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{ $p->title() }}</span>
                            <flux:badge size="sm" :color="$p->statusColor()">{{ $p->statusLabel() }}</flux:badge>
                        </div>
                        <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $p->body() }}</p>
                        <p class="mt-1 text-xs text-zinc-500">{{ $p->kindLabel() }}{{ $p->published_at ? ' · clientes avisados a '.$p->published_at->format('d/m') : '' }}</p>
                        @if ($p->removed_reason)
                            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800 dark:bg-red-950/40 dark:text-red-200"><strong>A equipa do AgendaJá tirou-a do ar:</strong> {{ $p->removed_reason }}</p>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-1">
                        @if ($p->status !== 'ended')
                            <flux:button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $p->id }})">Editar</flux:button>
                        @endif
                        @if ($p->status === 'active' && $p->isLive())
                            <flux:button size="sm" variant="ghost" icon="pause" wire:click="pause({{ $p->id }})">Pausar</flux:button>
                        @endif
                        @if ($p->status === 'paused' && ! $p->removed_reason)
                            <flux:button size="sm" variant="ghost" icon="play" wire:click="resume({{ $p->id }})">Retomar</flux:button>
                        @endif
                        @if ($p->status === 'ended')
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $p->id }})" wire:confirm="Apagar esta promoção?">Apagar</flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" icon="stop" wire:click="end({{ $p->id }})" wire:confirm="Terminar esta promoção? Deixa de aparecer aos clientes.">Terminar</flux:button>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    <section class="space-y-3">
        <flux:heading size="lg">{{ $this->promotions->isEmpty() ? 'Criar uma promoção' : 'Criar outra promoção' }}</flux:heading>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($this->types as $type)
                <button type="button" wire:click="choose({{ $type->id }})" class="card group flex items-start gap-3 p-4 text-left transition hover:ring-brand-300" wire:key="type-{{ $type->id }}">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300"><flux:icon :name="$type->icon()" /></div>
                    <div class="min-w-0">
                        <div class="font-semibold group-hover:text-brand-700 dark:group-hover:text-brand-300">{{ $type->name }}</div>
                        <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $type->description }}</p>
                        @if ($type->example)<p class="mt-1 text-xs text-zinc-500">Ex.: {{ $type->example }}</p>@endif
                    </div>
                </button>
            @endforeach
            <button type="button" wire:click="choose" class="group flex items-start gap-3 rounded-2xl border-2 border-dashed border-zinc-300 p-4 text-left transition hover:border-brand-400 dark:border-zinc-700">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"><flux:icon.pencil-square /></div>
                <div class="min-w-0">
                    <div class="font-semibold group-hover:text-brand-700 dark:group-hover:text-brand-300">Criar a minha</div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">Fora dos modelos: dê o seu título e escolha o desconto, os serviços, as datas, os dias e as horas.</p>
                </div>
            </button>
        </div>
    </section>

    <flux:modal name="promo-form" class="w-full max-w-lg">
        @if ($mechanic !== '')
            @php($m = $mechanic)
            <form wire:submit="publish" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $this->type?->name ?? 'A sua promoção' }}</flux:heading>
                    <flux:text class="mt-1">{{ $this->type?->description ?? 'Escolha o que quiser. O sistema faz as contas em cada marcação.' }}</flux:text>
                </div>

                @if ($m === 'custom')
                    <flux:input wire:model.live.debounce.400ms="title" label="Título" maxlength="80" placeholder="Ex.: Semana da noiva" />
                @endif

                <flux:radio.group wire:model.live="benefit" label="O que o cliente ganha" variant="segmented">
                    @foreach ($this->benefits as $key => $label)
                        <flux:radio :value="$key" :label="$label" />
                    @endforeach
                </flux:radio.group>

                @if ($benefit === 'gift')
                    <flux:input wire:model.live.debounce.400ms="gift" label="Qual é a oferta?" maxlength="120" placeholder="Ex.: Lavagem grátis" />
                @else
                    <flux:input type="number" wire:model.live.debounce.400ms="value" :label="$benefit === 'percent' ? 'Desconto (%)' : 'Desconto (Kz)'" :min="1" :max="$benefit === 'percent' ? 90 : null" :step="$benefit === 'percent' ? 1 : 100" />
                @endif

                @if ($this->services->isNotEmpty())
                    <div class="space-y-2">
                        <flux:radio.group wire:model.live="serviceScope" label="Em que serviços" variant="segmented">
                            <flux:radio value="all" label="Todos" />
                            <flux:radio value="some" label="Só alguns" />
                        </flux:radio.group>
                        @if ($serviceScope === 'some')
                            <div class="grid max-h-44 gap-1 overflow-y-auto rounded-xl border border-zinc-200 p-2 dark:border-zinc-700">
                                @foreach ($this->services as $s)
                                    <flux:checkbox wire:model.live="serviceIds" :value="(string) $s->id" :label="$s->name.' · '.format_kz($s->price)" wire:key="svc-{{ $s->id }}" />
                                @endforeach
                            </div>
                            <flux:error name="serviceIds" />
                        @endif
                    </div>
                @endif

                @if ($m === 'birthday')
                    <flux:select wire:model.live="validDays" label="Quanto tempo vale, a contar do dia dos anos?">
                        @foreach (\App\Models\Promotion::BIRTHDAY_DAYS as $d)
                            <flux:select.option :value="$d">{{ $d === 1 ? 'Só no dia' : ($d === 7 ? '7 dias (uma semana)' : $d.' dias') }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                @if (in_array($m, ['limited', 'custom'], true))
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input type="date" wire:model.live="startsOn" :label="$m === 'custom' ? 'Começa (opcional)' : 'Começa'" />
                        <flux:input type="date" wire:model.live="endsOn" :label="$m === 'custom' ? 'Acaba (opcional)' : 'Acaba'" />
                    </div>
                @endif

                @if (in_array($m, ['weekdays', 'custom'], true))
                    <div>
                        <flux:label>{{ $m === 'custom' ? 'Só em certos dias (opcional)' : 'Em que dias' }}</flux:label>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach (\App\Models\Promotion::WEEKDAYS as $d => $name)
                                <label wire:key="wd-{{ $d }}" @class([
                                    'cursor-pointer rounded-full px-3 py-1.5 text-sm font-semibold ring-1 transition',
                                    'bg-brand-600 text-white ring-brand-600' => in_array($d, array_map('intval', $weekdays), true),
                                    'ring-zinc-300 hover:ring-brand-400 dark:ring-zinc-700' => ! in_array($d, array_map('intval', $weekdays), true),
                                ])>
                                    <input type="checkbox" wire:model.live="weekdays" value="{{ $d }}" class="sr-only"> {{ ucfirst(mb_substr($name, 0, 3)) }}
                                </label>
                            @endforeach
                        </div>
                        <flux:error name="weekdays" />
                    </div>
                @endif

                @if (in_array($m, ['limited', 'weekdays', 'custom'], true))
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input type="time" wire:model.live="timeFrom" label="Das (opcional)" />
                        <flux:input type="time" wire:model.live="timeTo" label="Às (opcional)" />
                    </div>
                @endif

                <flux:textarea wire:model.live.debounce.400ms="conditions" label="Condições (opcional)" rows="2" maxlength="255" placeholder="Ex.: Não junta com outras ofertas." />

                <details class="text-sm">
                    <summary class="cursor-pointer font-semibold text-zinc-600 dark:text-zinc-300">Mais opções: título, texto e imagem</summary>
                    <div class="mt-3 space-y-4">
                        @if ($m !== 'custom')
                            <flux:input wire:model.live.debounce.400ms="title" label="O seu título (opcional)" maxlength="80" description="Se deixar vazio, o AgendaJá escreve um." />
                        @endif
                        <flux:textarea wire:model.live.debounce.400ms="description" label="Texto (opcional)" rows="2" maxlength="300" placeholder="Uma frase que convide a marcar." />
                        <flux:input type="file" wire:model="image" label="Imagem (opcional)" accept="image/*" />
                    </div>
                </details>

                {{-- Como fica --}}
                <div class="rounded-2xl bg-pink-500/10 p-3 ring-1 ring-pink-400/40">
                    <div class="text-xs font-semibold uppercase tracking-wide text-pink-600 dark:text-pink-300">Os clientes vão ver</div>
                    <div class="mt-1 font-bold">{{ $this->preview->title() }}</div>
                    <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $this->preview->body() }}</p>
                </div>

                @if (! $editingId && $m !== 'birthday')
                    @if ($this->canAnnounce)
                        <flux:checkbox wire:model="announce" label="Avisar já quem me segue e quem já cá veio" />
                    @else
                        <flux:text class="text-xs">Os seus clientes já foram avisados de uma promoção esta semana. Esta aparece na sua página e no Explorar.</flux:text>
                    @endif
                @elseif ($m === 'birthday')
                    <flux:text class="text-xs">No dia dos anos, o AgendaJá dá os parabéns aos seus clientes com esta oferta.</flux:text>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="megaphone">{{ $editingId ? 'Guardar' : 'Publicar' }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
