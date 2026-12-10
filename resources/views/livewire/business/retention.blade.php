<?php

use Livewire\Volt\Component;

/** Clientes que voltam (definições do dono): cartão de fidelidade, lembrete para voltar e resumo semanal. */
new class extends Component {
    public bool $loyaltyOn = false;
    public int|string $loyaltyVisits = 6;
    public string $loyaltyReward = '';
    public bool $rebookOn = false;
    public int|string $rebookDays = 30;
    public bool $weeklySummary = true;
    public bool $saved = false;

    public function mount(): void
    {
        $b = auth()->user()->business;
        $this->loyaltyOn = (int) $b->loyalty_visits >= 2;
        $this->loyaltyVisits = $b->loyalty_visits ?: 6;
        $this->loyaltyReward = (string) $b->loyalty_reward;
        $this->rebookOn = (int) $b->rebook_days > 0;
        $this->rebookDays = $b->rebook_days ?: ($b->usesStays() ? 180 : 30);
        $this->weeklySummary = (bool) $b->weekly_summary;
    }

    public function save(): void
    {
        $this->validate([
            'loyaltyVisits' => [$this->loyaltyOn ? 'required' : 'nullable', 'integer', 'min:2', 'max:50'],
            'loyaltyReward' => [$this->loyaltyOn ? 'required' : 'nullable', 'string', 'max:100'],
            'rebookDays' => [$this->rebookOn ? 'required' : 'nullable', 'integer', 'min:7', 'max:365'],
        ], [], ['loyaltyVisits' => 'visitas', 'loyaltyReward' => 'prémio', 'rebookDays' => 'dias']);

        auth()->user()->business->update([
            'loyalty_visits' => $this->loyaltyOn ? (int) $this->loyaltyVisits : null,
            'loyalty_reward' => $this->loyaltyOn ? trim($this->loyaltyReward) : null,
            'rebook_days' => $this->rebookOn ? (int) $this->rebookDays : null,
            'weekly_summary' => $this->weeklySummary,
        ]);

        $this->saved = true;
    }
}; ?>

<section id="clientes-que-voltam" class="card scroll-mt-6 space-y-6 p-5 sm:p-6">
    <div>
        <flux:heading size="lg" class="!font-bold">Clientes que voltam</flux:heading>
        <flux:text class="mt-1">Depois de cada atendimento, o cliente recebe um pedido para avaliar. Aqui escolhe o resto.</flux:text>
    </div>

    <form wire:submit="save" class="space-y-6">
        <div class="space-y-3">
            <flux:switch wire:model.live="loyaltyOn" label="Cartão de fidelidade" description="A cada tantas visitas, o cliente ganha um prémio. Ele vê o cartão na marcação." />
            @if ($loyaltyOn)
                <div class="grid gap-3 sm:grid-cols-[8rem_1fr]">
                    <flux:input wire:model="loyaltyVisits" type="number" min="2" max="50" label="Visitas" />
                    <flux:input wire:model="loyaltyReward" label="Prémio" placeholder="Ex.: O 6.º corte é grátis" maxlength="100" />
                </div>
                <flux:text class="text-xs">Contam as visitas concluídas. Quando o cliente chegar ao prémio, aparece em Clientes, com o botão «Prémio oferecido».</flux:text>
            @endif
        </div>

        <flux:separator variant="subtle" />

        <div class="space-y-3">
            <flux:switch wire:model.live="rebookOn" label="Lembrar o cliente de voltar" description="Uma mensagem com o link para marcar, se ele ainda não voltou." />
            @if ($rebookOn)
                <div class="max-w-xs">
                    <flux:input wire:model="rebookDays" type="number" min="7" max="365" label="Dias depois da última visita" />
                </div>
            @endif
        </div>

        <flux:separator variant="subtle" />

        <flux:switch wire:model="weeklySummary" label="Resumo da semana" description="À segunda de manhã: marcações, faltas, o que recebeu e as avaliações novas." />

        <div class="flex items-center justify-end gap-3">
            @if ($saved)
                <span class="text-sm text-brand-600" x-data x-init="setTimeout(() => $wire.set('saved', false), 2500)">Guardado.</span>
            @endif
            <flux:button type="submit" variant="primary">Guardar</flux:button>
        </div>
    </form>
</section>
