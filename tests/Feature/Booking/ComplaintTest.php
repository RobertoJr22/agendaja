<?php

namespace Tests\Feature\Booking;

use App\Actions\HandleComplaint;
use App\Enums\BookingStatus;
use App\Enums\ComplaintStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Complaint;
use App\Models\Service;
use App\Notifications\Channels\TextChannel;
use App\Notifications\ComplaintReplied;
use App\Notifications\NewComplaintForOwner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ComplaintTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        Carbon::setTestNow('2026-12-10 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create();
    }

    private function booking(string $status = 'completed', string $start = '2026-12-08 09:00', ?Business $business = null, ?string $email = 'maria@exemplo.ao'): Booking
    {
        $business ??= $this->business;
        $service = Service::factory()->for($business)->create(['name' => 'Corte', 'duration_minutes' => 30]);
        $customer = $business->customers()->create(['name' => 'Maria Costa', 'phone' => '923'.random_int(100000, 999999), 'email' => $email]);
        $booking = $business->bookings()->create([
            'customer_id' => $customer->id, 'code' => 'AJ-'.random_int(1000, 9999), 'manage_token' => str()->random(48),
            'starts_at' => $start, 'ends_at' => CarbonImmutable::parse($start)->addMinutes(30), 'occupied_until' => CarbonImmutable::parse($start)->addMinutes(30),
            'total_price' => 3000, 'status' => $status,
        ]);
        $booking->items()->create(['service_id' => $service->id, 'name' => 'Corte', 'duration_minutes' => 30, 'price' => 3000]);

        return $booking;
    }

    public function test_customer_complains_on_completed_booking_and_owner_is_notified(): void
    {
        $booking = $this->booking();

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->assertSee('Algo correu mal?')
            ->set('complaining', true)
            ->set('complaintAbout', 'staff')
            ->set('complaintBody', 'Esperei 20 minutos e ninguém me avisou.')
            ->call('submitComplaint')
            ->assertHasNoErrors()
            ->assertSee('A sua reclamação')
            ->assertSee('O negócio ainda não respondeu');

        $complaint = Complaint::sole();
        $this->assertSame($this->business->id, $complaint->business_id);
        $this->assertSame($booking->staff_member_id, $complaint->staff_member_id);
        $this->assertSame(ComplaintStatus::Open, $complaint->status);
        Notification::assertSentTo($this->business->owner, NewComplaintForOwner::class);
    }

    public function test_cannot_complain_before_completion(): void
    {
        $booking = $this->booking('confirmed', '2026-12-11 09:00');

        Volt::test('booking.show', ['token' => $booking->manage_token])->assertDontSee('Algo correu mal?');

        $this->expectException(ValidationException::class);
        app(HandleComplaint::class)->submit($booking, 'service', 'O serviço foi mau, não gostei nada.');
    }

    public function test_cannot_complain_after_seven_days(): void
    {
        $booking = $this->booking(start: '2026-12-02 09:00');

        $this->assertFalse(HandleComplaint::canComplain($booking));
        Volt::test('booking.show', ['token' => $booking->manage_token])->assertDontSee('Algo correu mal?');

        $this->expectException(ValidationException::class);
        app(HandleComplaint::class)->submit($booking, 'service', 'O serviço foi mau, não gostei nada.');
    }

    public function test_only_one_complaint_per_booking(): void
    {
        $booking = $this->booking();
        app(HandleComplaint::class)->submit($booking, 'service', 'O corte ficou muito curto.');

        $this->assertFalse(HandleComplaint::canComplain($booking));

        try {
            app(HandleComplaint::class)->submit($booking, 'both', 'Mais uma reclamação sobre o mesmo.');
            $this->fail('Devia recusar a segunda reclamação.');
        } catch (ValidationException) {
        }

        $this->assertSame(1, Complaint::count());
    }

    public function test_complaint_needs_a_description(): void
    {
        $booking = $this->booking();

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->set('complaining', true)
            ->set('complaintBody', 'Mau')
            ->call('submitComplaint')
            ->assertHasErrors('complaintBody');

        $this->assertSame(0, Complaint::count());
    }

    public function test_owner_sees_only_own_complaints_and_replies(): void
    {
        $mine = app(HandleComplaint::class)->submit($this->booking(), 'service', 'O corte ficou muito curto dos lados.');
        $other = app(HandleComplaint::class)->submit($this->booking(business: Business::factory()->create()), 'service', 'Reclamação de outro negócio aqui.');

        $this->actingAs($this->business->owner);

        Volt::test('complaints.index')
            ->assertSee('O corte ficou muito curto dos lados.')
            ->assertDontSee('Reclamação de outro negócio aqui.')
            ->call('openReply', $mine->id)
            ->set('reply', 'Peço desculpa. Volte cá para acertarmos, sem custo.')
            ->call('sendReply')
            ->assertHasNoErrors();

        $mine->refresh();
        $this->assertSame(ComplaintStatus::Resolved, $mine->status);
        $this->assertNotNull($mine->replied_at);
        Notification::assertSentTo($mine->booking->customer, ComplaintReplied::class);

        // Não mexe em reclamações de outro negócio.
        Volt::test('complaints.index')->call('openReply', $other->id)->assertStatus(404);
    }

    public function test_reply_without_email_stays_on_the_booking_page(): void
    {
        $booking = $this->booking(email: null);
        $complaint = app(HandleComplaint::class)->submit($booking, 'service', 'O corte ficou muito curto dos lados.');

        app(HandleComplaint::class)->reply($complaint, 'Lamentamos muito. Venha cá esta semana.', resolve: false);

        // Sem email: só o aviso por SMS/WhatsApp.
        Notification::assertSentTo($booking->customer, ComplaintReplied::class, fn ($n, array $channels) => $channels === [TextChannel::class]);
        $this->assertTrue($complaint->fresh()->isOpen());

        Volt::test('booking.show', ['token' => $booking->manage_token])
            ->assertSee('Lamentamos muito. Venha cá esta semana.')
            ->assertSee('Aberta');
    }

    public function test_owner_resolves_and_reopens_and_filters(): void
    {
        $complaint = app(HandleComplaint::class)->submit($this->booking(), 'service', 'O corte ficou muito curto dos lados.');
        $this->actingAs($this->business->owner);

        Volt::test('complaints.index')
            ->call('resolve', $complaint->id)
            ->assertDontSee('O corte ficou muito curto dos lados.') // o filtro por defeito mostra só as abertas
            ->call('setFilter', 'resolved')
            ->assertSee('O corte ficou muito curto dos lados.')
            ->call('reopen', $complaint->id);

        $this->assertTrue($complaint->fresh()->isOpen());
    }

    public function test_team_and_sidebar_show_complaint_counts(): void
    {
        $booking = $this->booking();
        app(HandleComplaint::class)->submit($booking, 'staff', 'O profissional estava sempre ao telefone.');

        $this->actingAs($this->business->owner)
            ->get(route('team.index'))
            ->assertOk()
            ->assertSee('1 reclamação · 1 por resolver')
            ->assertSee('Reclamações');
    }

    public function test_complaint_about_staff_needs_a_professional(): void
    {
        $booking = $this->booking();
        $booking->update(['staff_member_id' => null]);

        $this->expectException(ValidationException::class);
        app(HandleComplaint::class)->submit($booking->fresh(), 'staff', 'O profissional estava sempre ao telefone.');
    }

    public function test_complaint_status_labels(): void
    {
        $this->assertSame('Aberta', ComplaintStatus::Open->label());
        $this->assertSame(BookingStatus::Completed, $this->booking()->status);
    }
}
