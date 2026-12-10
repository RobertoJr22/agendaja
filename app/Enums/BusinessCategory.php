<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Categorias definidas pelo AgendaJá, agrupadas, cada uma ligada a um modelo
 * (docs/PLANO-NEGOCIOS.md). Com "Outro", o dono escreve a sua (coluna category_other).
 */
enum BusinessCategory: string
{
    // Comer e beber
    case Restaurant = 'restaurante';
    case Cafe = 'cafe';
    case Bar = 'bar';
    case Nightclub = 'discoteca';
    case Takeaway = 'takeaway';

    // Dormir
    case Hotel = 'hotel';
    case GuestHouse = 'residencial';
    case Apartment = 'apartamento';

    // Saúde
    case Pharmacy = 'farmacia';
    case Clinic = 'clinica';
    case Dentist = 'dentista';
    case Lab = 'laboratorio';
    case Optician = 'otica';

    // Beleza e bem-estar
    case Barbershop = 'barbearia';
    case Salon = 'salao';
    case Nails = 'unhas';
    case Aesthetics = 'estetica';
    case Makeup = 'maquilhagem';
    case Massage = 'massagem';
    case Spa = 'spa';
    case Tattoo = 'tatuagem';
    case Gym = 'ginasio';

    // Carro e transporte
    case CarWash = 'lavagem';
    case Garage = 'oficina';
    case CarRental = 'rent-a-car';
    case FuelStation = 'bomba';

    // Compras
    case Supermarket = 'supermercado';
    case Shop = 'loja';
    case Electronics = 'eletronica';
    case Carrier = 'operadora';

    // Serviços do dia a dia
    case Repairs = 'reparacoes';
    case Laundry = 'lavandaria';
    case Tailor = 'alfaiate';
    case Stationery = 'papelaria';
    case HomeRepairs = 'reparacoes-casa';

    // Lazer e eventos
    case SportsField = 'campo';
    case EventHall = 'salao-festas';
    case Leisure = 'lazer';
    case Events = 'eventos';

    // Educação
    case Tutoring = 'explicacoes';
    case DrivingSchool = 'escola-conducao';

    case Other = 'outro';

