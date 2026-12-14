<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Service;
use App\Models\User;
use App\Support\ErrorAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Pré-visualização dos links, Google, cópias de segurança, alertas de erros e exportação. */
class GrowthBasicsTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->business = Business::factory()->create(['name' => 'Salão Rainha', 'slug' => 'rainha', 'category' => 'salao', 'municipality' => 'Talatona', 'neighborhood' => 'Camama']);
        Service::factory()->for($this->business)->create(['name' => 'Tranças', 'price' => 15000]);
    }

    public function test_business_link_has_whatsapp_preview_and_google_data(): void
    {
        $html = $this->get('/rainha')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="Salão Rainha"', $html);
        $this->assertStringContainsString('og:description" content="Salão de beleza em Camama, Talatona.', $html);
        $this->assertStringContainsString('og:image" content="'.url('/og.png').'"', $html);
        $this->assertStringContainsString('"@type":"LocalBusiness"', $html);
        $this->assertStringNotContainsString('noindex', $html);
    }

    public function test_private_pages_are_not_indexed(): void
    {
        $this->actingAs($this->business->owner)->get('/dashboard')->assertSee('noindex', false);
    }

    public function test_sitemap_and_robots(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('sitemap.xml'))->assertSee('Disallow: /admin');
    }

    public function test_backup_saves_the_database_and_keeps_only_the_last_ones(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('posts/a.jpg', 'foto');
        foreach (range(1, 15) as $i) {
            Storage::disk('local')->put('backups/db-2020-01-'.str_pad($i, 2, '0', STR_PAD_LEFT).'-000000.sql.gz', 'x');
        }

        $this->artisan('backup:run', ['--files' => true])->assertSuccessful();

        $files = collect(Storage::disk('local')->files('backups'));
        $this->assertCount(14, $files->filter(fn ($f) => str_contains($f, 'db-')));
        $this->assertTrue($files->contains(fn ($f) => str_starts_with(basename($f), 'db-'.now()->format('Y-m-d'))));
        $this->assertCount(1, $files->filter(fn ($f) => str_contains($f, 'fotos-')));
        $this->assertNotNull(Cache::get('backup:last'));
    }

    public function test_errors_alert_the_team_once_per_hour_in_production(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->app['env'] = 'production';

        ErrorAlert::notify($e = new RuntimeException('Base de dados em baixo'));
        ErrorAlert::notify($e);

        $this->assertSame(1, $admin->appNotifications()->where('title', 'like', 'Erro no AgendaJá%')->count());
    }

    public function test_owner_exports_customers_and_bookings_for_excel(): void
    {
        $customer = $this->business->customers()->create(['name' => 'Ana Silva', 'phone' => '923000111']);
        $customer2 = $this->business->customers()->create(['name' => '=HYPERLINK("x")', 'phone' => '923000222']);
        $this->business->bookings()->create(['customer_id' => $customer->id, 'code' => 'AJ-1', 'manage_token' => str()->random(48),
            'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour(), 'occupied_until' => now()->subDays(3)->addHour(), 'total_price' => 1000, 'status' => 'completed']);

        $this->actingAs($this->business->owner);

        $csv = $this->get(route('export.customers'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"Ana Silva";923000111', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'Fórmulas não podem correr no Excel.');

        $csv = $this->get(route('export.bookings'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ana Silva', $csv);
        $this->assertStringContainsString('Código;Data;Hora', $csv);
    }

    public function test_clients_cannot_export(): void
    {
        $this->actingAs(User::factory()->create(['account_type' => 'client']))->get(route('export.customers'))->assertRedirect();
    }
}
