<?php

use App\Jobs\NotifyPromotionAudience;
use App\Models\AdminLog;
use App\Models\PromoType;
use App\Models\Promotion;
use App\Notifications\PromotionReviewed;
use App\Support\ImageUpload;
use App\Support\Notify;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Promoções: a equipa revê o que os donos pediram, escreve a publicidade (título, texto, imagem),
 * aprova e avisa os clientes, ou recusa com motivo. Também gere os tipos que os donos podem escolher.
 */
new #[Layout('components.layouts.admin')] #[Title('Promoções · Administração')] class extends Component {
    use WithFileUploads;

    #[Url(as: 'ver', except: 'rever')]
    public string $tab = 'rever'; // rever | ativas | tipos

    public ?int $reviewId = null;
    public string $headline = '';
    public string $text = '';
    public $image = null;
    public bool $announce = true;
    public string $rejectReason = '';

    // Tipo (novo ou a editar)
    public ?int $typeEditId = null;
    public string $typeMechanic = 'limited';
    public string $typeName = '';
    public string $typeDescription = '';
    public string $typeExample = '';

    #[Computed]
    public function pending()
    {
        return Promotion::query()->where('status', 'pending')->with('business', 'type')->oldest('updated_at')->get();
    }

    #[Computed]
    public function running()
    {
        return Promotion::query()->whereIn('status', ['active', 'paused'])->with('business', 'type', 'reviewer')->latest('approved_at')->limit(100)->get();
    }

    #[Computed]
    public function types()
    {
        return PromoType::query()->ordered()->withCount(['promotions as live_count' => fn ($q) => $q->live()])->get();
    }

    #[Computed]
    public function current(): ?Promotion
    {
        return $this->reviewId ? Promotion::query()->with('business', 'type')->find($this->reviewId) : null;
    }

    public function review(int $id): void
    {
        $p = Promotion::query()->with('type')->findOrFail($id);
        $this->resetValidation();
        $this->reviewId = $p->id;
        $this->headline = (string) ($p->headline ?: $p->offer);
        $this->text = (string) $p->text;
        $this->image = null;
        $this->announce = $p->mechanic() === 'limited' && ! $p->published_at;
        $this->rejectReason = '';
        Flux::modal('review')->show();
    }

    public function approve(): void
    {
        $p = $this->current;
        abort_unless($p && in_array($p->status, ['pending', 'active', 'paused'], true), 404);

        $this->validate([
            'headline' => ['required', 'string', 'max:80'],
            'text' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'image', 'max:8192'],
        ], ['headline.required' => 'Escreva o título que os clientes veem.']);

        if ($p->mechanic() === 'limited' && $p->ends_on?->endOfDay()->isPast()) {
            $this->addError('headline', 'Esta promoção já acabou. Recuse-a e peça ao dono novas datas.');

            return;
        }

        if ($this->image) {
            ImageUpload::delete($p->image_path);
            $p->image_path = ImageUpload::store($this->image, 'promotions', 1600, small: 600);
        }

        $first = $p->status === 'pending';
        $p->forceFill([
            'headline' => trim($this->headline),
            'text' => trim($this->text) ?: null,
            'status' => $p->status === 'paused' ? 'paused' : 'active',
            'reject_reason' => null,
            'reviewed_by' => auth()->id(),
            'approved_at' => $p->approved_at ?? now(),
        ])->save();

        if ($this->announce && $p->mechanic() === 'limited' && ! $p->published_at && $p->isLive()) {
            $p->forceFill(['published_at' => now()])->save();
            NotifyPromotionAudience::dispatch($p);
        }

        AdminLog::record($first ? 'promoção aprovada' : 'promoção editada', $p->business->name, $p->type->name.' · '.$p->title());
        if ($first && $p->business->owner) {
            Notify::send($p->business->owner, new PromotionReviewed($p));
        }

        Flux::modal('review')->close();
        $this->reset('reviewId', 'image');
        unset($this->pending, $this->running, $this->types);
        Flux::toast(variant: 'success', text: $p->published_at?->isToday() ? 'Publicada. Os clientes estão a ser avisados.' : 'Publicada.');
    }

    public function reject(): void
    {
        $p = $this->current;
        abort_unless($p && $p->status === 'pending', 404);

        $this->validate(['rejectReason' => ['required', 'string', 'min:5', 'max:300']], ['rejectReason.required' => 'Diga ao dono porquê, para ele poder corrigir.']);

        $p->forceFill(['status' => 'rejected', 'reject_reason' => trim($this->rejectReason), 'reviewed_by' => auth()->id()])->save();
        AdminLog::record('promoção recusada', $p->business->name, $p->type->name.' · '.$p->reject_reason);
        if ($p->business->owner) {
            Notify::send($p->business->owner, new PromotionReviewed($p));
        }

        Flux::modal('review')->close();
        $this->reset('reviewId');
        unset($this->pending);
    }

    /** A equipa pode tirar uma promoção do ar (por exemplo, se o negócio não a cumprir). */
    public function stop(int $id): void
    {
        $p = Promotion::query()->with('business', 'type')->findOrFail($id);
        $p->forceFill(['status' => 'ended'])->save();
        AdminLog::record('promoção terminada pela equipa', $p->business->name, $p->type->name.' · '.$p->title());
        unset($this->running, $this->types);
    }

    public function editType(?int $id = null): void
    {
        $this->resetValidation();
        $type = $id ? PromoType::query()->findOrFail($id) : null;
        $this->typeEditId = $type?->id;
        $this->typeMechanic = $type->mechanic ?? 'limited';
        $this->typeName = (string) $type?->name;
        $this->typeDescription = (string) $type?->description;
        $this->typeExample = (string) $type?->example;
        Flux::modal('type-form')->show();
    }

    public function saveType(): void
    {
        $this->validate([
            'typeMechanic' => ['required', Rule::in(array_keys(PromoType::MECHANICS))],
            'typeName' => ['required', 'string', 'max:60'],
            'typeDescription' => ['required', 'string', 'max:200'],
            'typeExample' => ['nullable', 'string', 'max:80'],
        ]);

        $data = ['name' => trim($this->typeName), 'description' => trim($this->typeDescription), 'example' => trim($this->typeExample) ?: null];

        if ($this->typeEditId) {
            $type = PromoType::query()->findOrFail($this->typeEditId);
            $type->update($data); // a mecânica não muda: as promoções já feitas dependem dela
        } else {
            $type = PromoType::query()->create($data + ['mechanic' => $this->typeMechanic, 'is_active' => true, 'sort' => (int) PromoType::query()->max('sort') + 1]);
        }

        AdminLog::record($this->typeEditId ? 'tipo de promoção editado' : 'tipo de promoção criado', $type->name);
        Flux::modal('type-form')->close();
        unset($this->types);
    }

    public function toggleType(int $id): void
    {
        $type = PromoType::query()->findOrFail($id);
        $type->forceFill(['is_active' => ! $type->is_active])->save();
        AdminLog::record($type->is_active ? 'tipo de promoção ativado' : 'tipo de promoção escondido', $type->name);
        unset($this->types);
    }
}; ?>

