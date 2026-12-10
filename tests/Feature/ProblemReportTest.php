<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProblemReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_without_account_can_report(): void
    {
        $this->get('/reportar')->assertOk()->assertSee('Reportar um problema')->assertSee('Burla');

        Volt::test('report.create')
            ->call('choose', 'fraud')
            ->set('body', 'Pediram-me para pagar antes por transferência.')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        $r = ProblemReport::sole();
        $this->assertSame('guest', $r->role);
        $this->assertNull($r->user_id);
        $this->assertSame('new', $r->status);
    }

    public function test_report_comes_with_business_and_booking_code(): void
    {
        $business = Business::factory()->create(['slug' => 'barbearia-x']);
        $client = User::factory()->create(['account_type' => 'client']);
        Storage::fake('local');

        $this->actingAs($client);
        $this->get('/reportar?negocio=barbearia-x&marcacao=aj-123')->assertOk()
            ->assertSee('AJ-123')->assertSee('Sobre')->assertSee($business->name)->assertSee('O que se passou?');

        Volt::test('report.create')
            ->set('businessId', $business->id)->call('choose', 'booking')->set('bookingCode', 'AJ-123')
            ->set('body', 'O negócio estava fechado à hora marcada.')
            ->set('screenshot', UploadedFile::fake()->image('prova.jpg'))
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Os meus reportes')
            ->assertSee('Recebido');

        $r = ProblemReport::sole();
        $this->assertSame($business->id, $r->business_id);
        $this->assertSame('client', $r->role);
        Storage::disk('local')->assertExists($r->screenshot_path);
    }

    public function test_business_only_categories_and_validation(): void
    {
        $client = User::factory()->create(['account_type' => 'client']);
        $this->actingAs($client);

        Volt::test('report.create')->call('choose', 'appeal')->assertSet('category', '')
            ->call('choose', 'bug')->set('body', 'curto')->call('send')->assertHasErrors('body');

        $owner = Business::factory()->create()->owner;
        $this->actingAs($owner);
        Volt::test('report.create')->call('choose', 'appeal')->assertSet('category', 'appeal');
    }

    public function test_admin_sees_and_handles_reports(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $report = ProblemReport::create(['role' => 'guest', 'category' => 'safety', 'body' => 'Fui ameaçado no local.']);

        $this->actingAs(User::factory()->create());
        $this->get('/admin/reportes')->assertNotFound();

        $this->actingAs($admin);
        $this->get('/admin')->assertSee('1 reporte grave');
        $this->get('/admin/reportes')->assertOk()->assertSee('Fui ameaçado no local.');

        Volt::test('admin.reports')->call('setStatus', $report->id, 'resolved');

        $this->assertSame('resolved', $report->fresh()->status);
        $this->assertSame($admin->id, $report->fresh()->handled_by);
        $this->get('/admin/registo')->assertSee('reporte: resolvido');
    }
}
