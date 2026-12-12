<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\Channels\TextChannel;
use App\Support\CalendarEvent;
use App\Support\Inbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base comum: as notificações falam de uma marcação e vão por email (se houver)
 * e por SMS/WhatsApp (config/messaging.php), com um texto curto (toText).
 *
 * Vão para a fila, para que um servidor de email lento não atrase a página,
 * e só saem depois de a transação da marcação ficar gravada.
 */
abstract class BookingNotification extends Notification implements ShouldQueue, ShowsInApp
{
    use Queueable;

    /** Categoria no sininho (para o cliente; o dono recebe em «business»). */
    protected string $category = 'bookings';

    protected string $icon = 'calendar-days';

    /**
     * SMS/WhatsApp custam dinheiro: só se mandam se a pessoa não recebe no telemóvel (push),
     * exceto as essenciais (confirmação, lembretes, cancelamento, alteração).
     */
    protected bool $textEvenWithPush = false;

    /** Tentativas, se o servidor de email falhar. */
    public int $tries = 3;

    /** Espera entre tentativas (segundos). */
    public array $backoff = [60, 300];

    public function __construct(public Booking $booking)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email ?? null) ? ['mail'] : [];

        if ($this->sendsText($notifiable)) {
            $channels[] = TextChannel::class;
        }

        return $channels;
    }

    protected function sendsText(object $notifiable): bool
    {
        if (! config('messaging.notifications') || ! $this->toText($notifiable) || ! filled($notifiable->routeNotificationFor('text', $this))) {
            return false;
        }

        // Já recebe no telemóvel pelo app: poupa-se o SMS (menos nas essenciais).
        if (! $this->textEvenWithPush && Inbox::reachesPhone($this->inAppUser($notifiable), $this->inAppCategory($notifiable))) {
            return false;
        }

        // Dono do negócio: só se os avisos ao dono estiverem ligados.
        return ! ($notifiable instanceof User && ! $notifiable->isClient()) || config('messaging.notify_owner');
    }

    /** O dono (User) ou a conta do cliente desta marcação (se marcou com conta). */
    public function inAppUser(object $notifiable): ?User
    {
        return $notifiable instanceof User ? $notifiable : $this->booking->user;
    }

    protected function forOwner(object $notifiable): bool
    {
        return $notifiable instanceof User && ! $notifiable->isClient();
    }

    protected function inAppCategory(object $notifiable): string
    {
        return $this->forOwner($notifiable) ? 'business' : $this->category;
    }

    /** Título no sininho. */
    protected function inAppTitle(object $notifiable): string
    {
        return $this->booking->business->name;
    }

    public function inApp(object $notifiable): ?array
    {
        $text = $this->toText($notifiable);

        if (! $text) {
            return null;
        }

        // O texto do SMS sem os links (no app basta tocar).
        $body = trim(preg_replace(['~\s*[^.:!?]*:\s*https?://\S+~u', '~\s*https?://\S+~u'], '', $text));

        return [
            'category' => $this->inAppCategory($notifiable),
            'icon' => $this->icon,
            'title' => $this->inAppTitle($notifiable),
            'body' => $body,
            'url' => $this->forOwner($notifiable) ? $this->ownerLink() : $this->customerLink(),
        ];
    }

    /** Texto curto para SMS/WhatsApp; null = não envia por texto. */
    public function toText(object $notifiable): ?string
    {
        return null;
    }

    /** "seg, 7/12 às 08:30" */
    protected function when(): string
    {
        if ($this->booking->isStay()) {
            return $this->booking->timeLine();
        }

        return $this->booking->starts_at->translatedFormat('D, j/n').' às '.$this->booking->starts_at->format('H:i');
    }

    abstract public function toMail(object $notifiable): MailMessage;

    /** Bloco com os detalhes da marcação, igual em todos os emails. */
    protected function details(MailMessage $mail): MailMessage
    {
        $b = $this->booking->loadMissing(['business', 'items', 'customer', 'staffMember', 'zone', 'spot', 'unitType']);

        if ($b->isStay()) {
            $w = $b->business->stayWords();

            return $mail
                ->line('**Código:** '.$b->code)
                ->line('**'.$w['in'].':** '.ucfirst($b->starts_at->translatedFormat('l, j \d\e F')).', a partir das '.$b->starts_at->format('H:i'))
                ->line('**'.$w['out'].':** '.ucfirst($b->ends_at->translatedFormat('l, j \d\e F')).', até às '.$b->ends_at->format('H:i'))
                ->line('**Reserva:** '.$b->summary().' · '.format_kz($b->total_price))
                ->line('**Onde:** '.$b->business->name.($b->business->address ? ' — '.$b->business->address : ''));
        }

        $mail = $mail
            ->line('**Código:** '.$b->code)
            ->line('**Quando:** '.ucfirst($b->starts_at->translatedFormat('l, j \d\e F')).', '.$b->starts_at->format('H:i').'–'.$b->ends_at->format('H:i'));

        if ($b->isReservation()) {
            $mail->line('**Reserva:** '.$b->summary());

            if ($rules = $b->zone?->rulesLine()) {
                $mail->line('**Regras da zona:** '.$rules);
            }

            return $mail->line('**Onde:** '.$b->business->name.($b->business->address ? ' — '.$b->business->address : ''));
        }

        $mail->line('**Serviços:** '.$b->items->pluck('name')->join(' + ').' · '.format_kz($b->total_price)
            .($b->travel_fee > 0 ? ' (inclui deslocação de '.format_kz($b->travel_fee).')' : ''));

        if ($b->staffMember) {
            $mail->line('**Com:** '.$b->staffMember->name);
        }

        if ($b->isAtHome()) {
            return $mail->line('**Onde:** ao domicílio — '.$b->homeAddressLine().($b->home_landmark ? ' (referência: '.$b->home_landmark.')' : ''));
        }

        return $mail
            ->line('**Onde:** '.$b->business->name.($b->business->address ? ' — '.$b->business->address : ''));
    }

    /** Anexa a marcação em .ics: o Gmail e o iPhone mostram logo «Adicionar ao calendário». */
    protected function withCalendar(MailMessage $mail): MailMessage
    {
        $booking = $this->booking->fresh() ?? $this->booking;

        return CalendarEvent::available($booking)
            ? $mail->attachData(CalendarEvent::ics($booking), CalendarEvent::filename($booking), ['mime' => 'text/calendar; charset=utf-8'])
            : $mail;
    }

    protected function customerLink(): string
    {
        return route('booking.show', $this->booking->manage_token);
    }

    protected function ownerLink(): string
    {
        return match (true) {
            $this->booking->isStay() => route('stays.index', ['dia' => $this->booking->stay_from->toDateString()]),
            $this->booking->isReservation() => route('reservations.index', ['dia' => $this->booking->starts_at->toDateString()]),
            default => route('bookings.index', ['dia' => $this->booking->starts_at->toDateString()]),
        };
    }
}
