<?php

use App\Livewire\Concerns\UsesAccountLayout;
use App\Models\AppNotification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * Definições › Notificações: ligar as notificações neste aparelho (push) e escolher
 * o que toca no telemóvel. A lista das notificações fica em /notificacoes.
 */
new #[Title('Notificações · Definições')] class extends Component {
    use UsesAccountLayout;

    /** Categorias desligadas no telemóvel. */
    public array $muted = [];

    public function mount(): void
    {
        $this->muted = auth()->user()->push_muted ?? [];
    }

    #[Computed]
    public function categories(): array
    {
        return AppNotification::categoriesFor(auth()->user());
    }

    public function toggle(string $category): void
    {
        if (! isset($this->categories[$category]) || AppNotification::isEssential($category)) {
            return;
        }

        $this->muted = in_array($category, $this->muted, true)
            ? array_values(array_diff($this->muted, [$category]))
            : [...$this->muted, $category];

        auth()->user()->forceFill(['push_muted' => $this->muted])->save();
    }
}; ?>

<x-settings.layout heading="Notificações" subheading="O que toca no seu telemóvel. As notificações aparecem sempre no sininho.">
    {{-- Ligar as notificações neste telemóvel/computador --}}
    <div x-data="pushToggle('{{ config('webpush.vapid.public_key') }}', '{{ route('push.subscribe') }}', '{{ route('push.unsubscribe') }}')" x-cloak class="card p-5">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-950"><flux:icon.device-phone-mobile /></span>
            <div class="min-w-0 flex-1">
                <div class="font-bold">Notificações neste aparelho</div>

                <template x-if="state === 'on'">
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Ligadas. Recebe os avisos mesmo com o AgendaJá fechado.</p>
                </template>
                <template x-if="state === 'off'">
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Receba os avisos no ecrã, como no WhatsApp, mesmo com o AgendaJá fechado. É grátis.</p>
                </template>
                <template x-if="state === 'denied'">
                    <p class="mt-1 text-sm text-amber-700 dark:text-amber-300">Bloqueou as notificações neste navegador. Para as ligar, abra as definições do site (o cadeado ao lado do endereço) e permita «Notificações».</p>
                </template>
                <template x-if="state === 'ios'">
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">No iPhone: toque em <strong>Partilhar</strong> e em <strong>Adicionar ao ecrã principal</strong>. Depois abra o AgendaJá pelo ícone e ligue aqui as notificações.</p>
                </template>
                <template x-if="state === 'unsupported'">
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Este navegador não aceita notificações. Continua a vê-las aqui no sininho.</p>
                </template>
                <p x-show="error" x-text="error" class="mt-1 text-sm text-red-600"></p>
            </div>
            <div class="shrink-0">
                <flux:button x-show="state === 'off'" variant="primary" size="sm" icon="bell" x-on:click="enable()" x-bind:disabled="busy">Ligar</flux:button>
                <flux:button x-show="state === 'on'" size="sm" x-on:click="disable()" x-bind:disabled="busy">Desligar</flux:button>
            </div>
        </div>

        {{-- O que recebe no telemóvel --}}
        <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
            <div class="mb-2 text-sm font-semibold">O que recebe no telemóvel</div>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->categories as $key => [$label, $desc, $essential])
                    <div wire:key="cat-{{ $key }}" class="flex items-center justify-between gap-4 py-2.5">
                        <div class="min-w-0">
                            <div class="text-sm font-medium">{{ $label }}</div>
                            <div class="text-xs text-zinc-500">{{ $desc }}{{ $essential ? ' Sempre ligado.' : '' }}</div>
                        </div>
                        <flux:switch :checked="$essential || ! in_array($key, $muted, true)" :disabled="$essential" wire:click="toggle('{{ $key }}')" aria-label="{{ $label }}" />
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-zinc-500">As notificações aparecem sempre no sininho. Estas opções só dizem o que toca no telemóvel.</p>
        </div>
    </div>
</x-settings.layout>
