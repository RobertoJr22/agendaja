<?php

use App\Models\Business;
use App\Models\ProblemReport;
use App\Support\ImageUpload;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * «Reportar um problema»: qualquer pessoa (cliente, negócio ou visitante) conta à equipa do AgendaJá o que se passou.
 * Pode vir com o negócio (?negocio=slug), a marcação (?marcacao=CODIGO) ou o assunto (?assunto=appeal) já escolhidos.
 * Não há conversa: quem tem conta vê o estado dos seus reportes.
 */
new #[Layout('components.layouts.public')] #[Title('Reportar um problema')] class extends Component {
    use WithFileUploads;

    public string $category = '';
    public string $body = '';
    public string $bookingCode = '';
    public ?int $businessId = null;
    public $screenshot = null;
    public bool $sent = false;

    public function mount(): void
    {
        $this->category = array_key_exists((string) request('assunto'), $this->categories) ? (string) request('assunto') : '';
        $this->bookingCode = Str::upper(mb_substr((string) request('marcacao'), 0, 20));
        $this->businessId = request('negocio') ? Business::query()->where('slug', (string) request('negocio'))->value('id') : null;

        if ($this->bookingCode !== '' && $this->category === '') {
            $this->category = 'booking';
        }

        if ($this->businessId && $this->category === '') {
            $this->category = 'business_conduct';
        }
    }

    #[Computed]
    public function categories(): array
    {
        return ProblemReport::categoriesFor(auth()->user());
    }

    #[Computed]
    public function business(): ?Business
    {
        return $this->businessId ? Business::query()->find($this->businessId) : null;
    }

    /** Os reportes desta conta, com o estado. */
    #[Computed]
    public function mine()
    {
        return auth()->check() ? ProblemReport::query()->where('user_id', auth()->id())->with('business')->latest()->limit(10)->get() : collect();
    }

    public function choose(string $key): void
    {
        $this->category = array_key_exists($key, $this->categories) ? $key : '';
        $this->resetValidation();
    }

    public function send(): void
    {
        $this->validate([
            'category' => ['required', 'in:'.implode(',', array_keys($this->categories))],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'bookingCode' => ['nullable', 'string', 'max:20'],
            'screenshot' => ['nullable', 'image', 'max:5120'],
        ], [
            'category.required' => 'Escolha o assunto.',
            'body.required' => 'Conte-nos o que se passou.',
            'body.min' => 'Escreva um pouco mais (pelo menos 10 letras), para percebermos.',
        ], ['body' => 'descrição', 'screenshot' => 'imagem']);

        $key = 'report:'.(auth()->id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('body', 'Já enviou vários reportes. Tente de novo daqui a uma hora.');

            return;
        }

        RateLimiter::hit($key, 3600);
        $user = auth()->user();

        $report = ProblemReport::create([
            'user_id' => $user?->id,
            'role' => $user ? ($user->isClient() ? 'client' : 'business') : 'guest',
            'category' => $this->category,
            'body' => trim($this->body),
            'business_id' => $this->businessId,
            'booking_code' => $this->bookingCode !== '' ? $this->bookingCode : null,
            'screenshot_path' => $this->screenshot ? ImageUpload::store($this->screenshot, 'reports', 1600, disk: 'local') : null,
            'page_url' => mb_substr((string) url()->previous(), 0, 300),
        ]);

        // Perigo ou burla: os administradores sabem logo.
        if ($report->isUrgent()) {
            \App\Support\Alerts::admins('exclamation-triangle', 'Reporte grave: '.$report->categoryLabel(), $report->body, route('admin.reports'));
        }

        $this->reset(['body', 'screenshot', 'bookingCode']);
        $this->sent = true;
        unset($this->mine);
    }

    public function again(): void
    {
        $this->sent = false;
        $this->category = '';
        $this->businessId = null;
    }
}; ?>

