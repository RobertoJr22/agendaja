<?php

namespace Tests\Feature;

use App\Actions\CreateBooking;
use App\Actions\ManageBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Marcar em grupo: várias pessoas à mesma hora, cada uma com um profissional. */
class GroupBookingTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['slug' => 'salao']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Manicure', 'duration_minutes' => 60, 'price' => 5000]);

        $this->business->staffMembers()->create(['name' => 'Joana']);
        $this->business->staffMembers()->create(['name' => 'Rita']);
        $this->business->staffMembers()->get()->each(fn ($m) => $m->services()->syncWithoutDetaching([$this->service->id]));
    }

    private function book(int $people, array $guests = [], string $start = '2026-12-07 09:00', string $phone = '923111222'): Booking
    {
        return app(CreateBooking::class)->handle($this->business, [$this->service->id], CarbonImmutable::parse($start),
            ['name' => 'Maria Costa', 'phone' => $phone, 'email' => 'maria@exemplo.ao'], true, null, null, null, null, $people, $guests);
    }

    public function test_one_booking_per_person_with_different_staff(): void
    {
        $main = $this->book(3, ['Ana', '']);

        $all = Booking::query()->where('group_code', $main->group_code)->orderBy('id')->get();
        $this->assertCount(3, $all);
        $this->assertSame([null, 'Ana', 'Acompanhante 2'], $all->pluck('guest_name')->all());
        $this->assertCount(3, $all->pluck('staff_member_id')->unique());
        $this->assertSame(5000.0, (float) $main->total_price);

        $this->get(route('booking.show', $main->manage_token))->assertOk()->assertSee('Grupo de 3 pessoas')->assertSee('Ana com');
        $this->assertStringContainsString('para Ana', $all[1]->summary());
    }

    public function test_needs_enough_free_staff(): void
    {
        $this->book(1, [], '2026-12-07 09:00', '923000001');

        $this->expectException(ValidationException::class);
        $this->book(3);
    }

    public function test_group_counts_as_one_active_booking(): void
    {
        $this->business->update(['max_active_bookings_per_phone' => 2]);
        $this->book(3);

        $this->assertNotNull($this->book(1, [], '2026-12-07 10:00')->id);
    }

    public function test_cancelling_the_main_booking_cancels_the_group(): void
    {
        $main = $this->book(2, ['Ana']);

        app(ManageBooking::class)->cancelByCustomer($main);

        $this->assertSame(0, Booking::query()->where('status', BookingStatus::Confirmed)->count());
    }

    public function test_booking_page_offers_people_and_only_times_with_enough_staff(): void
    {
        $this->book(1, [], '2026-12-07 09:00', '923000001'); // às 9h só há 2 livres

        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->assertSee('Quantas pessoas?')
            ->call('setPeople', 3)
            ->call('selectDate', '2026-12-07')
            ->assertDontSee('09:00')
            ->assertSee('10:00')
            ->assertSet('total', 15000.0);
    }
}
