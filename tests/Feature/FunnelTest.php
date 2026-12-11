<?php

namespace Tests\Feature;

use App\Enums\BusinessMode;
use App\Models\Business;
use App\Models\FunnelEvent;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Funil da marcação: conta os passos sem dados pessoais e mostra onde desistem. */
class FunnelTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-04 10:00:00'); // sexta
        Carbon::setTestNow('2026-12-04 10:00:00');

        $this->business = Business::factory()->create(['slug' => 'barbearia-kilamba']);
        $this->business->workingHours()->create(['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '12:00']);
        $this->service = Service::factory()->for($this->business)->create(['duration_minutes' => 30, 'price' => 3000]);
    }

    private function steps(): array
    {
        return FunnelEvent::query()->orderBy('id')->pluck('step')->all();
    }

    public function test_each_step_counts_once_per_visit(): void
    {
        Volt::test('booking.create', ['business' => $this->business])
            ->call('toggleService', $this->service->id)
            ->call('goToSchedule')
            ->call('back')
            ->call('goToSchedule')
            ->call('selectTime', '09:00')
            ->call('goToDetails')
            ->set('authMode', 'register')->set('name', 'João Manuel')->set('phone', '923 111 222')
            ->set('email', 'joao@exemplo.test')->set('password', 'password')->set('accept', true)
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame(['opened', 'step2', 'step3', 'confirm', 'booked'], $this->steps());

        // Nada que identifique a pessoa.
        $row = FunnelEvent::query()->first()->getAttributes();
        $this->assertSame(['id', 'visit', 'step', 'business_id', 'model', 'day', 'created_at'], array_keys($row));
        $this->assertSame('service', $row['model']);
        $this->assertSame(1, FunnelEvent::query()->distinct()->count('visit'));
    }

    public function test_owner_admin_and_contact_pages_do_not_count(): void
    {
        $this->actingAs($this->business->owner);
        Volt::test('booking.create', ['business' => $this->business]);

        $admin = User::factory()->client()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Volt::test('booking.create', ['business' => $this->business]);

        auth()->logout();
        $shop = Business::factory()->create(['mode' => BusinessMode::Contact]);
        Volt::test('booking.create', ['business' => $shop]);

        $this->assertSame([], $this->steps());
    }

    public function test_admin_sees_where_people_give_up(): void
    {
        foreach (range(1, 10) as $i) {
            foreach (array_slice(FunnelEvent::STEPS, 0, $i <= 2 ? 5 : ($i <= 4 ? 3 : 2)) as $step) {
                FunnelEvent::query()->create(['visit' => 'v'.$i, 'step' => $step, 'business_id' => $this->business->id, 'model' => 'service', 'day' => today()]);
            }
        }

        $admin = User::factory()->client()->create(['is_admin' => true]);
        $this->actingAs(User::factory()->client()->create())->get('/admin/funil')->assertNotFound();

        $this->actingAs($admin)->get('/admin/funil')->assertOk()
            ->assertSee('Funil da marcação')
            ->assertSee('Onde mais desistem')
            ->assertSee('Escolheu o serviço')
            ->assertSee($this->business->name);

        $page = Volt::test('admin.funnel');
        $this->assertSame(10, $page->get('counts')['opened']);
        $this->assertSame(2, $page->get('counts')['booked']);
        $this->assertSame('step3', $page->get('worst')['step']); // de 10 para 4: perdem-se 60%
    }

    public function test_old_steps_are_pruned(): void
    {
        FunnelEvent::query()->create(['visit' => 'old', 'step' => 'opened', 'day' => today()->subDays(200)]);
        FunnelEvent::query()->create(['visit' => 'new', 'step' => 'opened', 'day' => today()]);

        $this->artisan('model:prune', ['--model' => [FunnelEvent::class]])->assertSuccessful();

        $this->assertSame(['new'], FunnelEvent::query()->pluck('visit')->all());
    }
}
