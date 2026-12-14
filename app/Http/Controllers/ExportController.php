<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Business;
use App\Models\Customer;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * O dono leva os seus dados para o Excel: clientes e marcações/reservas.
 * CSV com «;» e BOM, que é como o Excel em português abre bem (acentos incluídos).
 */
class ExportController
{
    public function customers(): StreamedResponse
    {
        $business = $this->business();

        return $this->csv('clientes', ['Nome', 'Telefone', 'Email', 'Marcações', 'Concluídas', 'Faltas', 'Bloqueado', 'Última marcação', 'Cliente desde'], function ($out) use ($business) {
            $business->customers()
                ->withCount(['bookings', 'bookings as completed_count' => fn ($q) => $q->where('status', 'completed')])
                ->withMax('bookings', 'starts_at')
                ->orderBy('name')
                ->chunk(500, function ($customers) use ($out) {
                    foreach ($customers as $c) {
                        /** @var Customer $c */
                        $this->row($out, [
                            $c->name, $c->phone, $c->email, $c->bookings_count, $c->completed_count, $c->no_show_count,
                            $c->is_blocked ? 'Sim' : 'Não',
                            $c->bookings_max_starts_at ? Carbon::parse($c->bookings_max_starts_at)->format('d/m/Y') : '',
                            $c->created_at?->format('d/m/Y'),
                        ]);
                    }
                });
        });
    }

    /** ?de=2026-01-01&ate=2026-12-31 (por defeito, os últimos 12 meses e o que já está marcado). */
    public function bookings(): StreamedResponse
    {
        $business = $this->business();
        $from = $this->date(request('de')) ?? now()->subYear()->startOfDay();
        $to = $this->date(request('ate'))?->endOfDay() ?? now()->addYear();

        $header = ['Código', 'Data', 'Hora', 'Tipo', 'O quê', 'Cliente', 'Telefone', 'Profissional', 'Estado', 'Total (Kz)', 'Pago (Kz)', 'Pagamento', 'Ao balcão', 'Notas'];

        return $this->csv('marcacoes', $header, function ($out) use ($business, $from, $to) {
            Booking::query()->where('business_id', $business->id)
                ->whereBetween('starts_at', [$from, $to])
                ->with(['customer', 'staffMember', 'items', 'zone', 'unitType', 'business'])
                ->orderBy('starts_at')
                ->chunk(500, function ($bookings) use ($out) {
                    foreach ($bookings as $b) {
                        /** @var Booking $b */
                        $this->row($out, [
                            $b->code,
                            $b->starts_at->format('d/m/Y'),
                            $b->isStay() ? '' : $b->starts_at->format('H:i'),
                            $b->isStay() ? 'Estadia' : ($b->isReservation() ? 'Reserva' : 'Marcação'),
                            $b->summary(),
                            $b->customer?->name,
                            $b->customer?->phone,
                            $b->staffMember?->name,
                            $b->status?->label(),
                            $this->money($b->total_price),
                            $this->money($b->amount_paid),
                            $b->payment_method?->label(),
                            $b->is_walk_in ? 'Sim' : 'Não',
                            $b->notes,
                        ]);
                    }
                });
        });
    }

    private function business(): Business
    {
        return auth()->user()->business ?? abort(404);
    }

    private function csv(string $name, array $header, callable $rows): StreamedResponse
    {
        $file = 'agendaja-'.$name.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $this->row($out, $header);
            $rows($out);
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function row($out, array $values): void
    {
        // Proteção: o Excel executa células que começam por = + - @ (injeção de fórmulas).
        $safe = array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $values);
        fputcsv($out, $safe, ';', '"', '');
    }

    private function money($value): string
    {
        return $value === null ? '' : number_format((float) $value, 2, ',', '');
    }

    private function date($value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', (string) $value)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
