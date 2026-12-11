<?php

use App\Actions\NoticeBusiness;
use App\Models\Business;
use App\Models\BusinessNotice;
use App\Models\ProblemReport;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/**
 * Formulário «Avisar o negócio» (janela), usado em Negócios e em Reportes.
 * Abre com o evento notice-business {businessId, reportId?}.
 */
new class extends Component {
    public ?int $businessId = null;
    public ?int $reportId = null;
    public string $level = 'warning';
    public string $body = '';

    #[On('notice-business')]
    public function open(int $businessId, ?int $reportId = null): void
    {
        abort_unless(auth()->user()?->is_admin, 403);

        $this->businessId = $businessId;
        $this->reportId = $reportId;
        $this->level = 'warning';
        $this->body = '';
        $this->resetValidation();
        unset($this->business, $this->history);
        Flux::modal('notice-business')->show();
    }

    #[Computed]
    public function business(): ?Business
    {
        return $this->businessId ? Business::query()->find($this->businessId) : null;
    }

    /** Avisos que este negócio já recebeu (para decidir o nível). */
    #[Computed]
    public function history()
    {
        return $this->businessId ? BusinessNotice::query()->where('business_id', $this->businessId)->latest()->limit(5)->get() : collect();
    }

    public function send(): void
    {
        abort_unless(auth()->user()?->is_admin, 403);

        $this->validate([
            'level' => ['required', 'in:'.implode(',', array_keys(BusinessNotice::LEVELS))],
            'body' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'body.required' => 'Escreva a mensagem para o dono.',
            'body.min' => 'Escreva um pouco mais (pelo menos 10 letras).',
        ], ['body' => 'mensagem']);

        $business = Business::query()->findOrFail($this->businessId);
        $report = $this->reportId ? ProblemReport::query()->find($this->reportId) : null;

        NoticeBusiness::send($business, $this->level, $this->body, $report);

        Flux::modal('notice-business')->close();
        $this->dispatch('notice-sent');
    }
}; ?>

<div>
    <flux:modal name="notice-business" class="w-full max-w-lg">
        @if ($this->business)
            <form wire:submit="send" class="space-y-5">
                <div>
                    <flux:heading size="lg">Avisar {{ $this->business->name }}</flux:heading>
                    <flux:text class="mt-1">O dono recebe o aviso no painel e por email/SMS. Não pode responder. Quem reportou não é revelado.</flux:text>
                </div>

                <flux:radio.group wire:model="level" label="Tipo de aviso">
                    @foreach (BusinessNotice::LEVELS as $key => $label)
                        <flux:radio :value="$key" :label="$label" />
                    @endforeach
                </flux:radio.group>

                <flux:textarea wire:model="body" label="Mensagem para o dono" rows="4" maxlength="1000"
                    placeholder="Ex.: Recebemos reportes de clientes que chegaram à hora marcada e encontraram o espaço fechado. Mantenha o horário atualizado no AgendaJá." />

                @if ($this->history->isNotEmpty())
                    <div class="rounded-xl bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60">
                        <div class="mb-1 font-semibold">Avisos anteriores</div>
                        @foreach ($this->history as $h)
                            <div wire:key="h-{{ $h->id }}" class="truncate text-zinc-600 dark:text-zinc-400">
                                {{ $h->created_at->format('d/m/Y') }} · <strong>{{ $h->levelLabel() }}</strong> · {{ $h->read_at ? 'lido' : 'por ler' }} · {{ $h->body }}
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="paper-airplane">Enviar aviso</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
