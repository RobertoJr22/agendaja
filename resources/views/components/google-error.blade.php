{{-- Alerta do regresso do Google (ex.: o email já é de uma conta de outro tipo). --}}
@if (session('google_error'))
    <flux:callout icon="exclamation-triangle" color="red" {{ $attributes }}>
        <flux:callout.text>{{ session('google_error') }}</flux:callout.text>
    </flux:callout>
@endif
