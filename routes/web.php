<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SitemapController;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingMessage;
use App\Models\ProblemReport;
use App\Support\CalendarEvent;
use App\Support\PersonalData;
use App\Support\Qr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

// A página de apresentação é só para quem não entrou; com sessão, o início é a «Vitrine».
Route::get('/', function () {
    return auth()->check() ? redirect()->route('feed') : view('welcome');
})->middleware('offline')->name('home');

// Página «Sem internet» (o telemóvel guarda-a para mostrar quando não há rede; public/sw.js).
Route::view('offline', 'offline')->name('offline');
Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots']);

// Termos e privacidade (públicos)
Route::view('termos', 'legal.terms')->middleware('offline')->name('legal.terms');
Volt::route('explorar', 'explore.index')->middleware('offline')->name('explore');
Volt::route('vitrine', 'feed.index')->middleware('offline')->name('feed');
// Nome antigo: os links partilhados continuam a funcionar.
Route::get('trabalhos', fn () => redirect()->to('/vitrine'.(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301));
Volt::route('reportar', 'report.create')->name('report');
Route::view('privacidade', 'legal.privacy')->middleware('offline')->name('legal.privacy');

Route::middleware(['auth'])->group(function () {
    // Configuração inicial (antes de o negócio existir)
    Volt::route('negocio/configurar', 'business.setup')->middleware(['account:business', 'verified'])->name('business.setup');

    // Área do cliente
    Route::middleware('account:client')->group(function () {
        Volt::route('conta', 'client.bookings')->middleware('offline')->name('client.home');
        Volt::route('conta/favoritos', 'client.favorites')->name('client.favorites');
        Volt::route('conta/ofertas', 'client.offers')->name('client.offers');
        Route::redirect('conta/perfil', '/definicoes/perfil');
    });

    // Área do dono (exige negócio criado)
    Route::middleware(['verified', 'business'])->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');
        Volt::route('horarios', 'schedule.index')->name('schedule.index');
        Volt::route('avisos', 'notices.index')->name('notices.index');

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
        Volt::route('promocoes', 'promotions.index')->middleware('mode:servico,mesa,quarto')->name('promotions.index');
        Volt::route('avaliacoes', 'reviews.index')->middleware('mode:servico,mesa,quarto')->name('reviews.index');
        Volt::route('clientes', 'customers.index')->middleware('mode:servico,mesa,quarto')->name('customers.index');
        Volt::route('negocio', 'business.settings')->name('business.settings');
        Route::get('exportar/clientes.csv', [ExportController::class, 'customers'])->middleware('throttle:10,1')->name('export.customers');
        Route::get('exportar/marcacoes.csv', [ExportController::class, 'bookings'])->middleware('throttle:10,1')->name('export.bookings');
        // «Primeiros passos» no Painel: esconder ou voltar a mostrar.
        Route::post('painel/primeiros-passos', function () {
            $business = auth()->user()->business;
            $business->forceFill(['checklist_hidden_at' => $business->checklist_hidden_at ? null : now()])->save();

            return redirect()->route('dashboard');
        })->name('checklist.toggle');
        Route::get('negocio/cartaz', fn () => view('business.poster', ['business' => auth()->user()->business]))->name('business.poster');
        Route::get('negocio/qr.svg', function () {
            $business = auth()->user()->business;

            return response(Qr::svg(url($business->slug), 1024), 200, [
                'Content-Type' => 'image/svg+xml',
                'Content-Disposition' => 'attachment; filename="qr-'.$business->slug.'.svg"',
            ]);
        })->name('business.qr');
    });

    // Administração da plataforma (users.is_admin; dado por `php artisan app:admin email`)
    // Notificações (sininho, push no telemóvel e preferências) — para todos com conta.
    Volt::route('notificacoes', 'notifications.index')->name('notifications.index');
    Route::get('notificacoes/{item}/abrir', function (AppNotification $item) {
        abort_unless($item->user_id === auth()->id(), 404);
        $item->read_at ??= now();
        $item->save();

        return redirect($item->url ?: route('notifications.index'));
    })->name('notifications.open');
    Route::post('push/subscribe', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::post('push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
        Volt::route('/', 'admin.index')->name('index');
        Volt::route('negocios', 'admin.businesses')->name('businesses');
        Volt::route('utilizadores', 'admin.users')->name('users');
        Volt::route('moderacao', 'admin.moderation')->name('moderation');
        Volt::route('marcacoes', 'admin.bookings')->name('bookings');
        Volt::route('registo', 'admin.log')->name('log');
        Volt::route('reportes', 'admin.reports')->name('reports');
        Volt::route('funil', 'admin.funnel')->name('funnel');
        Volt::route('promocoes', 'admin.promotions')->name('promotions');
        Route::get('reportes/{report}/imagem', function (ProblemReport $report) {
            abort_unless($report->screenshot_path && Storage::disk('local')->exists($report->screenshot_path), 404);

            return Storage::disk('local')->response($report->screenshot_path);
        })->name('reports.image');
    });

    // Definições (clientes e donos): conta, segurança, notificações, aparência, privacidade.
    Route::prefix('definicoes')->name('settings.')->group(function () {
        Route::redirect('/', '/definicoes/perfil')->name('index');
        Volt::route('perfil', 'settings.profile')->name('profile');
        Volt::route('seguranca', 'settings.security')->name('security');
        Volt::route('notificacoes', 'settings.notifications')->name('notifications');
        Volt::route('aparencia', 'settings.appearance')->name('appearance');
        Volt::route('privacidade', 'settings.privacy')->name('privacy');
        Route::get('meus-dados', function () {
            return response()->streamDownload(
                fn () => print (json_encode(PersonalData::for(auth()->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                'agendaja-os-meus-dados-'.now()->format('Y-m-d').'.json',
                ['Content-Type' => 'application/json'],
            );
        })->middleware('throttle:5,1')->name('export');
    });

    // Endereços antigos
    Route::redirect('settings', '/definicoes/perfil');
    Route::redirect('settings/profile', '/definicoes/perfil');
    Route::redirect('settings/password', '/definicoes/seguranca');
    Route::redirect('settings/appearance', '/definicoes/aparencia');
    Route::redirect('notificacoes/definicoes', '/definicoes/notificacoes');
});

require __DIR__.'/auth.php';

// ── Páginas públicas (clientes, sem conta) ─────────────────────────
// Ficam no fim para que as rotas acima tenham prioridade sobre /{negócio}.
Volt::route('marcacao/{token}', 'booking.show')
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('offline')
    ->name('booking.show');

// «Adicionar ao calendário»: o ficheiro .ics da marcação (iPhone, Outlook e outros).
Route::get('marcacao/{token}/calendario.ics', function (string $token) {
    $booking = Booking::where('manage_token', $token)->with('business')->firstOrFail();

    return response(CalendarEvent::ics($booking), 200, [
        'Content-Type' => 'text/calendar; charset=utf-8',
        'Content-Disposition' => 'inline; filename="'.CalendarEvent::filename($booking).'"',
    ]);
})->where('token', '[A-Za-z0-9]{48}')->name('booking.calendar');

// Notas de voz das mensagens: só com o link assinado que a página da marcação mostra.
Route::get('voz/{message}', function (BookingMessage $message) {
    abort_unless($message->audio_path && Storage::disk('local')->exists($message->audio_path), 404);

    return Storage::disk('local')->response($message->audio_path, null, ['Cache-Control' => 'private, max-age=86400']);
})->middleware('signed')->name('voice.play');

// Comprovativo do sinal: só com o link assinado que o dono (ou o cliente) vê na marcação.
Route::get('sinal/{booking}', function (Booking $booking) {
    abort_unless($booking->deposit_proof_path && Storage::disk('local')->exists($booking->deposit_proof_path), 404);

    return Storage::disk('local')->response($booking->deposit_proof_path, null, ['Cache-Control' => 'private, max-age=600']);
})->middleware('signed')->name('deposit.proof');

Volt::route('fila/{token}', 'queue.show')
    ->where('token', '[A-Za-z0-9]{32}')
    ->name('queue.show');

Volt::route('{business}', 'booking.create')
    ->where('business', '[a-z0-9][a-z0-9-]*')
    ->middleware('offline')
    ->name('booking.public');
