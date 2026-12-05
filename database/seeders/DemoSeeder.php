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
            'address' => 'Rua do Kilamba, Bloco T, Luanda',
            'description' => 'Cortes clássicos e modernos, barba e tranças. Ambiente tranquilo e pontualidade.',
            'notice' => 'Isto é uma demonstração do AgendaJá: pode marcar à vontade, nenhum email real é enviado.',
            'buffer_minutes' => 5,
            'late_fee_enabled' => true,
            'late_fee_type' => LateFeeType::Percent,
            'late_fee_value' => 10,
        ]);
        $this->business->createDefaultSchedule();

        foreach ([
            'corte' => ['Corte simples', 30, 3000, 'Máquina e tesoura, com acabamento.'],
            'barba' => ['Barba', 20, 2000, 'Navalha e toalha quente.'],
            'combo' => ['Corte + barba', 50, 4500, 'O clássico completo.'],
            'trancas' => ['Tranças', 120, 15000, 'Tranças nagô ou box braids. Traga o cabelo lavado.'],
            'pintura' => ['Pintura', 45, 5000, 'Coloração completa.'],
        ] as $key => [$name, $duration, $price, $description]) {
            $this->services[$key] = $this->business->services()->create([
                'name' => $name, 'duration_minutes' => $duration, 'price' => $price, 'description' => $description,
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
