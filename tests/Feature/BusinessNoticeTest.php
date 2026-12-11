<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessNotice;
use App\Models\ProblemReport;
use App\Models\User;
use App\Notifications\BusinessNoticeSent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class BusinessNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_notices_a_business_from_a_report(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $business = Business::factory()->create(['name' => 'Barbearia Atrasada']);
        $report = ProblemReport::create(['role' => 'guest', 'category' => 'business_conduct', 'body' => 'Estava fechado à hora marcada.', 'business_id' => $business->id]);

        $this->actingAs($admin);
        $this->get('/admin/reportes')->assertSee('Avisar o negócio');

        Volt::test('admin.notice-business')
            ->call('open', $business->id, $report->id)
            ->assertSee('Avisar Barbearia Atrasada')
            ->set('level', 'final')
            ->set('body', 'Clientes encontraram o espaço fechado. Mantenha o horário atualizado.')
            ->call('send')
            ->assertHasNoErrors()
            ->assertDispatched('notice-sent');

        $notice = BusinessNotice::sole();
        $this->assertSame('final', $notice->level);
        $this->assertSame($report->id, $notice->problem_report_id);
        $this->assertSame('reviewing', $report->fresh()->status);
        Notification::assertSentTo($business->owner, BusinessNoticeSent::class);
        $this->get('/admin/registo')->assertSee('avisou negócio');
        $this->get('/admin/negocios')->assertSee('1 aviso (1 por ler)');
    }

    public function test_owner_sees_banner_and_acknowledges(): void
    {
        $business = Business::factory()->create();
        $notice = $business->notices()->create(['level' => 'warning', 'body' => 'Responda às reclamações dos clientes.']);

        $this->actingAs($business->owner);
        $this->get('/dashboard')->assertSee('Advertência da equipa do AgendaJá')->assertSee('Responda às reclamações');
        $this->get('/avisos')->assertOk()->assertSee('Li e compreendi');

        Volt::test('notices.index')->call('acknowledge', $notice->id);

        $this->assertNotNull($notice->fresh()->read_at);
        $this->get('/dashboard')->assertDontSee('Advertência da equipa do AgendaJá');
    }

    public function test_only_admins_can_send_and_owners_only_see_their_own(): void
    {
        $business = Business::factory()->create();
        $other = Business::factory()->create();
        $foreign = $other->notices()->create(['level' => 'info', 'body' => 'Aviso de outro negócio.']);

        $this->actingAs($business->owner);
        Volt::test('admin.notice-business')->call('open', $business->id)->assertForbidden();
        $this->get('/avisos')->assertDontSee('Aviso de outro negócio.');
        Volt::test('notices.index')->call('acknowledge', $foreign->id)->assertNotFound();
        $this->assertNull($foreign->fresh()->read_at);
    }
}
