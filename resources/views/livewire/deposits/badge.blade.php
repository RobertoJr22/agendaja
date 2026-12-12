{{-- Estado do sinal num cartão de marcação do dono (as ações estão no painel «Sinais», no topo). --}}
@if ($booking->deposit_status && $booking->deposit_status !== 'void')
    <a href="#sinais" @class([
        'mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold',
        'bg-highlight-400/15 text-highlight-600 dark:text-highlight-400' => in_array($booking->deposit_status, ['awaiting', 'sent', 'to_refund'], true),
        'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => $booking->deposit_status === 'received',
        'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => ! in_array($booking->deposit_status, ['awaiting', 'sent', 'to_refund', 'received'], true),
    ])>
        <flux:icon.banknotes variant="micro" /> {{ $booking->depositLabel() }} · {{ format_kz($booking->deposit_amount) }}
    </a>
@endif
