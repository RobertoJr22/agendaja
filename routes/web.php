<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    // Configuração inicial (antes de o negócio existir)
    Volt::route('negocio/configurar', 'business.setup')->name('business.setup');

    // Área do dono (exige negócio criado)
    Route::middleware(['verified', 'business'])->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');
        Volt::route('servicos', 'services.index')->name('services.index');
        Volt::route('horarios', 'schedule.index')->name('schedule.index');
        Volt::route('negocio', 'business.settings')->name('business.settings');
    });

    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
