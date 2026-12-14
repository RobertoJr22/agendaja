<?php

use App\Actions\PublishPost;
use App\Models\Post;
use App\Rules\CleanContent;
use Illuminate\Validation\Rule;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/** A vitrine do negócio: o dono publica fotos do que faz e vê quantos as guardaram. */
new #[Title('Vitrine')] class extends Component {
    use WithFileUploads;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photos = [];
    public string $caption = '';
    public string $item = '';     // "service:3", "item:5", "type:2"
    public string $staff = '';
    public string $kind = 'work';   // work | notice
    public bool $comments = true;
    public bool $showCounts = true;

    #[Computed]
    public function business()
    {
        return auth()->user()->business;
    }

    #[Computed]
    public function posts()
    {
        return $this->business->posts()->with(['photos', 'service', 'catalogItem', 'unitType', 'staffMember'])->latest()->get();
    }

    /** O que o dono pode ligar à publicação: serviços, pratos/produtos ou tipos de quarto/viatura. */
    #[Computed]
    public function items(): array
    {
        $b = $this->business;

        return match (true) {
            $b->usesStays() => $b->unitTypes()->orderBy('position')->get()->mapWithKeys(fn ($t) => ['type:'.$t->id => $t->name])->all(),
            $b->usesTables() || $b->isContactOnly() => $b->catalogItems()->orderBy('position')->get()->mapWithKeys(fn ($i) => ['item:'.$i->id => $i->name])->all(),
            default => $b->services()->active()->orderBy('name')->get()->mapWithKeys(fn ($s) => ['service:'.$s->id => $s->name])->all(),
        };
    }

    /** A pergunta do «o que é», com as palavras do negócio. */
    #[Computed]
    public function itemLabel(): string
    {
        $b = $this->business;

        return match (true) {
            $b->usesStays() => 'Que '.$b->stayWords()['unit'].' é?',
            $b->usesTables() => 'Que prato ou bebida é?',
            $b->isContactOnly() => 'Que produto é?',
            default => 'Que serviço é?',
        };
    }

    #[Computed]
    public function staffList()
    {
        return $this->business->usesStays() || $this->business->usesTables() || $this->business->isContactOnly()
            ? collect()
            : $this->business->staffMembers()->active()->ordered()->get();
    }

    public function openNew(): void
    {
        $this->reset(['photos', 'caption', 'item', 'staff', 'kind', 'comments', 'showCounts']);
        $this->resetValidation();
        Flux::modal('new-post')->show();
    }

    public function removeUpload(int $index): void
    {
        array_splice($this->photos, $index, 1);
    }

    public function publish(PublishPost $action): void
    {
        $this->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.Post::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'kind' => ['required', Rule::in(array_keys(Post::KINDS))],
            'caption' => [$this->kind === 'notice' ? 'required' : 'nullable', 'string', 'max:200', new CleanContent],
            // Num trabalho, diz-se o que é (assim o botão leva direto a marcar ou a pedir).
            'item' => [Rule::requiredIf($this->kind === 'work' && $this->items !== []), 'nullable', Rule::in(array_keys($this->items))],
        ], [
            'photos.required' => 'Junte pelo menos uma foto.',
            'photos.max' => 'No máximo '.Post::MAX_PHOTOS.' fotos.',
            'caption.required' => 'Escreva o que quer anunciar.',
            'item.required' => 'Escolha o que é, para os clientes poderem '.($this->business->isContactOnly() ? 'pedir' : 'marcar').' direto desta foto.',
        ], ['photos.*' => 'foto', 'caption' => 'legenda']);

        [$kind, $id] = array_pad(explode(':', $this->item), 2, null);

        $action->publish($this->business, $this->photos, $this->caption, [
            'service_id' => $kind === 'service' ? (int) $id : null,
            'catalog_item_id' => $kind === 'item' ? (int) $id : null,
            'unit_type_id' => $kind === 'type' ? (int) $id : null,
            'staff_member_id' => $this->staff !== '' ? (int) $this->staff : null,
        ], $this->kind, $this->comments, $this->showCounts);

        Flux::modal('new-post')->close();
        $this->reset(['photos', 'caption', 'item', 'staff', 'kind', 'comments', 'showCounts']);
        unset($this->posts);
    }

    public function delete(int $id): void
    {
        $this->business->posts()->findOrFail($id)->delete();
        unset($this->posts);
    }
}; ?>

