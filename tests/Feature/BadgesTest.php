<?php

namespace Tests\Feature;

use App\Enums\Party;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Support\Badges;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Selos: top da zona, responde rápido, muito procurado, clientes voltam e novo. */
class BadgesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-14 10:00:00');
        Carbon::setTestNow('2026-12-14 10:00:00');

        $this->business = $this->shop('Barbearia Kilamba', 'kilamba');
        $this->business->forceFill(['created_at' => now()->subYear()])->save();
        $this->service = $this->business->services()->first();
    }

    private function shop(string $name, string $slug): Business
    {
        $b = Business::factory()->create(['name' => $name, 'slug' => $slug, 'category' => 'barbearia', 'municipality' => 'Talatona']);
        Service::factory()->for($b)->create(['duration_minutes' => 30]);

        return $b;
    }

    private function booking(Business $b, string $status = 'completed', ?string $phone = null, string $start = '2026-12-10 09:00'): Booking
    {
        $customer = $b->customers()->firstOrCreate(['phone' => $phone ?? '92'.random_int(1000000, 9999999)], ['name' => 'Cliente']);

        return $b->bookings()->create([
            'customer_id' => $customer->id, 'code' => 'AJ-'.random_int(10000, 99999), 'manage_token' => str()->random(48),
            'starts_at' => $start, 'ends_at' => CarbonImmutable::parse($start)->addMinutes(30), 'occupied_until' => CarbonImmutable::parse($start)->addMinutes(30),
            'total_price' => 3000, 'status' => $status,
        ]);
    }

    private function reviews(Business $b, int $count, int $rating): void
    {
        foreach (range(1, $count) as $i) {
            $booking = $this->booking($b);
            $b->reviews()->create(['booking_id' => $booking->id, 'customer_id' => $booking->customer_id, 'rating' => $rating]);
        }
    }

    private function labels(Business $b): array
    {
        return array_column(Badges::for($b), 'label');
    }

    public function test_top_of_the_area(): void
    {
        $this->reviews($this->business, 5, 5);
        $second = $this->shop('Outra', 'outra');
        $this->reviews($second, 6, 4);   // média 4: não conta
        $few = $this->shop('Poucas', 'poucas');
        $this->reviews($few, 2, 5);      // poucas avaliações

        $this->assertContains('Nº 1 em Talatona', $this->labels($this->business));
        $this->assertSame(null, Badges::rank($second));
        $this->assertSame(null, Badges::rank($few));

        $this->get('/kilamba')->assertSee('Nº 1 em Talatona');
        $this->get('/explorar')->assertSee('Nº 1 em Talatona');
    }

    public function test_fast_replies(): void
    {
        foreach (range(1, 3) as $i) {
            $booking = $this->booking($this->business, 'confirmed');
            $booking->messages()->create(['sender' => Party::Customer, 'body' => 'Olá'])->forceFill(['created_at' => now()->subHours(5)])->save();
            $booking->messages()->create(['sender' => Party::Owner, 'body' => 'Sim'])->forceFill(['created_at' => now()->subHours(5)->addMinutes(20)])->save();
        }

        $this->assertContains('Responde rápido', $this->labels($this->business));
    }

    public function test_popular_and_returning_customers(): void
    {
        foreach (range(1, 10) as $i) {
            $this->booking($this->business, 'completed', '92300000'.$i);
            $this->booking($this->business, 'completed', '92300000'.$i, '2026-12-11 09:00');
        }

        $labels = $this->labels($this->business);
        $this->assertContains('Muito procurado', $labels);
        $this->assertContains('Clientes voltam', $labels);
        $this->assertNotContains('Novo', $labels);
    }

    public function test_new_business_and_owner_sees_how_to_earn(): void
    {
        $new = $this->shop('Nova', 'nova');
        $this->assertSame(['Novo'], $this->labels($new));

        $this->actingAs($this->business->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('Os seus selos')->assertSee('Responda às mensagens dos clientes em menos de 1 hora.');
    }
}
