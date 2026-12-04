@props(['saved' => false, 'label' => 'Guardar'])

<div class="flex items-center justify-end gap-3 border-t border-zinc-100 pt-5 dark:border-zinc-800">
    @if ($saved)
        <span class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 dark:text-brand-300 animate-fade-in">
            <flux:icon.check-circle variant="mini" class="animate-pop" /> Guardado
        </span>
    @endif
    <flux:button type="submit" variant="primary">{{ $label }}</flux:button>
</div>
