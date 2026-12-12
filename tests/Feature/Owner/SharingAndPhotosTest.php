<?php

namespace Tests\Feature\Owner;

use App\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SharingAndPhotosTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create(['slug' => 'barbearia-teste', 'name' => 'Barbearia Teste']);
        $this->actingAs($this->business->owner);
    }

    public function test_dashboard_shows_the_link_whatsapp_and_qr(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Partilhe o seu link')
            ->assertSee(url('barbearia-teste'))
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('<svg', false);
    }

    public function test_poster_and_qr_download(): void
    {
        $this->get(route('business.poster'))
            ->assertOk()
            ->assertSee('Barbearia Teste')
            ->assertSee('<svg', false);

        $this->get(route('business.qr'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Disposition', 'attachment; filename="qr-barbearia-teste.svg"');
    }

    public function test_poster_is_only_for_the_owner(): void
    {
        auth()->logout();

        $this->get(route('business.poster'))->assertRedirect('/login');
    }

    public function test_owner_uploads_logo_cover_and_gallery_photos(): void
    {
        Storage::fake('public');

        $page = Volt::test('business.photos')
            ->set('logo', UploadedFile::fake()->image('logo.png', 800, 600))
            ->set('cover', UploadedFile::fake()->image('capa.jpg', 3000, 1000))
            ->set('uploads', [UploadedFile::fake()->image('a.jpg', 2000, 2000), UploadedFile::fake()->image('b.jpg', 900, 1200)])
            ->assertHasNoErrors();

        $business = $this->business->fresh();
        Storage::disk('public')->assertExists($business->logo_path);
        Storage::disk('public')->assertExists($business->cover_path);
        $this->assertCount(2, $business->photos);

        // Reduzidas: logótipo quadrado de 512, capa com 1600 de largura.
        $this->assertSame([512, 512], array_slice(getimagesizefromstring(Storage::disk('public')->get($business->logo_path)), 0, 2));
        $this->assertSame(1600, getimagesizefromstring(Storage::disk('public')->get($business->cover_path))[0]);

        // Aparecem na página pública e no Explorar.
        $this->get(url('barbearia-teste'))
            ->assertSee($business->coverUrl())
            ->assertSee($business->logoUrl())
            ->assertSee($business->photos->first()->smallUrl());

        // Pôr a segunda em primeiro, apagar e trocar o logótipo.
        $second = $business->photos->last();
        $page->call('makeFirst', $second->id);
        $this->assertSame($second->id, $business->photos()->first()->id);

        $page->call('removePhoto', $second->id);
        Storage::disk('public')->assertMissing($second->path);
        $this->assertCount(1, $business->photos()->get());

        $oldLogo = $business->logo_path;
        $page->call('removeLogo');
        Storage::disk('public')->assertMissing($oldLogo);
        $this->assertNull($business->fresh()->logo_path);
    }

    public function test_gallery_is_limited_and_only_images_are_accepted(): void
    {
        Storage::fake('public');

        Volt::test('business.photos')
            ->set('uploads', [UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf')])
            ->assertHasErrors('uploads.0');

        for ($i = 0; $i < Business::MAX_PHOTOS; $i++) {
            $this->business->photos()->create(['path' => "x/{$i}.jpg", 'position' => $i]);
        }

        Volt::test('business.photos')
            ->set('uploads', [UploadedFile::fake()->image('extra.jpg')])
            ->assertHasErrors('uploads');

        $this->assertSame(Business::MAX_PHOTOS, $this->business->photos()->count());
    }

    public function test_other_owners_cannot_remove_my_photos(): void
    {
        $photo = $this->business->photos()->create(['path' => 'x/a.jpg']);
        $other = Business::factory()->create();
        $this->actingAs($other->owner);

        Volt::test('business.photos')->call('removePhoto', $photo->id);

        $this->assertModelExists($photo);
    }
}
