{{-- Sinal: pagar, enviar o comprovativo e pedir a devolução (trait ManagesBookingAsCustomer). --}}
@use('App\Enums\BookingStatus')
@php
    $ds = $booking->deposit_status;
    $amount = format_kz($booking->deposit_amount);
@endphp

@if ($ds && $ds !== 'void')
    <div class="mt-4 {{ ($embedded ?? false) ? '' : 'card animate-fade-up [animation-delay:320ms]' }} space-y-4 p-5" id="sinal">
        @if ($booking->depositPending() && $status === BookingStatus::Confirmed)
            @php
                $due = $booking->deposit_due_at;
                $dueText = $due->isToday() ? 'hoje às '.$due->format('H:i') : ($due->isTomorrow() ? 'amanhã às '.$due->format('H:i') : $due->translatedFormat('j \d\e F \à\s H:i'));
            @endphp

            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-highlight-400/15 text-highlight-600 dark:text-highlight-400">
                    <flux:icon.banknotes variant="mini" />
                </span>
                <div>
                    <div class="font-bold">{{ $ds === 'sent' ? 'Comprovativo enviado' : 'Falta pagar o sinal: '.$amount }}</div>
                    <div class="text-sm text-zinc-500">
                        @if ($ds === 'sent')
                            Enviado {{ $booking->deposit_sent_at->isToday() ? 'hoje às '.$booking->deposit_sent_at->format('H:i') : $booking->deposit_sent_at->translatedFormat('j/n \à\s H:i') }}. O negócio vai ver se o dinheiro chegou e confirmar.
                        @else
                            Pague até <strong class="text-zinc-700 dark:text-zinc-200">{{ $dueText }}</strong> e envie o comprovativo. Sem isso, a {{ $booking->word() }} é cancelada e a vaga fica livre.
                        @endif
                    </div>
                </div>
            </div>

            @if ($ds === 'awaiting')
                @php
                    $rows = array_filter([
                        ['Valor', $amount, (string) (int) $booking->deposit_amount],
                        $business->pay_express ? ['Multicaixa Express', trim(chunk_split($business->pay_express, 3, ' ')), $business->pay_express] : null,
                        $business->pay_iban ? ['IBAN', trim(chunk_split($business->pay_iban, 4, ' ')), $business->pay_iban] : null,
                        ['Titular', $business->pay_holder, null],
                        ['Descritivo', $booking->code, $booking->code],
                    ]);
                @endphp
                <dl class="divide-y divide-zinc-100 rounded-xl bg-zinc-50 text-sm dark:divide-zinc-700/60 dark:bg-zinc-800/50">
                    @foreach ($rows as [$label, $shown, $copy])
                        <div class="flex items-center justify-between gap-3 px-4 py-2.5" x-data="{ copied: false }">
                            <dt class="text-zinc-500">{{ $label }}</dt>
                            <dd class="flex min-w-0 items-center gap-2">
                                <span class="truncate font-mono font-semibold">{{ $shown }}</span>
                                @if ($copy)
                                    <button type="button" class="shrink-0 rounded-md p-1 text-zinc-400 hover:bg-zinc-200 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200" aria-label="Copiar {{ $label }}"
                                        x-on:click="navigator.clipboard.writeText(@js($copy)); copied = true; setTimeout(() => copied = false, 1500)">
                                        <flux:icon.clipboard-document variant="micro" x-show="!copied" />
                                        <flux:icon.check variant="micro" x-show="copied" x-cloak class="text-brand-600" />
                                    </button>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <p class="text-xs text-zinc-500">Pague pela app do seu banco ou num ATM. No descritivo, ponha o código {{ $booking->code }}, para o negócio saber de quem é.</p>
            @elseif ($proof = $booking->depositProofUrl())
                <a href="{{ $proof }}" target="_blank" class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">
                    <flux:icon.document-text variant="mini" /> Ver o comprovativo que enviou
                </a>
            @endif

            <form wire:submit="sendDepositProof" class="space-y-2">
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed border-zinc-200 p-4 text-sm hover:border-brand-400 dark:border-zinc-700">
                    <flux:icon.arrow-up-tray class="size-5 shrink-0 text-zinc-400" />
                    <span class="flex-1">
                        <span wire:loading.remove wire:target="depositProof">{{ $depositProof ? $depositProof->getClientOriginalName() : ($ds === 'sent' ? 'Trocar o comprovativo' : 'Escolher a foto ou o PDF do comprovativo') }}</span>
                        <span wire:loading wire:target="depositProof">A carregar…</span>
                    </span>
                    <input type="file" wire:model="depositProof" accept="image/*,application/pdf" class="sr-only">
                </label>
                <flux:error name="depositProof" />
                <flux:error name="proof" />
                @if ($depositProof)
                    <flux:button type="submit" variant="primary" class="w-full" icon="paper-airplane">Enviar comprovativo</flux:button>
                @endif
            </form>
        @elseif ($ds === 'received')
            <div class="flex items-center gap-2 text-sm">
                <flux:icon.check-circle variant="mini" class="shrink-0 text-brand-600" />
                <span>
                    Sinal de <strong>{{ $amount }}</strong> recebido pelo negócio.
                    @if ($booking->isReservation())
                        É descontado na conta.
                    @elseif ($booking->isStay())
                        Falta pagar no local: <strong>{{ format_kz($booking->rentDue()) }}</strong>.
                    @else
                        Falta pagar no local: <strong>{{ format_kz($booking->leftToPay()) }}</strong>.
                    @endif
                </span>
            </div>
        @elseif ($ds === 'to_refund')
            <div class="flex items-start gap-2 text-sm">
                <flux:icon.arrow-uturn-left variant="mini" class="mt-0.5 shrink-0 text-brand-600" />
                <span>O negócio vai devolver o sinal de <strong>{{ $amount }}</strong>.
                    @if ($booking->deposit_refund_to) Pediu a devolução para <strong class="font-mono">{{ $booking->deposit_refund_to }}</strong>. @endif
                </span>
            </div>
            @unless ($booking->deposit_refund_to)
                <form wire:submit="saveRefundTo" class="flex items-start gap-2">
                    <div class="flex-1">
                        <flux:input wire:model="refundTo" placeholder="IBAN ou número Multicaixa Express" maxlength="60" />
                        <flux:error name="refundTo" />
                    </div>
                    <flux:button type="submit" variant="primary">Enviar</flux:button>
                </form>
            @endunless
        @else
            <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                <flux:icon.banknotes variant="mini" class="shrink-0 text-zinc-400" />
                <span>{{ match ($ds) {
                    'refunded' => 'O negócio devolveu o sinal de '.$amount.'.',
                    'kept' => 'Como faltou, o negócio ficou com o sinal de '.$amount.'.',
                    'expired' => 'Cancelada: o sinal não foi pago a tempo.',
                    'rejected' => 'Cancelada: o negócio não recebeu o sinal. Se já pagou, fale com o negócio.',
                    default => $booking->depositLabel(),
                } }}</span>
            </div>
        @endif
    </div>
@endif