<div class="mx-auto w-full max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-end justify-between gap-4 animate-fade-up">
        <div>
            <flux:heading size="xl" class="!font-extrabold">Vitrine</flux:heading>
            <flux:text class="mt-1 max-w-xl">Publique fotos do que faz (com botão para {{ $this->business->isContactOnly() ? 'pedir' : 'marcar' }}) ou anúncios para informar. Aparecem na «Vitrine» para quem está perto e para quem o segue. Quem publica mais vezes aparece mais.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="openNew">Nova publicação</flux:button>
    </div>

    @if ($this->posts->isEmpty())
        <div class="card flex flex-col items-center px-6 py-14 text-center">
            <div class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 dark:bg-brand-950">
                <flux:icon.photo class="size-7" />
            </div>
            <flux:heading size="lg">Ainda não publicou nenhum trabalho</flux:heading>
            <flux:text class="mt-1 max-w-sm">Um corte bem feito, umas tranças, o prato do dia, um quarto arrumado. Fotos com boa luz chamam mais clientes.</flux:text>
            <flux:button class="mt-5" variant="primary" icon="plus" wire:click="openNew">Publicar o primeiro</flux:button>
        </div>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($this->posts as $post)
                <div wire:key="post-{{ $post->id }}" class="card overflow-hidden">
                    <div class="relative aspect-square bg-zinc-100 dark:bg-zinc-800">
                        @if ($photo = $post->photos->first())
                            <img src="{{ $photo->smallUrl() }}" alt="" loading="lazy" class="size-full object-cover">
                        @endif
                        @if ($post->photos->count() > 1)
                            <span class="absolute right-2 top-2 rounded-full bg-black/60 px-2 py-0.5 text-xs font-semibold text-white">{{ $post->photos->count() }} fotos</span>
                        @endif
                        @if ($post->isNotice())
                            <span class="absolute left-2 top-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">Anúncio</span>
                        @endif
                        @if ($post->hidden_at)
                            <span class="absolute inset-x-2 bottom-2 rounded-lg bg-red-600/90 px-2 py-1 text-center text-xs font-semibold text-white">Escondida: várias denúncias</span>
                        @endif
                    </div>
                    <div class="space-y-1 p-3 text-sm">
                        @if ($post->itemName())
                            <div class="truncate font-semibold">{{ $post->itemName() }}</div>
                        @endif
                        @if ($post->caption)
                            <div class="line-clamp-2 text-zinc-500">{{ $post->caption }}</div>
                        @endif
                        <div class="flex items-center justify-between pt-1 text-xs text-zinc-500">
                            <a href="{{ route('feed', ['trabalho' => $post->id]) }}" class="inline-flex items-center gap-2 hover:text-brand-600" title="Reações · comentários · guardados">
                                <span class="inline-flex items-center gap-0.5"><flux:icon.heart variant="micro" /> {{ $post->reactions_count }}</span>
                                <span class="inline-flex items-center gap-0.5"><flux:icon.chat-bubble-left variant="micro" /> {{ $post->comments_enabled ? $post->comments_count : '—' }}</span>
                                <span class="inline-flex items-center gap-0.5"><flux:icon.bookmark variant="micro" /> {{ $post->saves_count }}</span>
                            </a>
                            <button type="button" wire:click="delete({{ $post->id }})" wire:confirm="Apagar esta publicação?" class="text-red-600 hover:underline">Apagar</button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal name="new-post" class="w-full max-w-lg">
        <form wire:submit="publish" class="space-y-5">
            <flux:heading size="lg">Nova publicação</flux:heading>

            <flux:radio.group wire:model.live="kind" variant="segmented">
                <flux:radio value="work" label="Trabalho" />
                <flux:radio value="notice" label="Anúncio" />
            </flux:radio.group>
            <flux:text class="-mt-3 text-xs">
                {{ $kind === 'notice'
                    ? 'Só para informar (ex.: horário do feriado, novidades). Não tem botão para marcar.'
                    : ($this->business->isContactOnly() ? 'Mostre um produto. Os clientes pedem-no direto pelo WhatsApp.' : 'Mostre o que fez. Os clientes '.($this->business->usesStays() || $this->business->usesTables() ? 'reservam' : 'marcam').' direto desta foto.') }}
            </flux:text>

            <div>
                <flux:label>Fotos (até {{ Post::MAX_PHOTOS }})</flux:label>
                <div class="mt-2 grid grid-cols-5 gap-2">
                    @foreach ($photos as $i => $file)
                        <div wire:key="up-{{ $i }}" class="relative aspect-square overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                            @if (method_exists($file, 'isPreviewable') && $file->isPreviewable())
                                <img src="{{ $file->temporaryUrl() }}" alt="" class="size-full object-cover">
                            @endif
                            <button type="button" wire:click="removeUpload({{ $i }})" aria-label="Tirar foto" class="absolute right-1 top-1 rounded-full bg-black/60 p-0.5 text-white"><flux:icon.x-mark variant="micro" /></button>
                        </div>
                    @endforeach
                    @if (count($photos) < Post::MAX_PHOTOS)
                        <label class="relative flex aspect-square cursor-pointer items-center justify-center rounded-xl border-2 border-dashed border-zinc-300 text-zinc-400 hover:border-brand-400 hover:text-brand-600 dark:border-zinc-700">
                            <flux:icon.plus class="size-6" />
                            <span wire:loading.flex wire:target="photos" class="absolute inset-0 items-center justify-center rounded-xl bg-white/80 dark:bg-zinc-900/80"><flux:icon.loading class="size-5" /></span>
                            <input type="file" wire:model="photos" accept="image/*" multiple class="sr-only">
                        </label>
                    @endif
                </div>
                <flux:error name="photos" />
                <flux:error name="photos.*" />
            </div>

            @if ($kind === 'notice')
                <flux:textarea wire:model="caption" label="O que quer anunciar?" rows="2" maxlength="200" placeholder="Ex.: No dia 25 abrimos das 10:00 às 14:00." />
            @else
                <flux:input wire:model="caption" label="Legenda (opcional)" maxlength="200" placeholder="Ex.: Tranças nagô com pontas encaracoladas" />
            @endif

            @if ($kind === 'work' && $this->items !== [])
                <flux:select wire:model="item" :label="$this->itemLabel" placeholder="Escolha…">
                    @foreach ($this->items as $value => $name)
                        <flux:select.option :value="$value">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($kind === 'work' && $this->staffList->count() > 1)
                <flux:select wire:model="staff" label="Quem fez? (opcional)">
                    <flux:select.option value="">—</flux:select.option>
                    @foreach ($this->staffList as $member)
                        <flux:select.option :value="$member->id">{{ $member->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="space-y-4 rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
                <flux:switch wire:model="comments" label="Permitir comentários" />
                <flux:switch wire:model="showCounts" label="Mostrar o número de reações e comentários" description="Se desligar, só você vê os números." />
                <flux:text class="text-xs">Escolha agora: depois de publicar já não se muda.</flux:text>
            </div>

            <flux:text class="text-xs">Publique só coisas do seu negócio. Conteúdo para adultos e palavrões não são permitidos; publicações com várias denúncias ficam escondidas.</flux:text>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Publicar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
