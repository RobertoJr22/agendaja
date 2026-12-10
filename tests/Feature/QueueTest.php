<?php

namespace Tests\Feature;

use App\Actions\HandleQueue;
use App\Models\Business;
use App\Models\QueueEntry;
use App\Models\Service;
use App\Models\User;
use App\Notifications\QueueTurn;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Fila virtual ao vivo: abrir, entrar, chamar, avisos e tempo de espera. */
class QueueTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-07 09:00:00');
        Carbon::setTestNow('2026-12-07 09:00:00');
        Notification::fake();

        $this->business = Business::factory()->create(['name' => 'Barbearia Kilamba', 'slug' => 'kilamba', 'category' => 'barbearia', 'municipality' => 'Talatona']);
        $this->service = Service::factory()->for($this->business)->create(['name' => 'Corte simples', 'duration_minutes' => 30, 'price' => 3000]);
    }

    private function client(string $name = 'Maria Costa'): User
    {
        return User::factory()->client()->create(['name' => $name]);
    }

    private function open(): void
    {
        app(HandleQueue::class)->setOpen($this->business, true);
        $this->business->refresh();
    }

    public function test_closed_queue_does_not_show_and_cannot_be_joined(): void
    {
        $this->get('/kilamba')->assertOk()->assertDontSee('Fila ao vivo');

        $this->expectException(ValidationException::class);
        app(HandleQueue::class)->join($this->business, $this->client());
    }

    public function test_owner_opens_and_client_joins_from_the_business_page(): void
    {
        $this->actingAs($this->business->owner);
        Volt::test('queue.index')->set('open', true)->assertSee('Fila aberta');
        $this->assertTrue($this->business->fresh()->queue_open);

        $this->get('/kilamba')->assertSee('Fila ao vivo')->assertSee('Ninguém à espera');

        $client = $this->client();
        $this->actingAs($client);
        Volt::test('queue.join', ['business' => $this->business->fresh()])
            ->call('start')
            ->set('service', (string) $this->service->id)
            ->call('join')
            ->assertRedirect(route('queue.show', QueueEntry::sole()->token));

        $entry = QueueEntry::sole();
        $this->assertSame(1, $entry->number);
        $this->get(route('queue.show', $entry->token))->assertOk()->assertSee('A sua senha')->assertSee('pessoas à frente')->assertSee('Corte simples');
        $this->get(route('client.home'))->assertSee('Na fila em Barbearia Kilamba');

        // Entrar outra vez devolve a mesma senha.
        $this->assertTrue(app(HandleQueue::class)->join($this->business, $client)->is($entry));
    }

    public function test_guests_go_to_login(): void
    {
        $this->open();

        Volt::test('queue.join', ['business' => $this->business])->call('start')->assertRedirect(route('login', ['tipo' => 'client']));
    }

    public function test_position_and_wait_time(): void
    {
        $this->open();
        $queue = app(HandleQueue::class);
        $a = $queue->join($this->business, $this->client('A'), $this->service->id);
        $b = $queue->join($this->business, $this->client('B'), $this->service->id);
        $c = $queue->join($this->business, $this->client('C'));

        $this->assertSame([0, 1, 2], [$queue->ahead($a), $queue->ahead($b), $queue->ahead($c)]);
        $this->assertSame(60, $queue->waitMinutes($this->business, $c)); // 2 × 30 min, 1 profissional

        $queue->call($a); // a ser atendido conta metade
        $this->assertSame(45, $queue->waitMinutes($this->business, $c));
    }

    public function test_calls_and_warns_the_customer(): void
    {
        $this->open();
        $queue = app(HandleQueue::class);
        $users = collect(range(1, 4))->map(fn ($i) => $this->client("Cliente $i"));
        $entries = $users->map(fn ($u) => $queue->join($this->business, $u));

        $this->actingAs($this->business->owner);
        Volt::test('queue.index')->call('callNext')->assertSee('Atendido');

        $this->assertTrue($entries[0]->fresh()->isCalled());
        Notification::assertSentTo($users[0], QueueTurn::class, fn ($n) => $n->kind === 'now');
        // O 4.º tinha 3 à frente; agora tem 2: recebe «Está quase».
        Notification::assertSentTo($users[3], QueueTurn::class, fn ($n) => $n->kind === 'soon');
        Notification::assertNotSentTo($users[1], QueueTurn::class);

        Volt::test('queue.index')->call('served', $entries[0]->id)->call('noShow', $entries[1]->id);
        $this->assertSame(QueueEntry::SERVED, $entries[0]->fresh()->status);
        $this->assertSame(QueueEntry::WAITING, $entries[1]->fresh()->status); // só se marca «Não apareceu» a quem foi chamado
    }

    public function test_walk_in_and_leaving(): void
    {
        $this->actingAs($this->business->owner);
        Volt::test('queue.index')->call('openWalkIn')->set('walkInName', 'Sr. Domingos')->call('addWalkIn')->assertSee('Sr. Domingos')->assertSee('balcão');

        $this->open();
        $entry = app(HandleQueue::class)->join($this->business, $this->client());
        $this->assertSame(2, $entry->number);

        Volt::test('queue.show', ['token' => $entry->token])->call('leave')->assertSee('Saiu da fila');
        $this->assertSame(QueueEntry::LEFT, $entry->fresh()->status);
    }

    public function test_numbers_restart_each_day(): void
    {
        $this->open();
        app(HandleQueue::class)->join($this->business, $this->client());

        Carbon::setTestNow('2026-12-08 09:00:00');
        $this->assertSame(1, app(HandleQueue::class)->join($this->business, $this->client('Outro'))->number);
    }
}
