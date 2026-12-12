<?php

namespace Tests\Feature\Booking;

use App\Actions\CreateBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create(['slug' => 'barbearia-kilamba', 'notice' => 'Hoje fechamos às 15h']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 3000]);
    }

    public function test_public_page_shows_business_services_and_notice(): void
    {
        $this->get('/barbearia-kilamba')
            ->assertOk()
            ->assertSee($this->business->name)
            ->assertSee('Corte simples')
            ->assertSee('Hoje fechamos às 15h');
    }

    public function test_unknown_business_returns_404(): void
    {
        $this->get('/nao-existe')->assertNotFound();
    }

    public function test_full_booking_flow(): void
    {
        $component = Volt::test('booking.create', ['business' => $this->business])
            ->call('goToSchedule')
            ->assertHasErrors('services')
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->assertSet('step', 2)
            ->assertSet('date', '2026-12-07') // primeira segunda-feira com vagas
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->assertSet('step', 3)
            ->set('name', 'João Manuel')
            ->set('phone', '923 111 222')
            ->set('authMode', 'register')
            ->set('email', 'joao@exemplo.test')
            ->set('password', 'password')
            ->call('confirm')
            ->assertHasErrors('accept')
            ->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        // Criou a conta Cliente ali mesmo e a marcação ficou nela.
        $booking = Booking::sole();
        $user = User::where('email', 'joao@exemplo.test')->sole();
        $this->assertTrue($user->isClient());
        $this->assertSame('923111222', $user->phone);
        $this->assertSame($user->id, $booking->user_id);
        $this->assertAuthenticatedAs($user);
        $component->assertRedirect(route('client.home', ['nova' => $booking->id]));
        $this->assertSame('2026-12-07 09:00', $booking->starts_at->format('Y-m-d H:i'));
    }

    public function test_customer_chooses_a_professional(): void
    {
        $ana = $this->business->staffMembers()->first();
        $ana->update(['name' => 'Ana Costa']);
        $bruno = $this->business->staffMembers()->create(['name' => 'Bruno Lopes']);
        $bruno->services()->attach($this->service);

        // A Ana já tem as 09:00; com o Bruno, as 09:00 continuam livres.
        $this->business->bookings()->create([
            'customer_id' => $this->business->customers()->create(['name' => 'X', 'phone' => '923000000'])->id,
            'staff_member_id' => $ana->id, 'code' => 'AJ-1', 'manage_token' => str_repeat('b', 48),
            'starts_at' => '2026-12-07 09:00', 'ends_at' => '2026-12-07 09:30', 'occupied_until' => '2026-12-07 09:30', 'total_price' => 3000,
        ]);

        $component = Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->assertSee('Com quem?')
            ->assertSee('Qualquer disponível')
            ->call('selectStaff', $ana->id)
            ->assertSet('staffId', $ana->id);

        $this->assertNotContains('09:00', collect($component->instance()->availableTimes)->flatten()->all());

        $component->call('selectStaff', $bruno->id)
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->set('authMode', 'register')->set('name', 'João Manuel')->set('phone', '923 111 222')->set('email', 'joao@exemplo.test')->set('password', 'password')->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $booking = Booking::where('code', '!=', 'AJ-1')->sole();
        $this->assertSame($bruno->id, $booking->staff_member_id);
        $this->assertTrue($booking->staff_requested);

        auth()->logout(); // com sessão, o cliente vai para «Marcações»; aqui vê-se a página pelo link
        $this->get(route('booking.show', $booking->manage_token))->assertSee('Vai ser atendido por')->assertSee('Bruno Lopes');

        // Depois de concluída, o texto passa para o passado.
        $booking->update(['status' => 'completed']);
        $this->get(route('booking.show', $booking->manage_token))
            ->assertSee('Atendido por')
            ->assertDontSee('Vai ser atendido por')
            ->assertSee('Bruno Lopes');
    }

    public function test_staff_step_is_hidden_with_a_single_professional(): void
    {
        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->assertDontSee('Com quem?');
    }

    public function test_slot_taken_meanwhile_sends_customer_back_to_schedule(): void
    {
        $component = Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails');

        // Outra pessoa marca o mesmo horário entretanto.
        (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'Outra', 'phone' => '924000000', 'email' => 'o@o.test'], true);

        $component->set('authMode', 'register')->set('name', 'João')->set('phone', '923111222')->set('email', 'j@j.test')->set('password', 'password')->set('accept', true)
            ->call('confirm')
            ->assertHasErrors('slot')
            ->assertSet('step', 2)
            ->assertSet('time', null);

        $this->assertSame(1, Booking::count());
    }

    public function test_confirmation_page_and_cancellation(): void
    {
        $booking = (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'João', 'phone' => '923111222', 'email' => 'j@j.test'], true);

        $this->get(route('booking.show', $booking->manage_token))
            ->assertOk()
            ->assertSee($booking->code)
            ->assertSee('3.000 Kz');

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->call('cancel')
            ->assertHasNoErrors();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_cannot_cancel_after_deadline(): void
    {
        $booking = (new CreateBooking)->handle($this->business, [$this->service->id], CarbonImmutable::parse('2026-12-07 09:00'),
            ['name' => 'João', 'phone' => '923111222', 'email' => 'j@j.test'], true);

        Carbon::setTestNow('2026-12-07 07:30:00'); // 1h30 antes; prazo é 2h

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->call('cancel')
            ->assertHasErrors('cancel');

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_invalid_token_returns_404(): void
    {
        $this->get('/marcacao/'.str_repeat('a', 48))->assertNotFound();
    }
}
