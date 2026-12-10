<?php

namespace Database\Seeders;

use App\Actions\CreateBooking;
use App\Enums\BookingStatus;
use App\Enums\ComplaintAbout;
use App\Enums\ComplaintStatus;
use App\Enums\LateFeeType;
use App\Enums\Party;
use App\Enums\PaymentMethod;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Service;
use App\Models\StaffMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Negócio de demonstração em /demo, com marcações em todos os estados
 * (concluídas e pagas, faltas, canceladas, hoje e próximos dias).
 *
 * Entrar no painel: demo@agendaja.test / demo1234
 */
class DemoSeeder extends Seeder
{
    private Business $business;

    /** @var array<string, Service> */
    private array $services = [];

    /** @var array<int, Customer> */
    private array $customers = [];

    /** @var array<string, StaffMember> */
    private array $staff = [];

    public function run(): void
    {
        // Em produção, a demonstração (com palavra-passe conhecida) só entra se for pedida.
        if (! config('agendaja.demo')) {
            $this->command?->warn('Demonstração desligada (AGENDAJA_DEMO=false). Nada foi criado.');

            return;
        }

        // Recomeça do zero se já existir.
        Business::where('slug', 'demo')->delete();
        User::whereIn('email', ['demo@agendaja.test', 'cliente@agendaja.test'])->delete();
        User::where('email', 'like', 'demo-%@agendaja.test')->delete(); // negócios de exemplo do Explorar

        $owner = User::create([
            'name' => 'Carlos Demo',
            'email' => 'demo@agendaja.test',
            'password' => Hash::make('demo1234'),
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();

        $this->business = $owner->business()->create([
            'name' => 'Barbearia Estilo',
            'slug' => 'demo',
            'phone' => '923 000 000',
            'address' => 'Rua do Kilamba, Bloco T',
            'category' => 'barbearia',
            'municipality' => 'Kilamba',
            'neighborhood' => 'Cidade do Kilamba',
            'landmark' => 'Em frente ao Kero do Kilamba',
            'latitude' => -8.9947,
            'longitude' => 13.2706,
            'home_zones' => ['Belas', 'Camama', 'Kilamba', 'Kilamba Kiaxi', 'Talatona'],
            'home_fee' => 1500,
            'home_travel_minutes' => 30,
            'description' => 'Cortes clássicos e modernos, barba e tranças. Ambiente tranquilo e pontualidade.',
            'notice' => 'Isto é uma demonstração do AgendaJá: pode marcar à vontade, nenhum email real é enviado.',
            'buffer_minutes' => 5,
            'max_active_bookings_per_phone' => 10, // o cliente de demonstração já tem várias marcações e deve poder experimentar
            'late_fee_enabled' => true,
            'late_fee_type' => LateFeeType::Percent,
            'late_fee_value' => 10,
        ]);
        $this->business->createDefaultSchedule();

        foreach ([
            'corte' => ['Corte simples', 30, 3000, 'Máquina e tesoura, com acabamento.', 'both'],
            'barba' => ['Barba', 20, 2000, 'Navalha e toalha quente.', 'on_site'],
            'combo' => ['Corte + barba', 50, 4500, 'O clássico completo.', 'on_site'],
            'trancas' => ['Tranças', 120, 15000, 'Tranças nagô ou box braids. Traga o cabelo lavado.', 'both'],
            'pintura' => ['Pintura', 45, 5000, 'Coloração completa.', 'on_site'],
            'evento' => ['Corte em casa para eventos', 90, 12000, 'Para noivos e padrinhos: vamos até si.', 'home'],
        ] as $key => [$name, $duration, $price, $description, $location]) {
            $this->services[$key] = $this->business->services()->create([
                'name' => $name, 'duration_minutes' => $duration, 'price' => $price, 'description' => $description, 'location' => $location,
            ]);
        }

        $this->seedTeam();

        foreach ([
            ['João Manuel', '923111001', 'joao@exemplo.ao'],
            ['Maria da Silva', '924222002', 'maria@exemplo.ao'],
            ['Pedro Neto', '925333003', 'pedro@exemplo.ao'],
            ['Ana Domingos', '926444004', 'ana@exemplo.ao'],
            ['Edson Kiala', '927555005', 'edson@exemplo.ao'],
            ['Luísa Cassoma', '928666006', 'luisa@exemplo.ao'],
            ['Paulo Mendes', '929777007', 'paulo@exemplo.ao'],
            ['Rosa Bento', '931888008', null],
        ] as [$name, $phone, $email]) {
            $this->customers[] = $this->business->customers()->create(compact('name', 'phone', 'email'));
        }

        $this->seedBookings();
        $this->seedMessages();
        $this->seedComplaints();
        $this->seedClientAccount();
        $this->seedExploreBusinesses();
        $this->seedContactBusinesses();
        $this->seedStayBusiness();
        $this->seedCarRental();

        // Paulo faltou 3 vezes: fica bloqueado para marcar online.
        $this->customers[6]->update(['no_show_count' => 3, 'is_blocked' => true]);
        $this->customers[4]->update(['no_show_count' => 1]);
    }

    /**
     * Três profissionais: o Mateus (o primeiro registo, criado com o negócio),
     * a Joana (a única que faz tranças) e o Kelson (só ao fim da manhã e à tarde).
     */
    private function seedTeam(): void
    {
        $this->staff['mateus'] = $this->business->staffMembers()->first();
        $this->staff['mateus']->update(['name' => 'Mateus Kiala', 'color' => 'teal']);
        $this->staff['joana'] = $this->business->staffMembers()->create(['name' => 'Joana Bento', 'color' => 'violet', 'sort_order' => 1]);
        $this->staff['kelson'] = $this->business->staffMembers()->create(['name' => 'Kelson Pedro', 'color' => 'amber', 'sort_order' => 2]);

        $s = fn (string ...$keys) => collect($keys)->map(fn ($k) => $this->services[$k]->id)->all();
        $this->staff['mateus']->services()->sync($s('corte', 'barba', 'combo', 'pintura'));
        $this->staff['joana']->services()->sync($s('trancas', 'pintura', 'corte'));
        $this->staff['kelson']->services()->sync($s('corte', 'barba', 'combo'));

        // O Kelson entra às 08:00 durante a semana, mas ao sábado só vem às 09:00.
        $this->staff['kelson']->update(['uses_business_hours' => false]);
        foreach ([1, 2, 3, 4, 5] as $day) {
            $this->staff['kelson']->workingHours()->create(['weekday' => $day, 'starts_at' => '08:00', 'ends_at' => '17:00']);
        }
        $this->staff['kelson']->workingHours()->create(['weekday' => 6, 'starts_at' => '09:00', 'ends_at' => '13:00']);
    }

    private function seedBookings(): void
    {
        $now = CarbonImmutable::now();

        // [hora, cliente, serviços, profissional]: cada profissional sem sobreposições no mesmo dia,
        // mas vários clientes à mesma hora com profissionais diferentes.
        $weekday = [
            ['08:00', 0, ['corte'], 'mateus'], ['08:00', 2, ['barba'], 'kelson'], ['09:00', 1, ['trancas'], 'joana'],
            ['09:30', 5, ['combo'], 'mateus'], ['10:00', 4, ['corte'], 'kelson'], ['11:15', 7, ['corte'], 'mateus'],
            ['13:00', 3, ['pintura'], 'joana'], ['14:00', 0, ['corte'], 'kelson'], ['15:00', 4, ['barba'], 'mateus'],
            ['16:00', 7, ['corte'], 'joana'],
        ];
        $saturday = [
            ['08:00', 1, ['corte'], 'mateus'], ['08:00', 3, ['trancas'], 'joana'], ['09:00', 0, ['combo'], 'kelson'],
            ['10:30', 5, ['barba'], 'mateus'], ['11:30', 2, ['corte'], 'kelson'],
        ];

        for ($offset = -7; $offset <= 4; $offset++) {
            $day = $now->startOfDay()->addDays($offset);

            if ($day->dayOfWeek === 0) {
                continue; // domingo: fechado
            }

            $plan = $day->dayOfWeek === 6 ? $saturday : $weekday;

            foreach ($plan as $i => [$time, $customer, $services, $staff]) {
                // Dias futuros ficam com menos marcações, como na vida real.
                if ($offset > 0 && ($i + $offset) % 3 === 0) {
                    continue;
                }

                $start = $day->setTimeFromTimeString($time);
                $this->book($this->customers[$customer], $services, $start, $start->lessThan($now), ($offset + 7) * 10 + $i, staff: $staff);
            }
        }

        // Faltas do Paulo (passadas) e do Edson.
        foreach ([-20, -13, -9] as $days) {
            $day = $now->startOfDay()->addDays($days);
            $start = ($day->dayOfWeek === 0 ? $day->addDay() : $day)->setTime(10, 0);
            $this->book($this->customers[6], ['corte'], $start, true, 0, BookingStatus::NoShow);
        }
    }

    /** Cria a marcação e, se já passou, dá-lhe um desfecho realista. */
    private function book(Customer $customer, array $serviceKeys, CarbonImmutable $start, bool $past, int $seed, ?BookingStatus $force = null, string $staff = 'mateus'): Booking
    {
        $items = collect($serviceKeys)->map(fn ($key) => $this->services[$key]);
        $duration = $items->sum('duration_minutes');
        $total = (float) $items->sum('price');
        $end = $start->addMinutes($duration);

        $booking = $this->business->bookings()->create([
            'customer_id' => $customer->id,
            'staff_member_id' => $this->staff[$staff]->id,
            // Quem marca tranças costuma pedir a Joana; os outros deixam "Qualquer disponível".
            'staff_requested' => $staff === 'joana' || $seed % 3 === 0,
            'code' => CreateBooking::uniqueCode(),
            'manage_token' => Str::random(48),
            'starts_at' => $start,
            'ends_at' => $end,
            'occupied_until' => $end->addMinutes($this->business->buffer_minutes),
            'status' => BookingStatus::Confirmed,
            'is_walk_in' => $customer->email === null,
            'rules_accepted_at' => $customer->email ? $start->subDays(2) : null,
            'total_price' => $total,
        ]);

        foreach ($items as $service) {
            $booking->items()->create([
                'service_id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'price' => $service->price,
            ]);
        }

        $outcome = $force ?? match (true) {
            ! $past => BookingStatus::Confirmed,
            $seed % 17 === 5 => BookingStatus::Cancelled,
            $seed % 23 === 9 => BookingStatus::NoShow,
            default => BookingStatus::Completed,
        };

        match ($outcome) {
            BookingStatus::Completed => $this->complete($booking, $seed),
            BookingStatus::Cancelled => $booking->update([
                'status' => BookingStatus::Cancelled,
                'cancelled_by' => $seed % 2 ? Party::Customer : Party::Owner,
                'cancelled_at' => $start->subDay(),
            ]),
            BookingStatus::NoShow => $booking->update(['status' => BookingStatus::NoShow]),
            default => null,
        };

        return $booking;
    }

    private function complete(Booking $booking, int $seed): void
    {
        // A maioria chega a horas; de vez em quando há um atraso com multa (às vezes perdoada).
        $late = [0, 0, 3, 0, 8, 0, 22, 0, 0, 5][$seed % 10];
        $fee = $this->business->lateFeeFor($late, (float) $booking->total_price);
        $waived = $fee > 0 && $seed % 20 === 6;
        $methods = [PaymentMethod::Cash, PaymentMethod::Tpa, PaymentMethod::Tpa, PaymentMethod::Transfer];

        $booking->update([
            'status' => BookingStatus::Completed,
            'arrived_at' => $booking->starts_at->copy()->addMinutes($late),
            'late_minutes' => $late,
            'late_fee' => $fee,
            'late_fee_waived' => $waived,
            'paid_at' => $booking->ends_at->copy()->addMinutes($late),
            'payment_method' => $methods[$seed % 4],
            'amount_paid' => (float) $booking->total_price + ($waived ? 0 : $fee),
            'reminder_sent_at' => $booking->starts_at->copy()->subDay(),
        ]);
    }

    /**
     * Conta Cliente de demonstração (cliente@agendaja.test / demo1234): o João Manuel,
     * com as suas marcações na conta e a barbearia e o corte nos favoritos.
     */
    private function seedClientAccount(): void
    {
        $joao = $this->customers[0];

        $client = User::create([
            'name' => $joao->name,
            'email' => 'cliente@agendaja.test',
            'password' => Hash::make('demo1234'),
            'account_type' => 'client',
            'phone' => $joao->phone,
        ]);
        $client->forceFill(['email_verified_at' => now()])->save();

        $joao->bookings()->update(['user_id' => $client->id]);

        $client->favorites()->create(['business_id' => $this->business->id]);
        $client->favorites()->create(['business_id' => $this->business->id, 'service_id' => $this->services['corte']->id]);
    }

    /**
     * Mais alguns negócios de exemplo, para o Explorar ter que mostrar.
     *
     * Donos demo-*@agendaja.test (sem uso no painel), horário inicial e 3 serviços.
     */
    private function seedExploreBusinesses(): void
    {
        $examples = [
            ['Salão Rainha Ginga', 'demo-salao', 'salao', 'Talatona', 'Talatona', 'Rua do Talatona Shopping', -8.9160, 13.1830, [
                ['Tranças box braids', 240, 15000], ['Lavar e secar', 45, 4000], ['Manicure', 40, 3500]]],
            ['Unhas da Nádia', 'demo-unhas', 'unhas', 'Maianga', 'Alvalade', 'Rua Comandante Gika', -8.8270, 13.2370, [
                ['Gel nas mãos', 60, 6000], ['Pedicure', 45, 4500], ['Verniz simples', 20, 1500]]],
            ['Kudiwana Spa', 'demo-spa', 'massagem', 'Ingombota', 'Ingombota', 'Largo do Kinaxixi', -8.8160, 13.2390, [
                ['Massagem relaxante', 60, 18000], ['Massagem às costas', 30, 9000], ['Esfoliação', 45, 12000]]],
            ['Foto Estúdio Mwangolé', 'demo-foto', 'outro', 'Viana', 'Zango 1', null, null, null, [
                ['Sessão fotográfica', 60, 20000], ['Foto tipo passe', 15, 1000], ['Sessão de família', 90, 30000]]],
        ];

        foreach ($examples as [$name, $slug, $category, $municipality, $neighborhood, $address, $lat, $lng, $services]) {
            $owner = User::create(['name' => $name, 'email' => $slug.'@agendaja.test', 'password' => Hash::make(Str::random(32))]);
            $owner->forceFill(['email_verified_at' => now()])->save();

            $business = $owner->business()->create([
                'name' => $name,
                'slug' => $slug,
                'phone' => '92'.random_int(1000000, 9999999),
                'category' => $category,
                'category_other' => $category === 'outro' ? 'Fotografia' : null,
                'municipality' => $municipality,
                'neighborhood' => $neighborhood,
                'address' => $address,
                'latitude' => $lat,
                'longitude' => $lng,
                'notice' => 'Negócio de exemplo da demonstração.',
            ]);
            $business->createDefaultSchedule();

            foreach ($services as [$serviceName, $duration, $price]) {
                $business->services()->create(['name' => $serviceName, 'duration_minutes' => $duration, 'price' => $price]);
            }
        }
    }

    /**
     * Negócios de outros modelos, para o Explorar mostrar mais do que serviços:
     * um restaurante com reserva de mesa e dois "Só contacto" (menu/catálogo + WhatsApp).
     */
    private function seedContactBusinesses(): void
    {
        $examples = [
            ['Restaurante Muxima', 'demo-restaurante', 'restaurante', 'Belas', 'Morro Bento', 'Rua do Morro Bento', -8.8900, 13.1950, [
                ['Muamba de galinha', 'Com funge e feijão de óleo de palma', 4500], ['Calulu de peixe', 'Peixe seco, quiabos e batata-doce', 5000],
                ['Mufete', 'Peixe grelhado, banana-pão e mandioca', 6500], ['Sumo de múcua', null, 1200]]],
            ['Farmácia Saúde Viva', 'demo-farmacia', 'farmacia', 'Kilamba', 'Cidade do Kilamba', 'Bloco R, loja 3', -8.9970, 13.2700, [
                ['Paracetamol 500 mg', 'Caixa de 20 comprimidos', 900], ['Teste de malária', 'Teste rápido', 2500], ['Protetor solar FPS 50', null, 7500]]],
            ['Café Kianda', 'demo-cafe', 'cafe', 'Ingombota', 'Ingombota', 'Rua Rainha Ginga', -8.8140, 13.2340, [
                ['Café expresso', null, 500], ['Galão', null, 900], ['Pão com chouriço', null, 1500]]],
        ];

        foreach ($examples as [$name, $slug, $category, $municipality, $neighborhood, $address, $lat, $lng, $items]) {
            $owner = User::create(['name' => $name, 'email' => $slug.'@agendaja.test', 'password' => Hash::make(Str::random(32))]);
            $owner->forceFill(['email_verified_at' => now()])->save();
            $phone = '92'.random_int(1000000, 9999999);

            $business = $owner->business()->create([
                'name' => $name,
                'slug' => $slug,
                'phone' => $phone,
                'whatsapp' => $phone,
                'category' => $category,
                'mode' => $category === 'restaurante' ? 'mesa' : 'contacto',
                'municipality' => $municipality,
                'neighborhood' => $neighborhood,
                'address' => $address,
                'latitude' => $lat,
                'longitude' => $lng,
                'notice' => 'Negócio de exemplo da demonstração.',
            ]);
            $business->createDefaultSchedule();

            foreach ($items as $position => [$itemName, $description, $price]) {
                $business->catalogItems()->create(['name' => $itemName, 'description' => $description, 'price' => $price, 'position' => $position + 1]);
            }

            if ($business->usesTables()) {
                $this->seedTables($business);
            }
        }
    }

    /** Uma residencial com reserva de quartos: 3 tipos, 6 quartos e uma estadia de exemplo. */
    private function seedStayBusiness(): void
    {
        $owner = User::create(['name' => 'Residencial Kianda', 'email' => 'demo-residencial@agendaja.test', 'password' => Hash::make(Str::random(32))]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $phone = '92'.random_int(1000000, 9999999);

        $business = $owner->business()->create([
            'name' => 'Residencial Kianda',
            'slug' => 'demo-residencial',
            'phone' => $phone,
            'whatsapp' => $phone,
            'category' => 'residencial',
            'mode' => 'quarto',
            'municipality' => 'Ingombota',
            'neighborhood' => 'Ilha de Luanda',
            'address' => 'Avenida Murtala Mohamed',
            'latitude' => -8.7930,
            'longitude' => 13.2210,
            'notice' => 'Negócio de exemplo da demonstração.',
        ]);
        $business->createDefaultSchedule();

        $types = [
            ['Quarto individual', 'Cama de solteiro, ideal para quem viaja em trabalho.', ['Wi-Fi', 'Ar condicionado'], 1, 18000, 2],
            ['Quarto duplo', 'Cama de casal e varanda.', ['Wi-Fi', 'Ar condicionado', 'TV', 'Pequeno-almoço'], 2, 25000, 3],
            ['Suite familiar', 'Dois quartos e sala, vista para o mar.', ['Wi-Fi', 'Ar condicionado', 'TV', 'Pequeno-almoço', 'Cozinha'], 4, 45000, 1],
        ];

        foreach ($types as $position => [$name, $description, $amenities, $guests, $price, $count]) {
            $type = $business->unitTypes()->create([
                'name' => $name, 'description' => $description, 'amenities' => $amenities,
                'max_guests' => $guests, 'price' => $price, 'position' => $position + 1,
            ]);

            foreach (range(1, $count) as $i) {
                $business->units()->create([
                    'unit_type_id' => $type->id,
                    'name' => ($guests === 4 ? 'Suite ' : 'Quarto ').($business->units()->count() + 1),
                    'position' => $business->units()->count() + 1,
                ]);
            }
        }
    }

    /** Um rent-a-car que aluga por horas, dias e meses (Fase D). */
    private function seedCarRental(): void
    {
        $owner = User::create(['name' => 'Kianda Rent-a-Car', 'email' => 'demo-rentacar@agendaja.test', 'password' => Hash::make(Str::random(32))]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $phone = '92'.random_int(1000000, 9999999);

        $business = $owner->business()->create([
            'name' => 'Kianda Rent-a-Car',
            'slug' => 'demo-rentacar',
            'phone' => $phone,
            'whatsapp' => $phone,
            'category' => 'rent-a-car',
            'mode' => 'quarto',
            'municipality' => 'Talatona',
            'neighborhood' => 'Talatona',
            'address' => 'Via S8, junto ao Belas Shopping',
            'latitude' => -8.9200,
            'longitude' => 13.1850,
            'rent_hours' => true,
            'rent_days' => true,
            'rent_months' => true,
            'min_hours' => 2,
            'prep_minutes' => 30,
            'notice' => 'Negócio de exemplo da demonstração.',
        ]);
        $business->createDefaultSchedule();

        $types = [
            ['Económico', 'Pequeno e poupado, ideal para a cidade.', ['Ar condicionado', 'Bluetooth'], 4, 4000, 25000, 550000, ['LD-11-22-AA', 'LD-33-44-AB']],
            ['SUV', 'Espaçoso, para estrada e família.', ['Ar condicionado', '4x4', 'GPS'], 5, 7000, 45000, 950000, ['LD-55-66-AC', 'LD-77-88-AD']],
            ['Carrinha 9 lugares', 'Para grupos e eventos.', ['Ar condicionado'], 9, 9000, 60000, 1200000, ['LD-99-00-AE']],
        ];

        foreach ($types as $position => [$name, $description, $amenities, $seats, $hour, $day, $month, $plates]) {
            $type = $business->unitTypes()->create([
                'name' => $name, 'description' => $description, 'amenities' => $amenities, 'max_guests' => $seats,
                'price_hour' => $hour, 'price' => $day, 'price_month' => $month, 'position' => $position + 1,
            ]);

            foreach ($plates as $plate) {
                $business->units()->create(['unit_type_id' => $type->id, 'name' => $plate, 'position' => $business->units()->count() + 1]);
            }
        }
    }

    /** Sala principal (mesas de 2, 4 e 8), esplanada e Sala VIP com consumo mínimo. */
    private function seedTables(Business $business): void
    {
        $zones = [
            ['Sala principal', null, null, null, [2, 2, 4, 4, 4, 8]],
            ['Esplanada', 'Ao ar livre, com vista para o morro.', null, null, [2, 4, 4]],
            ['Sala VIP', 'Sala reservada, com ar condicionado.', 50000, 4, [8]],
        ];

        foreach ($zones as $position => [$name, $description, $minSpend, $minParty, $seats]) {
            $zone = $business->zones()->create([
                'name' => $name, 'description' => $description, 'min_spend' => $minSpend,
                'min_party' => $minParty, 'position' => $position + 1,
            ]);

            foreach ($seats as $i => $max) {
                $business->spots()->create([
                    'zone_id' => $zone->id,
                    'name' => ($name === 'Sala VIP' ? 'Mesa VIP ' : ($name === 'Esplanada' ? 'Esplanada ' : 'Mesa ')).($i + 1),
                    'max_seats' => $max,
                    'position' => $business->spots()->count() + 1,
                ]);
            }
        }
    }

    /** Três reclamações privadas recentes: duas por resolver e uma já respondida. */
    private function seedComplaints(): void
    {
        $recent = $this->business->bookings()
            ->where('status', BookingStatus::Completed)
            ->where('ends_at', '>=', now()->subDays(6))
            ->whereHas('customer', fn ($q) => $q->whereNotNull('email'))
            ->latest('starts_at')
            ->get()
            ->unique('customer_id')
            ->values();

        $examples = [
            [ComplaintAbout::Staff, 'Esperei quase 20 minutos depois da hora marcada e ninguém me avisou. O atendimento em si foi bom, mas a espera estragou a manhã.', null, 2],
            [ComplaintAbout::Service, 'O corte ficou mais curto do que pedi dos lados. Mostrei uma foto e mesmo assim não ficou como queria.', null, 1],
            [ComplaintAbout::Both, 'A barba ficou irregular e o profissional estava sempre ao telefone durante o atendimento.',
                'Peço imensa desculpa, não é o nosso padrão. Já falei com a equipa sobre o uso do telefone. Venha cá esta semana para acertarmos a barba, sem custo.', 4],
        ];

        foreach ($examples as $i => [$about, $body, $reply, $daysAgo]) {
            if (! $booking = $recent->get($i)) {
                break;
            }

            $created = now()->subDays(min($daysAgo, (int) $booking->ends_at->diffInDays(now())))->subHours($i + 1);

            $complaint = new Complaint([
                'booking_id' => $booking->id,
                'staff_member_id' => $booking->staff_member_id,
                'about' => $about,
                'body' => $body,
                'reply' => $reply,
                'replied_at' => $reply ? $created->copy()->addHours(3) : null,
                'status' => $reply ? ComplaintStatus::Resolved : ComplaintStatus::Open,
                'resolved_at' => $reply ? $created->copy()->addHours(3) : null,
            ]);
            $complaint->business_id = $this->business->id;
            $complaint->created_at = $complaint->updated_at = $created;
            $complaint->save();
        }
    }

    private function seedMessages(): void
    {
        $next = $this->business->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->take(2)
            ->get();

        if ($first = $next->first()) {
            $first->messages()->forceCreate(['sender' => Party::Customer, 'body' => 'Vou atrasar cerca de 10 minutos.', 'late_minutes' => 10, 'created_at' => now()->subMinutes(12), 'updated_at' => now()->subMinutes(12)]);
            $first->messages()->forceCreate(['sender' => Party::Customer, 'body' => 'Estou a apanhar o táxi, desculpe!', 'created_at' => now()->subMinutes(10)]);
        }

        if ($second = $next->get(1)) {
            $second->messages()->forceCreate(['sender' => Party::Customer, 'body' => 'Posso levar o meu filho para cortar também?', 'created_at' => now()->subHours(3), 'read_at' => now()->subHours(2)]);
            $second->messages()->forceCreate(['sender' => Party::Owner, 'body' => 'Claro! Marque mais um corte logo a seguir para garantir a vaga.', 'created_at' => now()->subHours(2)]);
        }
    }
}