<div class="mx-auto max-w-2xl px-4 pb-16 pt-8">
    <div class="animate-fade-up">
        <h1 class="text-3xl font-extrabold tracking-tight">Reportar um problema</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">Conte à equipa do AgendaJá o que se passou. Lemos todos os reportes e agimos quando é preciso: avisar ou suspender um negócio, bloquear uma conta, corrigir um erro.</p>
    </div>

    @if ($sent)
        <div class="card mt-6 p-8 text-center animate-scale-in">
            <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950"><flux:icon.check-circle class="size-8" /></div>
            <h2 class="text-xl font-bold">Obrigado, recebemos o seu reporte</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                A nossa equipa vai analisar.{{ auth()->check() ? ' Pode acompanhar o estado aqui em baixo.' : '' }}
                Se estiver em perigo, ligue para a Polícia (113).
            </p>
            <flux:button class="mt-5" variant="ghost" wire:click="again">Reportar outra coisa</flux:button>
        </div>
    @else
        <form wire:submit="send" class="mt-6 space-y-6">
            <div>
                <h2 class="mb-3 font-bold">1. O que aconteceu?</h2>
                <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Assunto">
                    @foreach ($this->categories as $key => [$label, $icon])
                        <button type="button" wire:key="cat-{{ $key }}" wire:click="choose('{{ $key }}')" role="radio" aria-checked="{{ $category === $key ? 'true' : 'false' }}" @class([
                            'flex items-center gap-3 rounded-xl border p-3 text-left text-sm transition',
                            'border-brand-600 bg-brand-50 font-semibold text-brand-800 dark:bg-brand-950/60 dark:text-brand-200' => $category === $key,
                            'border-zinc-200 bg-white hover:border-brand-300 dark:border-zinc-800 dark:bg-zinc-900' => $category !== $key,
                        ])>
                            <flux:icon :name="$icon" variant="mini" @class(['shrink-0', 'text-red-500' => in_array($key, ['safety', 'fraud'], true), 'text-zinc-400' => ! in_array($key, ['safety', 'fraud'], true) && $category !== $key])/>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
                <flux:error name="category" />
            </div>

            @if ($category === 'safety')
                <div class="flex gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                    <flux:icon.exclamation-triangle variant="mini" class="mt-0.5 shrink-0" />
                    <span>Se está em perigo agora, ligue já para a <strong>Polícia: 113</strong>. Depois, conte-nos aqui para tomarmos medidas.</span>
                </div>
            @endif

            @if ($category !== '')
                <div class="space-y-4 animate-fade-in">
                    <h2 class="font-bold">2. Conte-nos os detalhes</h2>

                    @if ($this->business)
                        <div class="flex items-center gap-2 rounded-xl bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-800">
                            <flux:icon.building-storefront variant="mini" class="text-zinc-500" /> Sobre <strong>{{ $this->business->name }}</strong>
                            <button type="button" wire:click="$set('businessId', null)" class="ml-auto text-xs text-zinc-500 hover:underline">Tirar</button>
                        </div>
                    @endif

                    @if (in_array($category, ['booking', 'business_conduct', 'price', 'abusive_customer', 'fraud'], true))
                        <flux:input wire:model="bookingCode" label="Código da marcação (se tiver)" placeholder="Ex.: AJ-482913" maxlength="20" />
                    @endif

                    <flux:textarea wire:model="body" label="O que se passou?" rows="5" maxlength="2000"
                        placeholder="Diga o que aconteceu, quando e com quem. Quanto mais claro, mais depressa conseguimos ajudar." />

                    <div>
                        <flux:input type="file" wire:model="screenshot" label="Imagem ou captura de ecrã (opcional)" accept="image/*" />
                        <div wire:loading wire:target="screenshot" class="mt-1 text-xs text-zinc-500">A carregar…</div>
                    </div>

                    <flux:text class="text-xs">Só a equipa do AgendaJá vê o seu reporte. O negócio ou a pessoa de quem fala não sabem quem reportou.</flux:text>

                    <flux:button type="submit" variant="primary" icon="paper-airplane" class="w-full sm:w-auto">Enviar reporte</flux:button>
                </div>
            @endif
        </form>
    @endif

    @if ($this->mine->isNotEmpty())
        <div class="mt-10">
            <h2 class="mb-3 font-bold">Os meus reportes</h2>
            <div class="card divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->mine as $r)
                    <div wire:key="mine-{{ $r->id }}" class="flex items-center justify-between gap-3 p-4 text-sm">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $r->categoryLabel() }}</div>
                            <div class="text-xs text-zinc-500">{{ $r->created_at->format('d/m/Y H:i') }}{{ $r->business ? ' · '.$r->business->name : '' }}</div>
                        </div>
                        <flux:badge size="sm" :color="match ($r->status) { 'resolved' => 'green', 'reviewing' => 'amber', 'dismissed' => 'zinc', default => 'blue' }">{{ $r->statusLabel() }}</flux:badge>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
