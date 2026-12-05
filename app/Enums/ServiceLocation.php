<?php

namespace App\Enums;

/**
 * Onde se faz o serviço. Num serviço pode ser OnSite, Home ou Both;
 * numa marcação é sempre OnSite ou Home.
 */
enum ServiceLocation: string
{
    case OnSite = 'on_site';
    case Home = 'home';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::OnSite => 'No estabelecimento',
            self::Home => 'Ao domicílio',
            self::Both => 'No estabelecimento ou ao domicílio',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::OnSite => 'No local',
            self::Home => 'Domicílio',
            self::Both => 'Local ou domicílio',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::OnSite => 'building-storefront',
            self::Home => 'home',
            self::Both => 'arrows-right-left',
        };
    }

    public function allows(self $place): bool
    {
        return $this === self::Both || $this === $place;
    }

    /**
     * Onde se podem fazer todos estes serviços juntos: [OnSite], [Home], os dois, ou nenhum.
     *
     * @param  iterable<self>  $locations
     * @return array<self>
     */
    public static function common(iterable $locations): array
    {
        $places = [self::OnSite, self::Home];

        foreach ($locations as $location) {
            $places = array_values(array_filter($places, fn (self $p) => $location->allows($p)));
        }

        return $places;
    }
}