    /** Grupos, pela ordem em que aparecem: chave => [nome, ícone]. */
    public const GROUPS = [
        'comer' => ['Comer e beber', 'fire'],
        'dormir' => ['Dormir', 'home-modern'],
        'saude' => ['Saúde', 'plus-circle'],
        'beleza' => ['Beleza e bem-estar', 'sparkles'],
        'carro' => ['Carro e transporte', 'truck'],
        'compras' => ['Compras', 'shopping-bag'],
        'servicos' => ['Serviços', 'wrench-screwdriver'],
        'lazer' => ['Lazer e eventos', 'sun'],
        'educacao' => ['Educação', 'academic-cap'],
        'outro' => ['Outro', 'squares-2x2'],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurante',
            self::Cafe => 'Café, pastelaria e padaria',
            self::Bar => 'Bar e lounge',
            self::Nightclub => 'Discoteca',
            self::Takeaway => 'Take-away e comida de rua',
            self::Hotel => 'Hotel',
            self::GuestHouse => 'Residencial e hospedaria',
            self::Apartment => 'Apartamento por dias',
            self::Pharmacy => 'Farmácia',
            self::Clinic => 'Clínica',
            self::Dentist => 'Dentista',
            self::Lab => 'Laboratório de análises',
            self::Optician => 'Ótica',
            self::Barbershop => 'Barbearia',
            self::Salon => 'Salão de beleza',
            self::Nails => 'Unhas',
            self::Aesthetics => 'Estética',
            self::Makeup => 'Maquilhagem',
            self::Massage => 'Massagem',
            self::Spa => 'Spa',
            self::Tattoo => 'Tatuagem e piercing',
            self::Gym => 'Ginásio e aulas',
            self::CarWash => 'Lavagem de carros',
            self::Garage => 'Oficina e mecânico',
            self::CarRental => 'Rent-a-car',
            self::FuelStation => 'Bomba de combustível',
            self::Supermarket => 'Supermercado e mercado',
            self::Shop => 'Loja (roupa, calçado…)',
            self::Electronics => 'Eletrónica e telemóveis',
            self::Carrier => 'Loja de operadora (Unitel, Africell…)',
            self::Repairs => 'Reparação de telemóveis e PCs',
            self::Laundry => 'Lavandaria',
            self::Tailor => 'Alfaiate e costura',
            self::Stationery => 'Papelaria e reprografia',
            self::HomeRepairs => 'Reparações em casa',
            self::SportsField => 'Campo de jogos',
            self::EventHall => 'Salão de festas',
            self::Leisure => 'Praia, piscina e parque',
            self::Events => 'Fotografia e eventos',
            self::Tutoring => 'Explicações e cursos',
            self::DrivingSchool => 'Escola de condução',
            self::Other => 'Outro',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Restaurant, self::Cafe, self::Bar, self::Nightclub, self::Takeaway => 'comer',
            self::Hotel, self::GuestHouse, self::Apartment => 'dormir',
            self::Pharmacy, self::Clinic, self::Dentist, self::Lab, self::Optician => 'saude',
            self::Barbershop, self::Salon, self::Nails, self::Aesthetics, self::Makeup,
            self::Massage, self::Spa, self::Tattoo, self::Gym => 'beleza',
            self::CarWash, self::Garage, self::CarRental, self::FuelStation => 'carro',
            self::Supermarket, self::Shop, self::Electronics, self::Carrier => 'compras',
            self::Repairs, self::Laundry, self::Tailor, self::Stationery, self::HomeRepairs => 'servicos',
            self::SportsField, self::EventHall, self::Leisure, self::Events => 'lazer',
            self::Tutoring, self::DrivingSchool => 'educacao',
            self::Other => 'outro',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Restaurant => 'fire',
            self::Cafe => 'cake',
            self::Bar => 'musical-note',
            self::Nightclub => 'speaker-wave',
            self::Takeaway => 'shopping-bag',
            self::Hotel => 'building-office-2',
            self::GuestHouse => 'home-modern',
            self::Apartment => 'key',
            self::Pharmacy => 'plus',
            self::Clinic => 'plus-circle',
            self::Dentist => 'check-badge',
            self::Lab => 'beaker',
            self::Optician => 'eye',
            self::Barbershop => 'scissors',
            self::Salon => 'sparkles',
            self::Nails => 'hand-raised',
            self::Aesthetics => 'face-smile',
            self::Makeup => 'paint-brush',
            self::Massage => 'heart',
            self::Spa => 'sun',
            self::Tattoo => 'pencil',
            self::Gym => 'bolt',
            self::CarWash => 'sparkles',
            self::Garage => 'wrench-screwdriver',
            self::CarRental => 'truck',
            self::FuelStation => 'bolt',
            self::Supermarket => 'shopping-cart',
            self::Shop => 'shopping-bag',
            self::Electronics => 'device-phone-mobile',
            self::Carrier => 'signal',
            self::Repairs => 'wrench',
            self::Laundry => 'swatch',
            self::Tailor => 'tag',
            self::Stationery => 'printer',
            self::HomeRepairs => 'home',
            self::SportsField => 'trophy',
            self::EventHall => 'gift',
            self::Leisure => 'sun',
            self::Events => 'camera',
            self::Tutoring => 'academic-cap',
            self::DrivingSchool => 'identification',
            self::Other => 'squares-2x2',
        };
    }

    /**
     * Outros nomes por que as pessoas procuram esta categoria (a pesquisa do Explorar
     * também os usa). Ex.: "marisqueira" encontra os restaurantes.
     *
     * @return list<string>
     */
    public function keywords(): array
    {
        return match ($this) {
            self::Restaurant => ['marisqueira', 'churrasqueira', 'grelhados', 'comida'],
            self::Cafe => ['pastelaria', 'padaria', 'pao', 'bolos'],
            self::Bar => ['lounge', 'esplanada'],
            self::Nightclub => ['boate', 'festa'],
            self::Takeaway => ['roulote', 'comida de rua', 'entrega', 'delivery'],
            self::Hotel => ['alojamento'],
            self::GuestHouse => ['hospedaria', 'guest house', 'pensao', 'alojamento'],
            self::Apartment => ['casa por dias', 'alojamento local', 'airbnb'],
            self::Clinic => ['consultorio', 'medico', 'consulta'],
            self::Lab => ['analises'],
            self::Optician => ['oculos'],
            self::Gym => ['danca', 'personal trainer', 'treino', 'fitness'],
            self::CarWash => ['lava-jato', 'lavar carro'],
            self::Garage => ['mecanico', 'pneus', 'pneu', 'eletricista auto', 'bate-chapa'],
            self::FuelStation => ['combustivel', 'gasolina', 'gasoleo', 'posto'],
            self::Supermarket => ['mercado', 'cantina', 'mercearia'],
            self::Shop => ['roupa', 'calcado', 'sapatos', 'boutique'],
            self::Electronics => ['telemovel', 'computador'],
            self::Carrier => ['unitel', 'africell', 'movicel', 'operadora', 'saldo', 'cartao sim'],
            self::Repairs => ['telemovel', 'computador', 'pc'],
            self::Laundry => ['engomadoria', 'engomar', 'lavar roupa'],
            self::Tailor => ['costureira', 'costura', 'sapateiro'],
            self::Stationery => ['reprografia', 'fotocopias', 'cybercafe', 'impressao'],
            self::HomeRepairs => ['canalizador', 'eletricista', 'pedreiro', 'pintor', 'serralheiro'],
            self::SportsField => ['futebol', 'padel', 'basquetebol', 'futsal'],
            self::EventHall => ['espaco para eventos', 'casamento', 'aniversario'],
            self::Leisure => ['praia', 'piscina', 'parque'],
            self::Events => ['fotografo', 'dj', 'decorador', 'decoracao', 'catering'],
            self::Tutoring => ['linguas', 'ingles', 'informatica', 'cursos'],
            self::DrivingSchool => ['carta de conducao'],
            default => [],
        };
    }

    /** A pesquisa (minúsculas, sem acentos) corresponde ao nome ou a um dos outros nomes? */
    public function matches(string $needle): bool
    {
        $needle = Str::lower(Str::ascii(trim($needle)));

        if ($needle === '') {
            return false;
        }

        foreach ([$this->label(), ...$this->keywords()] as $name) {
            if (str_contains(Str::lower(Str::ascii($name)), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Modelos desta categoria: o principal primeiro e, às vezes, um segundo à escolha.
     *
     * @return list<BusinessMode>
     */
    public function modes(): array
    {
        return match ($this) {
            self::Restaurant => [BusinessMode::Table, BusinessMode::Contact],
            self::Bar, self::Nightclub => [BusinessMode::Contact, BusinessMode::Table],
            self::Hotel, self::GuestHouse, self::Apartment, self::CarRental, self::EventHall => [BusinessMode::Stay],
            self::SportsField => [BusinessMode::Table],
            self::Cafe, self::Takeaway, self::Pharmacy, self::FuelStation, self::Supermarket,
            self::Shop, self::Electronics, self::Carrier, self::Stationery, self::Leisure => [BusinessMode::Contact],
            self::Optician, self::Laundry, self::Other => [BusinessMode::Service, BusinessMode::Contact],
            default => [BusinessMode::Service],
        };
    }

    /**
     * Os modelos que o dono pode escolher hoje. Enquanto o modelo da categoria
     * ainda não existe (Mesa/lugar, Quarto), o negócio fica com Contacto.
     *
     * @return list<BusinessMode>
     */
    public function availableModes(): array
    {
        $available = array_values(array_filter($this->modes(), fn (BusinessMode $m) => $m->isAvailable()));

        return $available ?: [BusinessMode::Contact];
    }

    /** O modelo com que o negócio começa. */
    public function defaultMode(): BusinessMode
    {
        return $this->availableModes()[0];
    }

    /** O modelo principal desta categoria ainda não existe (chega numa próxima fase)? */
    public function awaitsMode(): ?BusinessMode
    {
        return $this->modes()[0]->isAvailable() ? null : $this->modes()[0];
    }

    /**
     * Horário com que o negócio começa (o dono ajusta depois em Horários).
     * Cada linha: [dias (0 = domingo), abre, fecha].
     *
     * @return list<array{0: list<int>, 1: string, 2: string}>
     */
    public function defaultSchedule(): array
    {
        $everyDay = [1, 2, 3, 4, 5, 6, 0];
        $monToSat = [1, 2, 3, 4, 5, 6];
        $weekdays = [1, 2, 3, 4, 5];

        return match ($this) {
            self::Restaurant, self::Takeaway => [[$everyDay, '11:00', '22:00']],
            self::Cafe => [[$everyDay, '07:00', '20:00']],
            self::Bar, self::Nightclub => [[$everyDay, '17:00', '23:59']],
            self::Hotel, self::GuestHouse, self::Apartment => [[$everyDay, '00:00', '23:59']],
            self::Pharmacy, self::SportsField => [[$everyDay, '08:00', '22:00']],
            self::FuelStation => [[$everyDay, '06:00', '22:00']],
            self::Supermarket => [[$everyDay, '08:00', '21:00']],
            self::EventHall, self::Leisure => [[$everyDay, '08:00', '18:00']],
            self::Shop, self::Electronics, self::Carrier, self::Stationery, self::CarRental => [[$monToSat, '08:00', '19:00']],
            default => [[$weekdays, '08:00', '12:00'], [$weekdays, '13:00', '17:00'], [[6], '08:00', '13:00']],
        };
    }

    /** O horário inicial numa frase: "todos os dias 11:00–22:00", "seg–sex 08:00–12:00 e 13:00–17:00 · sáb 08:00–13:00". */
    public function defaultScheduleSummary(): string
    {
        $names = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 0 => 'dom'];
        $byDay = array_fill_keys(array_keys($names), []);

        foreach ($this->defaultSchedule() as [$days, $opens, $closes]) {
            foreach ($days as $day) {
                $byDay[$day][] = $opens === '00:00' && $closes === '23:59' ? '24 horas' : $opens.'–'.$closes;
            }
        }

        // Junta os dias seguidos com o mesmo horário.
        $groups = [];
        foreach ($byDay as $day => $ranges) {
            $text = implode(' e ', $ranges);
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['text'] === $text) {
                $groups[$last]['to'] = $day;
            } else {
                $groups[] = ['from' => $day, 'to' => $day, 'text' => $text];
            }
        }

        $parts = [];
        foreach ($groups as $group) {
            if ($group['text'] === '') {
                continue;
            }
            $days = $group['from'] === 1 && $group['to'] === 0 ? 'todos os dias'
                : ($group['from'] === $group['to'] ? $names[$group['from']] : $names[$group['from']].'–'.$names[$group['to']]);
            $parts[] = $days.' '.$group['text'];
        }

        return implode(' · ', $parts);
    }

    /**
     * Comodidades que o dono pode marcar em cada tipo de unidade (modelo Quarto).
     *
     * @return list<string>
     */
    public function amenityOptions(): array
    {
        return match ($this) {
            self::CarRental => ['Ar condicionado', 'Caixa automática', 'Caixa manual', '4x4', '7 lugares', 'Com motorista', 'Seguro incluído', 'Quilómetros ilimitados'],
            self::EventHall => ['Mesas e cadeiras', 'Som', 'Ar condicionado', 'Gerador', 'Cozinha', 'Estacionamento', 'Decoração', 'Segurança'],
            default => ['Wi-Fi', 'Ar condicionado', 'TV', 'Casa de banho privativa', 'Água quente', 'Pequeno-almoço', 'Gerador', 'Estacionamento', 'Cozinha', 'Piscina', 'Varanda', 'Frigorífico'],
        };
    }

    /**
     * Modelo Quarto: os períodos que já vêm ligados ao criar o negócio (o dono muda depois).
     *
     * @return array{rent_hours: bool, rent_days: bool, rent_months: bool}
     */
    public function defaultRentPeriods(): array
    {
        return match ($this) {
            self::Apartment => ['rent_hours' => false, 'rent_days' => true, 'rent_months' => true],
            self::EventHall => ['rent_hours' => true, 'rent_days' => true, 'rent_months' => false],
            default => ['rent_hours' => false, 'rent_days' => true, 'rent_months' => false],
        };
    }

    /** "Menu" para quem serve comida; "Catálogo" para os outros. */
    public function catalogLabel(): string
    {
        return $this->group() === 'comer' ? 'Menu' : 'Catálogo';
    }

    /** Categorias da lista, sem "Outro" (para os filtros e atalhos). */
    public static function listed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c !== self::Other));
    }

    /** @return list<self> */
    public static function inGroup(string $group): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c->group() === $group));
    }
}
