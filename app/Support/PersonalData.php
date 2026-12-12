<?php

namespace App\Support;

use App\Enums\Party;
use App\Models\Booking;
use App\Models\ProblemReport;
use App\Models\User;

/**
 * «Descarregar os meus dados» (Definições › Privacidade e dados): tudo o que o AgendaJá
 * guarda sobre a pessoa, num ficheiro JSON legível. Não inclui palavras-passe nem códigos.
 */
class PersonalData
{
    public static function for(User $user): array
    {
        $bookings = $user->bookings()->with(['business', 'review', 'messages'])->orderBy('starts_at')->get();

        $data = [
            'gerado_em' => now()->toIso8601String(),
            'conta' => [
                'nome' => $user->name,
                'email' => $user->email,
                'telefone' => $user->phone,
                'tipo' => $user->isClient() ? 'Cliente' : 'Empresa',
                'criada_em' => $user->created_at?->toIso8601String(),
                'email_confirmado' => $user->hasVerifiedEmail(),
                'google_ligado' => (bool) $user->google_id,
                'notificacoes_desligadas_no_telemovel' => $user->push_muted ?? [],
            ],
            'moradas' => $user->addresses()->get()->map(fn ($a) => ['morada' => $a->line(), 'referencia' => $a->landmark])->all(),
            'marcacoes' => $bookings->map(fn (Booking $b) => [
                'codigo' => $b->code,
                'negocio' => $b->business?->name,
                'quando' => $b->starts_at?->toIso8601String(),
                'o_que' => $b->summary(),
                'estado' => $b->status->label(),
                'valor' => (float) $b->total_price,
                'sinal' => $b->deposit_amount !== null ? ['valor' => (float) $b->deposit_amount, 'estado' => $b->depositLabel()] : null,
                'observacoes' => $b->notes,
                'avaliacao' => $b->review ? ['estrelas' => $b->review->rating, 'comentario' => $b->review->comment, 'resposta_do_negocio' => $b->review->reply] : null,
                'mensagens' => $b->messages->map(fn ($m) => ['de' => $m->sender === Party::Customer ? 'eu' : 'negócio', 'texto' => $m->body, 'quando' => $m->created_at?->toIso8601String()])->all(),
            ])->all(),
            'favoritos' => $user->favorites()->with(['business', 'service'])->get()->map(fn ($f) => trim($f->business?->name.($f->service ? ' · '.$f->service->name : '')))->all(),
            'trabalhos_guardados' => $user->postSaves()->count(),
            'avisos_de_vaga' => $user->waitlistEntries()->with('business')->get()->map(fn ($w) => ['negocio' => $w->business?->name, 'dia' => $w->date->toDateString(), 'parte_do_dia' => $w->periodLabel()])->all(),
            'reportes' => ProblemReport::where('user_id', $user->id)->get()->map(fn ($r) => ['quando' => $r->created_at?->toIso8601String(), 'texto' => $r->body])->all(),
        ];

        if ($business = $user->business) {
            $data['negocio'] = [
                'nome' => $business->name,
                'link' => url($business->slug),
                'telefone' => $business->phone,
                'morada' => $business->address,
                'clientes' => $business->customers()->count(),
                'marcacoes' => $business->bookings()->count(),
                'nota' => 'Os dados dos seus clientes não vêm neste ficheiro: são dos clientes. Veja-os em Clientes.',
            ];
        }

        return $data;
    }
}
