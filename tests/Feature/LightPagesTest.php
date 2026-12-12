<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Support\ImageUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Páginas leves para rede fraca: fotos pequenas, cópias guardadas no telemóvel e página «Sem internet». */
class LightPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_photos_are_saved_as_webp_with_a_small_copy(): void
    {
        $path = ImageUpload::store(UploadedFile::fake()->image('foto.jpg', 2400, 1600), 'posts/1');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists([$path, ImageUpload::smallPath($path)]);

        [$w] = getimagesizefromstring(Storage::disk('public')->get($path));
        [$sw] = getimagesizefromstring(Storage::disk('public')->get(ImageUpload::smallPath($path)));
        $this->assertSame(1600, $w);
        $this->assertSame(800, $sw);
        $this->assertStringEndsWith('-sm.webp', ImageUpload::smallUrl($path));

        ImageUpload::delete($path);
        Storage::disk('public')->assertMissing([$path, ImageUpload::smallPath($path)]);
    }

    public function test_small_photos_and_old_photos_fall_back_to_the_original(): void
    {
        $tiny = ImageUpload::store(UploadedFile::fake()->image('logo.png', 120, 120), 'b/1', 512, square: true);
        Storage::disk('public')->assertMissing(ImageUpload::smallPath($tiny));
        $this->assertSame(Storage::disk('public')->url($tiny), ImageUpload::smallUrl($tiny));

        // Foto antiga (JPEG, sem cópia pequena): o comando cria-a.
        $img = imagecreatetruecolor(1600, 900);
        ob_start();
        imagejpeg($img);
        Storage::disk('public')->put('businesses/1/fotos/antiga.jpg', ob_get_clean());

        $this->artisan('images:small')->assertSuccessful();
        Storage::disk('public')->assertExists('businesses/1/fotos/antiga-sm.webp');
        $this->artisan('images:small')->expectsOutputToContain('Cópias pequenas criadas: 0')->assertSuccessful();
    }

    public function test_public_pages_can_be_kept_for_offline_and_private_ones_cannot(): void
    {
        $business = Business::factory()->create(['slug' => 'barbearia-kilamba']);

        $this->get('/')->assertOk()->assertHeader('X-Offline', '1');
        $this->get('/explorar')->assertHeader('X-Offline', '1');
        $this->get('/barbearia-kilamba')->assertHeader('X-Offline', '1');
        $this->get('/offline')->assertOk()->assertSee('Sem internet')->assertHeaderMissing('X-Offline');

        $this->actingAs($business->owner)->get('/dashboard')->assertOk()->assertHeaderMissing('X-Offline');
        $this->actingAs(User::factory()->client()->create())->get('/conta')->assertOk()->assertHeader('X-Offline', '1');
    }

    public function test_offline_and_sw_are_reserved_names(): void
    {
        $this->assertContains('offline', Business::RESERVED_SLUGS);
        $this->assertContains('sw', Business::RESERVED_SLUGS);
    }
}
