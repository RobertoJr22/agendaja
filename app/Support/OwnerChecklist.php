<?php

namespace App\Support;

use App\Models\Business;

/**
 * «Primeiros passos» do dono novo, no topo do Painel. Cada passo diz o que fazer,
 * porquê, e leva ao sítio certo. Os passos mudam com a forma de trabalhar do negócio
 * (serviços, mesas, quartos/viaturas ou só contacto).
 */
class OwnerChecklist
{
    /** @return list<array{key: string, done: bool, title: string, text: string, href: string}> */
    public static function steps(Business $business): array
    {
        $settings = route('business.settings');
        $hasPhotos = $business->logo_path || $business->cover_path || $business->photos()->exists();
        $hasHours = $business->workingHours()->exists();
        $shared = $business->bookings()->where('is_walk_in', false)->exists();
        $where = match (true) {
            $business->usesStays() => 'na receção',
            $business->usesTables() => 'na mesa',
            default => 'no balcão',
        };

        $step = fn (string $key, bool $done, string $title, string $text, string $href) => compact('key', 'done', 'title', 'text', 'href');

        $start = [
            $step('created', true, 'Criar o negócio', 'Nome, link e contactos.', $settings),
            $step('explore', (bool) ($business->category && $business->municipality), 'Aparecer no Explorar', 'Escolha a categoria e o município do negócio.', $settings.'#localizacao'),
        ];

        $photos = $step('photos', $hasPhotos, 'Pôr fotos', 'Logótipo, capa e fotos. Com fotos, aparece primeiro no Explorar.', $settings.'#fotos');
        $pin = $step('pin', $business->hasPin(), 'Marcar o sítio no mapa', 'Os clientes encontram-no no mapa do Explorar e chegam sem se perder.', $settings.'#localizacao');
        $push = $step('push', (bool) $business->owner?->pushSubscriptions()->exists(), 'Ligar os avisos no telemóvel', 'Para saber logo de cada '.($business->usesTables() || $business->usesStays() ? 'reserva' : 'marcação').' nova, mesmo com o AgendaJá fechado.', route('settings.notifications'));
        $share = $step('share', $shared, 'Partilhar o link', 'Envie aos clientes por WhatsApp ou ponha o QR code '.$where.'.', '#partilhar');

        if ($business->isContactOnly()) {
            $catalog = $business->catalogLabel();

            return [...$start,
                $step('catalog', $business->catalogItems()->active()->exists(), 'Juntar o '.mb_strtolower($catalog), $catalog === 'Menu' ? 'O que serve, com preço e foto.' : 'O que vende ou faz, com preço e foto.', route('catalog.index')),
                $photos,
                $step('whatsapp', filled($business->whatsapp), 'Indicar o WhatsApp', 'Para os clientes lhe escreverem a partir da página.', $settings),
                $step('hours', $hasHours, 'Definir o horário', 'Os clientes veem se está aberto agora.', route('schedule.index')),
                $pin,
            ];
        }

        if ($business->usesStays()) {
            $w = $business->stayWords();

            return [...$start,
                $step('units', $business->units()->active()->exists(), 'Criar os tipos e as '.$w['units'], 'Preço por '.$w['per'].', fotos, comodidades e quantas tem de cada.', route('units.index')),
                $photos, $pin, $push, $share,
            ];
        }

        if ($business->usesTables()) {
            $spots = $business->spotWord(plural: true);

            return [...$start,
                $step('spots', $business->spots()->active()->exists(), 'Criar as '.$spots, 'Zonas (sala, esplanada, VIP) e '.$spots.' com os lugares de cada uma.', route('spots.index')),
                $step('hours', $hasHours, 'Definir o horário', 'Só se reserva dentro do horário.', route('schedule.index')),
                $step('catalog', $business->catalogItems()->active()->exists(), 'Juntar o '.mb_strtolower($business->catalogLabel()), 'O que serve, com preço e foto.', route('catalog.index')),
                $photos, $pin, $push, $share,
            ];
        }

        // Só ao domicílio (sem espaço físico): não há sítio para marcar no mapa.
        $homeOnly = $business->isHomeOnly();

        return array_values(array_filter([...$start,
            $step('services', $business->services()->active()->exists(), 'Adicionar serviços', 'Pelo menos um serviço, com preço e duração.', route('services.index')),
            $step('hours', $hasHours, 'Definir o horário', 'Os clientes só marcam quando está disponível.', route('schedule.index')),
            $photos, $homeOnly ? null : $pin, $push, $share,
        ]));
    }

    /** Mostrar no Painel: falta algum passo e o dono não a escondeu. */
    public static function visible(Business $business, ?array $steps = null): bool
    {
        $steps ??= static::steps($business);

        return ! $business->checklist_hidden_at && collect($steps)->contains('done', false);
    }
}
