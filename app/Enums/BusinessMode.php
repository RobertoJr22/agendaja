<?php

namespace App\Enums;

/**
 * Modelo de gestão e de reserva de um negócio (docs/PLANO-NEGOCIOS.md).
 * Cada categoria está ligada a um modelo; algumas deixam escolher um segundo.
 */
enum BusinessMode: string
{
    /** Serviço e hora, com profissionais (barbearias, clínicas…). */
    case Service = 'servico';

    /** Sem reservas: página, menu ou catálogo e contacto por WhatsApp. */
    case Contact = 'contacto';

    /** Nº de pessoas e hora (restaurantes, bares, campos). Fase B. */
    case Table = 'mesa';

    /** Datas de entrada e saída (residenciais, hotéis, rent-a-car). Fase C. */
    case Stay = 'quarto';

    /** Já pode ser usado (os outros chegam nas próximas fases). */
    public function isAvailable(): bool
    {
        return in_array($this, [self::Service, self::Contact, self::Table], true);
    }

    /** Aceita reservas online? */
    public function takesBookings(): bool
    {
        return $this !== self::Contact;
    }

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Marcações online',
            self::Contact => 'Só contacto',
            self::Table => 'Reserva de mesa',
            self::Stay => 'Reserva de quartos',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Service => 'Os clientes escolhem o serviço e a hora, e marcam sozinhos.',
            self::Contact => 'A sua página mostra fotos, horário e o menu ou catálogo. Os clientes falam consigo por WhatsApp ou chamada.',
            self::Table => 'Os clientes escolhem quantas pessoas são e a hora, e reservam mesa. Pode desligar as reservas quando quiser.',
            self::Stay => 'Os clientes escolhem a data de entrada e de saída.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Service => 'calendar-days',
            self::Contact => 'chat-bubble-left-right',
            self::Table => 'user-group',
            self::Stay => 'key',
        };
    }
}
