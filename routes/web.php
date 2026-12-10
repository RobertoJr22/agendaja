<?php

use App\Support\Qr;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

// Termos e privacidade (públicos)
Route::view('termos', 'legal.terms')->name('legal.terms');
Volt::route('explorar', 'explore.index')->name('explore');
Volt::route('trabalhos', 'feed.index')->name('feed');
Route::view('privacidade', 'legal.privacy')->name('legal.privacy');

Route::middleware(['auth'])->group(function () {
    // Configuração inicial (antes de o negócio existir)
    Volt::route('negocio/configurar', 'business.setup')->middleware(['account:business', 'verified'])->name('business.setup');

    // Área do cliente
    Route::middleware('account:client')->group(function () {
        Volt::route('conta', 'client.bookings')->name('client.home');
        Volt::route('conta/favoritos', 'client.favorites')->name('client.favorites');
        Volt::route('conta/perfil', 'client.profile')->name('client.profile');
    });

    // Área do dono (exige negócio criado)
    Route::middleware(['verified', 'business'])->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');
        Volt::route('horarios', 'schedule.index')->name('schedule.index');

        // Só para quem aceita marcações (modelo Serviço).
        Route::middleware('mode:servico')->group(function () {
            Volt::route('marcacoes', 'bookings.index')->name('bookings.index');
            Volt::route('servicos', 'services.index')->name('services.index');
            Volt::route('equipa', 'team.index')->name('team.index');
            Volt::route('reclamacoes', 'complaints.index')->name('complaints.index');
            Volt::route('fila', 'queue.index')->name('queue.index');
        });

        // Menu ou catálogo (modelo Contacto).
        Volt::route('catalogo', 'catalog.index')->middleware('mode:contacto,mesa')->name('catalog.index');
        Volt::route('mesas', 'spots.index')->middleware('mode:mesa')->name('spots.index');
        Volt::route('reservas', 'reservations.index')->middleware('mode:mesa')->name('reservations.index');
        Volt::route('quartos', 'units.index')->middleware('mode:quarto')->name('units.index');
        Volt::route('estadias', 'stays.index')->middleware('mode:quarto')->name('stays.index');
        Volt::route('publicacoes', 'posts.index')->name('posts.index');
        Volt::route('novidades', 'deals.index')->name('deals.index');
        Volt::route('avaliacoes', 'reviews.index')->middleware('mode:servico,mesa,quarto')->name('reviews.index');
        Volt::route('clientes', 'customers.index')->middleware('mode:servico,mesa,quarto')->name('customers.index');
        Volt::route('negocio', 'business.settings')->name('business.settings');
        Route::get('negocio/cartaz', fn () => view('business.poster', ['business' => auth()->user()->business]))->name('business.poster');
        Route::get('negocio/qr.svg', function () {
            $business = auth()->user()->business;

            return response(Qr::svg(url($business->slug), 1024), 200, [
                'Content-Type' => 'image/svg+xml',
                'Content-Disposition' => 'attachment; filename="qr-'.$business->slug.'.svg"',
            ]);
        })->name('business.qr');
    });

    // Definições da conta Empresa (o cliente tem o seu perfil em /conta/perfil)
    Route::middleware('account:business')->group(function () {
        Route::redirect('settings', 'settings/profile');

        Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
        Volt::route('settings/password', 'settings.password')->name('settings.password');
        Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    });
});

require __DIR__.'/auth.php';

// ── Páginas públicas (clientes, sem conta) ─────────────────────────
// Ficam no fim para que as rotas acima tenham prioridade sobre /{negócio}.
Volt::route('marcacao/{token}', 'booking.show')
    ->where('token', '[A-Za-z0-9]{48}')
    ->name('booking.show');

Volt::route('fila/{token}', 'queue.show')
    ->where('token', '[A-Za-z0-9]{32}')
    ->name('queue.show');

Volt::route('{business}', 'booking.create')
    ->where('business', '[a-z0-9][a-z0-9-]*')
    ->name('booking.public');
