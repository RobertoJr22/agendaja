<?php

namespace Tests\Feature\Owner;

use App\Enums\BookingStatus;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fase C (docs/PLANO-NEGOCIOS.md): modelo Quarto, lado do dono. */
class StayModeTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');
        Carbon::setTestNow('2026-12-04 10:00:00');
        Storage::fake('public');

        $this->business = Business::factory()->create([
            'name' => 'Residencial Kianda', 'category' => 'residencial', 'mode' => 'quarto',
            'municipality' => 'Talatona', 'neighborhood' => 'Talatona',
        ]);
        $this->actingAs($this->business->owner);
    }

    public function test_owner_creates_types_with_rooms_photos_and_amenities(): void
    {
        $page = Volt::test('units.index')
            ->call('createType')
            ->set('type_name', 'Quarto duplo')
            ->set('type_price', 25000)
            ->set('type_max_guests', 2)
            ->set('type_count', 3)
            ->set('type_amenities', ['Wi-Fi', 'Ar condicionado'])
            ->set('newPhotos', [UploadedFile::fake()->image('a.jpg', 1200, 800)])
            ->call('saveType')
            ->assertHasNoErrors();

        $type = $this->business->unitTypes()->sole();
        $this->assertSame(['Quarto 1', 'Quarto 2', 'Quarto 3'], $type->units()->pluck('name')->all());
        $this->assertSame(['Wi-Fi', 'Ar condicionado'], $type->amenities);
        $this->assertCount(1, $type->photos);
        Storage::disk('public')->assertExists($type->photos[0]);

        // Uma comodidade que não é da lista não passa.
        $page->call('editType', $type->id)->set('type_amenities', ['Heliporto'])->call('saveType')->assertHasErrors('type_amenities.0');

        // Tirar a foto apaga-a do disco.
        $path = $type->photos[0];
        $page->call('editType', $type->id)->call('removePhoto', 0)->call('saveType')->assertHasNoErrors();
        $this->assertNull($type->fresh()->photos);
        Storage::disk('public')->assertMissing($path);

        // Mais um quarto, com nome próprio.
        $page->call('createUnit', $type->id)->set('unit_name', 'Quarto 101')->call('saveUnit')->assertHasNoErrors();
        $this->assertSame(4, $type->units()->count());

        $page->assertSee('Quarto duplo')->assertSee('por noite');
    }

    public function test_car_rental_uses_its_own_words(): void
    {
        $this->business->update(['category' => 'rent-a-car']);

        $this->assertTrue($this->business->fresh()->chargesPerDay());

        Volt::test('units.index')
            ->assertSee('Viaturas')
            ->call('createType')->set('type_name', 'Toyota Hilux')->set('type_price', 60000)->set('type_max_guests', 5)->set('type_count', 2)
            ->call('saveType')->assertHasNoErrors()
            ->assertSee('por dia');

        $this->assertSame(['Viatura 1', 'Viatura 2'], $this->business->units()->pluck('name')->all());
    }

    public function test_block_dates_and_rules(): void
    {
        $type = $this->business->unitTypes()->create(['name' => 'Suite', 'price' => 40000, 'max_guests' => 2]);
        $unit = $this->business->units()->create(['unit_type_id' => $type->id, 'name' => 'Suite 1']);

        $page = Volt::test('units.index')
            ->call('openBlock', $unit->id)
            ->set('block_from', '2026-12-10')->set('block_to', '2026-12-12')->set('block_reason', 'Pintura')
            ->call('saveBlock')->assertHasNoErrors()
            ->assertSee('Pintura');
        $this->assertSame(1, $unit->blocks()->count());

        // Com uma reserva nessas datas, não se bloqueia.
        $this->business->bookings()->create([
            'customer_id' => $this->business->customers()->create(['name' => 'Ana', 'phone' => '923111222'])->id,
            'unit_type_id' => $type->id, 'unit_id' => $unit->id, 'guests' => 2,
            'stay_from' => '2026-12-20', 'stay_to' => '2026-12-22', 'nights' => 2,
            'code' => 'AJ-STAY01', 'manage_token' => str_repeat('a', 48),
            'starts_at' => '2026-12-20 14:00', 'ends_at' => '2026-12-22 12:00', 'occupied_until' => '2026-12-22 12:00',
            'status' => BookingStatus::Confirmed, 'total_price' => 80000,
        ]);
        $page->call('openBlock', $unit->id)->set('block_from', '2026-12-21')->set('block_to', '2026-12-21')
            ->call('saveBlock')->assertHasErrors('block_from');

        // E o quarto com reserva não se apaga.
        $page->call('confirmDelete', 'unit', $unit->id)->call('delete');
        $this->assertNotNull($unit->fresh());

        $page->set('checkin_time', '15:00')->set('min_nights', 2)->call('saveRules')->assertHasNoErrors();
        $this->assertSame(2, $this->business->fresh()->min_nights);
        $this->assertStringStartsWith('15:00', (string) $this->business->fresh()->checkin_time);

        $page->set('accepts_reservations', false);
        $this->assertFalse($this->business->fresh()->takesStays());
    }

    public function test_owner_cannot_touch_another_business_units(): void
    {
        $other = Business::factory()->create(['category' => 'hotel', 'mode' => 'quarto']);
        $type = $other->unitTypes()->create(['name' => 'Suite', 'price' => 40000, 'max_guests' => 2]);

        Volt::test('units.index')->call('editType', $type->id)->assertStatus(404);
    }

    public function test_only_stay_businesses_open_the_page(): void
    {
        $this->get(route('units.index'))->assertOk();

        $this->actingAs(Business::factory()->create(['category' => 'barbearia'])->owner);
        $this->get(route('units.index'))->assertRedirect(route('dashboard'));
    }
}
