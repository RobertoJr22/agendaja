<?php

use App\Livewire\Concerns\UsesAccountLayout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/** Definições › Aparência: claro, escuro ou como o telemóvel (fica guardado neste aparelho). */
new #[Title('Aparência · Definições')] class extends Component {
    use UsesAccountLayout;
}; ?>

<x-settings.layout heading="Aparência" subheading="Fica guardado neste aparelho.">
    <section class="card space-y-4 p-5 sm:p-6">
        <flux:heading>Tema</flux:heading>
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
            <flux:radio value="light" icon="sun">Claro</flux:radio>
            <flux:radio value="dark" icon="moon">Escuro</flux:radio>
            <flux:radio value="system" icon="device-phone-mobile">Como o telemóvel</flux:radio>
        </flux:radio.group>
        <flux:text class="text-sm">O escuro cansa menos a vista à noite e gasta menos bateria nalguns telemóveis.</flux:text>
    </section>
</x-settings.layout>
