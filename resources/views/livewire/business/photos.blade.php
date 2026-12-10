<?php

use App\Models\Business;
use App\Models\BusinessPhoto;
use App\Support\ImageUpload;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** Logótipo, capa e galeria de fotos do negócio (definições do dono). */
new class extends Component {
    use WithFileUploads;

    public $logo;

    public $cover;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $uploads = [];

    private const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'];

    #[Computed]
    public function business(): Business
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function photos()
    {
        return $this->business->photos()->get();
    }

    public function updatedLogo(): void
    {
        $this->validateOnly('logo', ['logo' => self::IMAGE_RULES], [], ['logo' => 'logótipo']);
        $this->replace('logo_path', ImageUpload::store($this->logo, 'businesses/'.$this->business->id, 512, square: true));
        $this->reset('logo');
    }

    public function updatedCover(): void
    {
        $this->validateOnly('cover', ['cover' => self::IMAGE_RULES], [], ['cover' => 'capa']);
        $this->replace('cover_path', ImageUpload::store($this->cover, 'businesses/'.$this->business->id, 1600));
        $this->reset('cover');
    }

    public function updatedUploads(): void
    {
        $free = Business::MAX_PHOTOS - $this->photos->count();

        $this->validate([
            'uploads' => ['array', 'max:'.max(0, $free)],
            'uploads.*' => self::IMAGE_RULES,
        ], ['uploads.max' => $free > 0 ? "Pode juntar mais {$free} fotos." : 'Já tem o máximo de '.Business::MAX_PHOTOS.' fotos. Apague alguma para juntar outra.'],
            ['uploads.*' => 'foto']);

        $position = (int) $this->photos->max('position');

        foreach ($this->uploads as $file) {
            $this->business->photos()->create([
                'path' => ImageUpload::store($file, 'businesses/'.$this->business->id.'/fotos', 1600),
                'position' => ++$position,
            ]);
        }

        $this->reset('uploads');
        unset($this->photos);
    }

    public function removeLogo(): void
    {
        $this->replace('logo_path', null);
    }

    public function removeCover(): void
    {
        $this->replace('cover_path', null);
    }

    public function removePhoto(int $id): void
    {
        $this->business->photos()->whereKey($id)->first()?->delete();
        unset($this->photos);
    }

    /** Põe a foto em primeiro lugar (é a que aparece primeiro na página). */
    public function makeFirst(int $id): void
    {
        $min = (int) $this->photos->min('position');
        $this->business->photos()->whereKey($id)->update(['position' => $min - 1]);
        unset($this->photos);
    }

    private function replace(string $column, ?string $path): void
    {
        $old = $this->business->{$column};
        $this->business->update([$column => $path]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }
}; ?>

<section id="fotos" class="card scroll-mt-6 space-y-6 p-5 sm:p-6 animate-fade-up [animation-delay:20ms]">
    <div>
        <flux:heading size="lg" class="!font-bold">Fotos</flux:heading>
        <flux:text class="mt-1">Os clientes escolhem pelas fotos. Mostre o espaço e os trabalhos que faz. Negócios com logótipo ou capa aparecem primeiro no Explorar. As fotos são reduzidas para abrirem rápido com dados móveis.</flux:text>
    </div>

    <div class="grid gap-6 sm:grid-cols-[auto_1fr]">
        {{-- Logótipo --}}
        <div>
            <flux:label>Logótipo</flux:label>
            <div class="mt-2 flex items-center gap-3">
                <label class="group relative flex size-20 cursor-pointer items-center justify-center overflow-hidden rounded-2xl bg-brand-600 text-3xl font-extrabold text-white ring-1 ring-zinc-200 dark:ring-zinc-700">
                    @if ($this->business->logoUrl())
                        <img src="{{ $this->business->logoUrl() }}" alt="Logótipo" class="size-full object-cover">
                    @else
                        {{ mb_strtoupper(mb_substr($this->business->name, 0, 1)) }}
                    @endif
                    <span class="absolute inset-0 flex items-center justify-center bg-black/50 opacity-0 transition group-hover:opacity-100"><flux:icon.camera class="size-6" /></span>
                    <span wire:loading.flex wire:target="logo" class="absolute inset-0 items-center justify-center bg-black/60"><flux:icon.loading class="size-6" /></span>
                    <input type="file" wire:model="logo" accept="image/*" class="sr-only">
                </label>
                @if ($this->business->logo_path)
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeLogo" aria-label="Remover logótipo" />
                @endif
            </div>
            <flux:error name="logo" />
        </div>

        {{-- Capa --}}
        <div class="min-w-0">
            <flux:label>Foto de capa</flux:label>
            <label class="group relative mt-2 flex aspect-[3/1] cursor-pointer items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed border-zinc-300 bg-zinc-50 text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50">
                @if ($this->business->coverUrl())
                    <img src="{{ $this->business->coverUrl() }}" alt="Capa" class="absolute inset-0 size-full object-cover">
                    <span class="absolute inset-0 flex items-center justify-center gap-2 bg-black/50 font-semibold text-white opacity-0 transition group-hover:opacity-100"><flux:icon.camera variant="mini" /> Trocar capa</span>
                @else
                    <span class="flex items-center gap-2"><flux:icon.photo variant="mini" /> Escolher foto de capa</span>
                @endif
                <span wire:loading.flex wire:target="cover" class="absolute inset-0 items-center justify-center bg-black/60 text-white"><flux:icon.loading class="size-6" /></span>
                <input type="file" wire:model="cover" accept="image/*" class="sr-only">
            </label>
            @if ($this->business->cover_path)
                <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeCover" class="mt-2">Remover capa</flux:button>
            @endif
            <flux:error name="cover" />
        </div>
    </div>

    {{-- Galeria --}}
    <div>
        <div class="flex items-center justify-between gap-3">
            <flux:label>Galeria <span class="font-normal text-zinc-500">({{ $this->photos->count() }}/{{ Business::MAX_PHOTOS }})</span></flux:label>
        </div>

        <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
            @foreach ($this->photos as $i => $photo)
                <div wire:key="photo-{{ $photo->id }}" class="group relative aspect-square overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                    <img src="{{ $photo->url() }}" alt="Foto {{ $i + 1 }}" class="size-full object-cover" loading="lazy">
                    <div class="absolute inset-x-0 bottom-0 flex justify-end gap-1 bg-gradient-to-t from-black/60 to-transparent p-1.5">
                        @if ($i > 0)
                            <button type="button" wire:click="makeFirst({{ $photo->id }})" class="rounded-lg bg-white/90 p-1 text-zinc-700 hover:bg-white" aria-label="Pôr em primeiro" title="Pôr em primeiro"><flux:icon.arrow-up-left variant="micro" /></button>
                        @endif
                        <button type="button" wire:click="removePhoto({{ $photo->id }})" wire:confirm="Apagar esta foto?" class="rounded-lg bg-white/90 p-1 text-rose-600 hover:bg-white" aria-label="Apagar foto" title="Apagar"><flux:icon.trash variant="micro" /></button>
                    </div>
                </div>
            @endforeach

            @if ($this->photos->count() < Business::MAX_PHOTOS)
                <label class="relative flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-zinc-300 text-center text-xs font-medium text-zinc-500 transition hover:border-brand-400 hover:text-brand-600 dark:border-zinc-700">
                    <flux:icon.plus />
                    Juntar fotos
                    <span wire:loading.flex wire:target="uploads" class="absolute inset-0 items-center justify-center rounded-xl bg-white/80 dark:bg-zinc-900/80"><flux:icon.loading class="size-6" /></span>
                    <input type="file" wire:model="uploads" accept="image/*" multiple class="sr-only">
                </label>
            @endif
        </div>
        <flux:error name="uploads" />
        <flux:error name="uploads.*" />
    </div>
</section>