<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-extrabold tracking-tight">Promoções</h1>
        <p class="text-sm text-zinc-500">Os donos escolhem um tipo e dizem a oferta. A equipa escreve o título e o texto, junta uma imagem se quiser, e publica. As de tempo limitado avisam quem segue o negócio ou já lá marcou.</p>
    </div>

    <div class="flex gap-1 border-b border-zinc-200 dark:border-zinc-800">
        @foreach (['rever' => 'Por rever ('.$this->pending->count().')', 'ativas' => 'Ativas ('.$this->running->count().')', 'tipos' => 'Tipos'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                'border-b-2 px-3 pb-2 text-sm font-semibold transition',
                'border-brand-600 text-brand-700 dark:text-brand-300' => $tab === $key,
                'border-transparent text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'rever')
        @forelse ($this->pending as $p)
            <div class="card space-y-2 p-4" wire:key="pending-{{ $p->id }}">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ url($p->business->slug) }}" target="_blank" class="font-semibold hover:underline">{{ $p->business->name }}</a>
                    <flux:badge size="sm" :icon="$p->type->icon()">{{ $p->type->name }}</flux:badge>
                    <span class="text-xs text-zinc-500">{{ $p->approved_at ? 'editada' : 'pedida' }} {{ $p->updated_at->diffForHumans() }}</span>
                </div>
                <p class="text-sm">🎁 <strong>{{ $p->offer }}</strong> · {{ $p->whenLine() }}</p>
                @if ($p->conditions)<p class="text-sm text-zinc-600 dark:text-zinc-400">Condições: {{ $p->conditions }}</p>@endif
                @if ($p->owner_note)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">Nota do dono: {{ $p->owner_note }}</p>@endif
                <flux:button size="sm" variant="primary" icon="pencil-square" wire:click="review({{ $p->id }})">Rever e publicar</flux:button>
            </div>
        @empty
            <div class="card p-8 text-center text-sm text-zinc-500">Nada por rever. 🎉</div>
        @endforelse
    @elseif ($tab === 'ativas')
        @forelse ($this->running as $p)
            <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-start" wire:key="run-{{ $p->id }}">
                @if ($p->imageUrl())
                    <img src="{{ $p->imageUrl() }}" alt="" class="size-16 shrink-0 rounded-lg object-cover">
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $p->business->name }}</span>
                        <flux:badge size="sm" :color="$p->statusColor()">{{ $p->statusLabel() }}</flux:badge>
                        <span class="text-xs text-zinc-500">{{ $p->type->name }} · {{ $p->whenLine() }}</span>
                    </div>
                    <p class="mt-1 text-sm font-semibold">{{ $p->title() }}</p>
                    @if ($p->text)<p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $p->text }}</p>@endif
                    <p class="mt-1 text-xs text-zinc-500">Aprovada {{ $p->approved_at?->format('d/m/Y') }}{{ $p->reviewer ? ' por '.$p->reviewer->name : '' }}{{ $p->published_at ? ' · clientes avisados a '.$p->published_at->format('d/m') : '' }}</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <flux:button size="sm" variant="ghost" icon="pencil" wire:click="review({{ $p->id }})">Editar</flux:button>
                    <flux:button size="sm" variant="ghost" icon="stop" wire:click="stop({{ $p->id }})" wire:confirm="Tirar esta promoção do ar?">Terminar</flux:button>
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-sm text-zinc-500">Ainda não há promoções ativas.</div>
        @endforelse
    @else
        <div class="flex justify-end">
            <flux:button size="sm" variant="primary" icon="plus" wire:click="editType">Novo tipo</flux:button>
        </div>
        @foreach ($this->types as $type)
            <div class="card flex items-start gap-3 p-4" wire:key="type-{{ $type->id }}">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950/40 dark:text-brand-300"><flux:icon :name="$type->icon()" /></div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $type->name }}</span>
                        <flux:badge size="sm">{{ $type->mechanicLabel() }}</flux:badge>
                        @unless ($type->is_active)<flux:badge size="sm" color="zinc">Escondido dos donos</flux:badge>@endunless
                    </div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">{{ $type->description }}</p>
                    @if ($type->example)<p class="text-xs text-zinc-500">Ex.: {{ $type->example }}</p>@endif
                    <p class="mt-1 text-xs text-zinc-500">{{ $type->live_count }} a valer agora</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <flux:button size="sm" variant="ghost" icon="pencil" wire:click="editType({{ $type->id }})">Editar</flux:button>
                    <flux:button size="sm" variant="ghost" :icon="$type->is_active ? 'eye-slash' : 'eye'" wire:click="toggleType({{ $type->id }})">{{ $type->is_active ? 'Esconder' : 'Mostrar' }}</flux:button>
                </div>
            </div>
        @endforeach
    @endif

    <flux:modal name="review" class="w-full max-w-lg">
        @if ($p = $this->current)
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $p->business->name }} · {{ $p->type->name }}</flux:heading>
                    <flux:text class="mt-1">O dono pediu: <strong>{{ $p->offer }}</strong> · {{ $p->whenLine() }}{{ $p->conditions ? '. '.$p->conditions : '' }}</flux:text>
                    @if ($p->owner_note)<flux:text class="mt-1">Nota: {{ $p->owner_note }}</flux:text>@endif
                </div>

                <form wire:submit="approve" class="space-y-4">
                    <flux:input wire:model="headline" label="Título que os clientes veem" maxlength="80" placeholder="Ex.: 20% no seu aniversário 🎂" />
                    <flux:textarea wire:model="text" label="Texto da publicidade (opcional)" rows="3" maxlength="300" placeholder="Uma ou duas frases que convidem a marcar." />
                    <div>
                        <flux:input type="file" wire:model="image" label="Imagem (opcional)" accept="image/*" />
                        @if ($p->imageUrl() && ! $image)<img src="{{ $p->imageUrl() }}" alt="" class="mt-2 h-20 rounded-lg object-cover">@endif
                    </div>
                    @if ($p->mechanic() === 'limited' && ! $p->published_at)
                        <flux:checkbox wire:model="announce" label="Avisar já os clientes (quem segue o negócio ou já lá marcou)" />
                    @endif
                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">Fechar</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" icon="check">{{ $p->status === 'pending' ? 'Aprovar e publicar' : 'Guardar' }}</flux:button>
                    </div>
                </form>

                @if ($p->status === 'pending')
                    <form wire:submit="reject" class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        <flux:input wire:model="rejectReason" label="Ou recusar, com o motivo" placeholder="Ex.: A oferta não está clara. Diga a percentagem ou o valor." />
                        <div class="flex justify-end"><flux:button type="submit" size="sm" variant="danger">Recusar</flux:button></div>
                    </form>
                @endif
            </div>
        @endif
    </flux:modal>

    <flux:modal name="type-form" class="w-full max-w-lg">
        <form wire:submit="saveType" class="space-y-4">
            <flux:heading size="lg">{{ $typeEditId ? 'Editar tipo' : 'Novo tipo de promoção' }}</flux:heading>
            @if ($typeEditId)
                <flux:text>Como funciona: <strong>{{ \App\Models\PromoType::MECHANICS[$typeMechanic][0] ?? '' }}</strong> (não se pode mudar).</flux:text>
            @else
                <flux:select wire:model="typeMechanic" label="Como funciona">
                    @foreach (\App\Models\PromoType::MECHANICS as $key => [$label, $desc])
                        <flux:select.option :value="$key">{{ $label }} — {{ $desc }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:input wire:model="typeName" label="Nome que o dono vê" maxlength="60" placeholder="Ex.: Promoção de Natal" />
            <flux:textarea wire:model="typeDescription" label="Explicação para o dono" rows="2" maxlength="200" />
            <flux:input wire:model="typeExample" label="Exemplo de oferta (opcional)" maxlength="80" placeholder="Ex.: 15% em todos os serviços" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
