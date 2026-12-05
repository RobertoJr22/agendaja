<?php

namespace App\Enums;

/**
 * Categorias definidas pelo AgendaJá. Com "Outro", o dono escreve a sua
 * (coluna category_other).
 */
enum BusinessCategory: string
{
    case Barbershop = 'barbearia';
    case Salon = 'salao';
    case Nails = 'unhas';
    case Aesthetics = 'estetica';
    case Makeup = 'maquilhagem';
    case Massage = 'massagem';
    case Spa = 'spa';
    case Clinic = 'clinica';
    case Tattoo = 'tatuagem';
    case Other = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::Barbershop => 'Barbearia',
            self::Salon => 'Salão de beleza',
            self::Nails => 'Unhas',
            self::Aesthetics => 'Estética',
            self::Makeup => 'Maquilhagem',
            self::Massage => 'Massagem',
            self::Spa => 'Spa',
            self::Clinic => 'Clínica',
            self::Tattoo => 'Tatuagem e piercing',
            self::Other => 'Outro',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Barbershop => 'scissors',
            self::Salon => 'sparkles',
            self::Nails => 'hand-raised',
            self::Aesthetics => 'face-smile',
            self::Makeup => 'paint-brush',
            self::Massage => 'heart',
            self::Spa => 'sun',
            self::Clinic => 'plus-circle',
            self::Tattoo => 'pencil',
            self::Other => 'squares-2x2',
        };
    }

    /** Categorias da lista, sem "Outro" (para os filtros e atalhos). */
    public static function listed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c !== self::Other));
    }
}
