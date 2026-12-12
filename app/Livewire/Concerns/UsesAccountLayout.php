<?php

namespace App\Livewire\Concerns;

/**
 * Páginas comuns a clientes e donos (notificações, definições): cada um vê a página
 * no seu ambiente (área do cliente ou painel do negócio).
 */
trait UsesAccountLayout
{
    public function rendering($view): void
    {
        $view->layout(match (true) {
            auth()->user()->isClient() => 'components.layouts.client',
            (bool) auth()->user()->business => 'components.layouts.app',
            default => 'components.layouts.public',
        });
    }
}
