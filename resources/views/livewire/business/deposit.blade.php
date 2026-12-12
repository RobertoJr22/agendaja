<?php

use App\Support\Phone;
use Livewire\Volt\Component;

/**
 * Sinal para confirmar (definições do dono): quanto pedir, prazo para o comprovativo
 * e para onde o cliente transfere (a conta do próprio negócio). App\Actions\HandleDeposit.
 */
new class extends Component {
    public bool $on = false;
    public string $type = 'percent';
    public int|string|null $value = 20;
    public int|string $hours = 2;
    public string $holder = '';
    public string $iban = '';
    public string $express = '';
    public bool $saved = false;

    public function mount(): void
    {
        $b = auth()->user()->business;
        $this->on = (bool) $b->deposit_enabled;
        $this->type = $b->usesTables() ? 'fixed' : ($b->deposit_type ?: 'percent');
        $this->value = $b->deposit_value !== null ? (int) $b->deposit_value : ($this->type === 'fixed' ? 2000 : 20);
        $this->hours = $b->deposit_hours ?: 2;
        $this->holder = (string) $b->pay_holder;
        $this->iban = (string) $b->pay_iban;
        $this->express = (string) $b->pay_express;
    }

    /** Ao trocar de percentagem para valor fixo, sugere um valor que faça sentido. */
    public function updatedType(string $type): void
    {
        $this->value = $type === 'fixed' ? 2000 : 20;
    }

    public function save(): void
    {
        $tables = auth()->user()->business->usesTables();
        $this->iban = strtoupper(preg_replace('/\s+/', '', $this->iban));
        $this->express = preg_replace('/\D+/', '', $this->express);

        $this->validate([
            'type' => ['required', 'in:'.($tables ? 'fixed' : 'percent,fixed')],
            'value' => [$this->on ? 'required' : 'nullable', 'numeric', 'min:1', $this->type === 'percent' ? 'max:100' : 'max:10000000'],
            'hours' => ['required', 'integer', 'in:1,2,6,12,24'],
            'holder' => [$this->on ? 'required' : 'nullable', 'string', 'max:80'],
            'iban' => ['nullable', 'regex:/^AO06\d{21}$/'],
            'express' => ['nullable', fn ($a, $v, $fail) => blank($v) || Phone::isMobile($v) ?: $fail('Indique um número de telemóvel angolano (9 dígitos, começa por 9).')],
        ], [
            'iban.regex' => 'O IBAN angolano tem 25 caracteres e começa por AO06.',
        ], ['value' => 'valor do sinal', 'holder' => 'nome do titular', 'hours' => 'prazo']);

        if ($this->on && blank($this->iban) && blank($this->express)) {
            $this->addError('iban', 'Indique o IBAN, o número Multicaixa Express, ou os dois.');

            return;
        }

        auth()->user()->business->update([
            'deposit_enabled' => $this->on,
            'deposit_type' => $this->type,
            'deposit_value' => $this->value !== null && $this->value !== '' ? (float) $this->value : null,
            'deposit_hours' => (int) $this->hours,
            'pay_holder' => trim($this->holder) ?: null,
            'pay_iban' => $this->iban ?: null,
            'pay_express' => $this->express ?: null,
        ]);

        $this->saved = true;
    }
}; ?>

<section id="sinal" class="card scroll-mt-6 space-y-6 p-5 sm:p-6">
    <div>
        <flux:heading size="lg" class="!font-bold">Sinal para confirmar</flux:heading>
        <flux:text class="mt-1">O cliente paga uma parte ao marcar, para a sua conta, e envia o comprovativo. Menos faltas e menos marcações a brincar.</flux:text>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:switch wire:model.live="on" label="Pedir sinal nas marcações online" description="As marcações ao balcão não pedem sinal." />

        @if ($on)
            <div class="space-y-6 animate-fade-in">
                <div class="grid gap-6 sm:grid-cols-2">
                    @if (auth()->user()->business->usesTables())
                        <flux:input wire:model="value" type="number" min="0" step="50" label="Valor do sinal por reserva (Kz)" />
                    @else
                        <flux:radio.group wire:model.live="type" label="Como calcular" variant="segmented">
                            <flux:radio value="percent" label="Percentagem" />
                            <flux:radio value="fixed" label="Valor fixo" />
                        </flux:radio.group>
                        <flux:input wire:model="value" type="number" min="0" step="{{ $type === 'percent' ? 1 : 50 }}"
                            label="{{ $type === 'percent' ? 'Percentagem do valor (%)' : 'Valor (Kz)' }}" />
                    @endif
                    <flux:select wire:model="hours" label="Prazo para enviar o comprovativo" description="Sem comprovativo a tempo, a marcação é cancelada e a vaga fica livre.">
                        @foreach ([1 => '1 hora', 2 => '2 horas', 6 => '6 horas', 12 => '12 horas', 24 => '1 dia'] as $h => $l)
                            <flux:select.option :value="$h">{{ $l }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <fieldset class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <legend class="px-1 text-sm font-semibold">Para onde o cliente paga</legend>
                    <flux:input wire:model="holder" label="Nome do titular da conta" placeholder="Ex.: Barbearia Estilo, Lda" maxlength="80" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="iban" label="IBAN" placeholder="AO06 0000 0000 0000 0000 0000 0" />
                        <flux:input wire:model="express" type="tel" label="Multicaixa Express" placeholder="923 000 000" />
                    </div>
                    <flux:text class="text-xs">Pode pôr os dois. O dinheiro vai diretamente para si: o AgendaJá não toca nele.</flux:text>
                </fieldset>

                <div class="flex gap-2 rounded-lg bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                    <flux:icon.information-circle variant="mini" class="shrink-0 text-zinc-400" />
                    <span>Se o cliente cancelar dentro do prazo de cancelamento, devolve o sinal. Se faltar, ou se for tarde demais para cancelar online, fica com ele.</span>
                </div>
            </div>
        @endif

        <div class="flex items-center justify-end gap-3">
            @if ($saved)
                <span class="text-sm text-brand-600" x-data x-init="setTimeout(() => $wire.set('saved', false), 2500)">Guardado.</span>
            @endif
            <flux:button type="submit" variant="primary">Guardar sinal</flux:button>
        </div>
    </form>
</section>
