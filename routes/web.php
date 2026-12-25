<?php

use App\Duels\Duels;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BotTextController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\ChallengeController;
use App\Http\Controllers\Admin\ComebackController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\DuelController as AdminDuelController;
use App\Http\Controllers\Admin\ExtraCalendarController;
use App\Http\Controllers\Admin\LeagueController;
use App\Http\Controllers\Admin\PhotoGameController;
use App\Http\Controllers\Admin\PuzzleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SimulatorController;
use App\Http\Controllers\Admin\SourceController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\TodayController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\DuelController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\TelegramJoinController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\TrackSource;
use Illuminate\Support\Facades\Route;

// Páginas públicas
// Con ?de=<código> se anota de dónde viene la visita (Difusión, en el admin).
Route::get('/', [PublicPageController::class, 'home'])->middleware(TrackSource::class)->name('home');
Route::get('/terminos', [PublicPageController::class, 'terms'])->name('terms');
Route::get('/privacidad', [PublicPageController::class, 'privacy'])->name('privacy');

// Lo que abre quien recibe una invitación por WhatsApp
Route::get('/d/{code}/{number?}', [InvitationController::class, 'challenge'])->middleware('throttle:60,1')
    ->where(['code' => '[A-Za-z0-9]{4,12}', 'number' => '[0-9]{1,6}'])->name('invitation.challenge');
Route::get('/liga/{code}', [InvitationController::class, 'league'])->middleware('throttle:60,1')
    ->where('code', '[A-Za-z0-9]{6}')->name('invitation.league');
Route::post('/invitacion/{kind}/jugar', [InvitationController::class, 'clicked'])->middleware('throttle:60,1')
    ->whereIn('kind', ['challenge', 'league'])->name('invitation.clicked');

// Duelos 1 vs 1 en la web: /duelos para elegir, y /tateti, /buscaminas...
Route::get('/duelos', [DuelController::class, 'index'])->middleware(TrackSource::class)->name('duels.index');
Route::prefix('/{game}')->whereIn('game', array_keys(Duels::GAMES))->name('duels.')->group(function () {
    Route::get('/', [DuelController::class, 'create'])->middleware(TrackSource::class)->name('create');
    Route::post('/', [DuelController::class, 'store'])->middleware('throttle:20,1')->name('store');
});
// Las dos condiciones van juntas: un where() después de whereIn() lo pisa, y esto atraparía /webhook/whatsapp.
Route::prefix('/{game}/{code}')->where(['game' => implode('|', array_keys(Duels::GAMES)), 'code' => '[A-Za-z0-9]{8}'])->name('duels.')->group(function () {
    Route::get('/', [DuelController::class, 'show'])->middleware('throttle:60,1')->name('show');
    Route::post('/aceptar', [DuelController::class, 'join'])->middleware('throttle:20,1')->name('join');
    Route::middleware('throttle:duels')->group(function () {
        Route::get('/estado', [DuelController::class, 'poll'])->name('poll');
        Route::post('/jugar', [DuelController::class, 'play'])->name('play');
        Route::post('/revancha', [DuelController::class, 'rematch'])->name('rematch');
        Route::post('/zumbido', [DuelController::class, 'buzz'])->name('buzz');
    });
});

// Webhook de la WhatsApp Cloud API
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('wa.signature');

// Webhook del bot de Telegram (lo registra php artisan telegram:setup)
Route::post('/webhook/telegram', [TelegramWebhookController::class, 'receive'])->middleware('telegram.secret');

// Botón "Jugar en Telegram" de la plantilla para invitar a volver
Route::get('/t/{token}', TelegramJoinController::class)->middleware('throttle:60,1')->name('telegram.join');

// Fotos de Foto flash, para que Telegram las baje
Route::get('/foto/{file}', PhotoController::class)->where('file', '[A-Za-z0-9]{40}\.jpg')->name('photo');

// Logo, favicon e imágenes para redes (archivos de /brand)
Route::get('/brand/{file}', BrandController::class)->where('file', '[a-z\-]+\.(svg|png)')->name('brand');

// Panel admin
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [AuthController::class, 'show'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    });

    Route::middleware('auth:admin')->group(function () {
        Route::redirect('/', '/admin/hoy');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        // Lectura: todos los roles. Cambios: owner y editor (admin.role:edit).
        Route::get('/hoy', TodayController::class)->name('today');
        Route::get('/desafio', [ChallengeController::class, 'show'])->name('challenge');
        Route::get('/desafio/{challenge}/envios', [ChallengeController::class, 'broadcasts'])->name('challenge.broadcasts');

        Route::get('/estadisticas', [StatisticsController::class, 'show'])->name('statistics');
        Route::get('/estadisticas/evolucion', [StatisticsController::class, 'evolution'])->name('statistics.evolution');
        Route::get('/estadisticas/juegos', [StatisticsController::class, 'games'])->name('statistics.games');
        Route::get('/difusion', [SourceController::class, 'index'])->name('sources');
        Route::get('/duelos', [AdminDuelController::class, 'index'])->name('duels');

        Route::get('/conversaciones', [ConversationController::class, 'index'])->name('conversations');
        Route::get('/conversaciones/{user}', [ConversationController::class, 'show'])->name('conversations.show');
        Route::get('/conversaciones/{user}/mensajes', [ConversationController::class, 'poll'])->name('conversations.poll');

        Route::get('/ligas', [LeagueController::class, 'index'])->name('leagues');

        Route::get('/calendario', [CalendarController::class, 'index'])->name('calendar');
        Route::get('/calendario/contenido/{item}', [CalendarController::class, 'preview'])->name('calendar.content');
        Route::redirect('/calendario/telegram', '/admin/calendario'); // era un calendario aparte

        Route::get('/configuracion', [SettingsController::class, 'show'])->name('settings');
        Route::get('/textos', [BotTextController::class, 'index'])->name('texts');

        Route::get('/contenido', [ContentController::class, 'index'])->name('content');
        Route::get('/contenido/nuevo', [ContentController::class, 'create'])->name('content.create');
        Route::get('/contenido/importar', [ContentController::class, 'importForm'])->name('content.import');
        Route::get('/contenido/plantilla/{game:code}', [ContentController::class, 'template'])->name('content.template');
        Route::get('/contenido/{item}', [ContentController::class, 'edit'])->name('content.edit');
        Route::post('/contenido/vista-previa', [ContentController::class, 'preview'])->name('content.preview');

        Route::middleware('admin.role:edit')->group(function () {
            Route::post('/desafio/{challenge}/aceptar', [ChallengeController::class, 'accept'])->name('challenge.accept');
            Route::post('/desafio/{challenge}/anular', [ChallengeController::class, 'void'])->name('challenge.void');
            Route::post('/desafio/{challenge}/reemplazar', [ChallengeController::class, 'replace'])->name('challenge.replace');
            Route::post('/desafio/{challenge}/aviso', [ChallengeController::class, 'sendNotice'])->name('challenge.notice');
            Route::post('/desafio/{challenge}/resultados', [ChallengeController::class, 'sendResults'])->name('challenge.results');

            Route::post('/conversaciones/{user}/responder', [ConversationController::class, 'reply'])->name('conversations.reply');
            Route::post('/conversaciones/{user}/desmarcar', [ConversationController::class, 'unmark'])->name('conversations.unmark');
            Route::post('/conversaciones/{user}/pausa', [ConversationController::class, 'togglePause'])->name('conversations.pause');
            Route::post('/conversaciones/{user}/estadisticas', [ConversationController::class, 'toggleStats'])->name('conversations.stats');
            Route::post('/conversaciones/{user}/bloqueo', [ConversationController::class, 'toggleBlock'])->name('conversations.block');
            Route::post('/conversaciones/{user}/partidas/{play}/resetear', [ConversationController::class, 'resetPlay'])->name('conversations.reset_play');

            Route::post('/estadisticas/empezar', [StatisticsController::class, 'restart'])->name('statistics.restart');
            Route::delete('/estadisticas/empezar', [StatisticsController::class, 'undoRestart'])->name('statistics.restart.undo');

            Route::post('/difusion', [SourceController::class, 'store'])->name('sources.store');
            Route::delete('/difusion/{source}', [SourceController::class, 'destroy'])->name('sources.destroy');

            Route::post('/ligas/{league}/visible', [LeagueController::class, 'toggle'])->name('leagues.toggle');

            Route::post('/calendario/telegram/dia', [ExtraCalendarController::class, 'store'])->name('extras.store');
            Route::delete('/calendario/telegram/dia/{day}', [ExtraCalendarController::class, 'destroy'])->name('extras.destroy')->where('day', '\d{4}-\d{2}-\d{2}');
            Route::post('/calendario/semana', [CalendarController::class, 'updateWeekly'])->name('calendar.weekly');
            Route::post('/calendario/dia', [CalendarController::class, 'storeOverride'])->name('calendar.override');
            Route::delete('/calendario/dia/{day}', [CalendarController::class, 'destroyOverride'])->name('calendar.override.destroy')
                ->where('day', '\d{4}-\d{2}-\d{2}');

            Route::post('/contenido', [ContentController::class, 'store'])->name('content.store');
            Route::post('/contenido/importar', [ContentController::class, 'import'])->name('content.import.store');
            Route::put('/contenido/{item}', [ContentController::class, 'update'])->name('content.update');
            Route::post('/contenido/{item}/estado', [ContentController::class, 'setStatus'])->name('content.status');

            Route::post('/configuracion', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('/configuracion/salida', [SettingsController::class, 'updateRelease'])->name('settings.release');
            Route::post('/configuracion/envios', [SettingsController::class, 'updateSends'])->name('settings.sends');
            Route::post('/configuracion/telegram', [SettingsController::class, 'updateTelegram'])->name('settings.telegram');
            Route::post('/configuracion/dificultad', [SettingsController::class, 'updateDifficulty'])->name('settings.difficulty');
            Route::post('/configuracion/despues-de-jugar', [SettingsController::class, 'updateAfterGame'])->name('settings.after_game');

            Route::post('/textos', [BotTextController::class, 'update'])->name('texts.update');
            Route::post('/textos/{key}/restablecer', [BotTextController::class, 'reset'])->name('texts.reset')->where('key', '[a-z_.]+');
        });

        Route::get('/reactivar', [ComebackController::class, 'index'])->name('comeback');
        Route::middleware('admin.role:edit')->group(function () {
            Route::post('/reactivar', [ComebackController::class, 'send'])->name('comeback.send');
            Route::post('/reactivar/plantilla', [ComebackController::class, 'update'])->name('comeback.update');
        });

        Route::get('/fotos', [PhotoGameController::class, 'index'])->name('photos');
        Route::middleware('admin.role:edit')->group(function () {
            Route::post('/fotos/aviso', [PhotoGameController::class, 'notify'])->name('photos.notify');
            Route::get('/fotos/nueva', [PhotoGameController::class, 'create'])->name('photos.create');
            Route::post('/fotos', [PhotoGameController::class, 'store'])->name('photos.store');
            Route::get('/acertijos/nuevo/{kind}', [PuzzleController::class, 'create'])->name('puzzles.create')->whereIn('kind', ['common', 'zoom']);
            Route::post('/acertijos/nuevo/{kind}', [PuzzleController::class, 'store'])->name('puzzles.store')->whereIn('kind', ['common', 'zoom']);
            Route::get('/acertijos/{puzzle}', [PuzzleController::class, 'edit'])->name('puzzles.edit');
            Route::put('/acertijos/{puzzle}', [PuzzleController::class, 'update'])->name('puzzles.update');
            Route::delete('/acertijos/{puzzle}', [PuzzleController::class, 'destroy'])->name('puzzles.destroy');
            Route::post('/fotos/{photo}/hoy', [PhotoGameController::class, 'useToday'])->name('photos.today');
            Route::post('/fotos/{photo}/fila', [PhotoGameController::class, 'requeue'])->name('photos.requeue');
            Route::get('/fotos/{photo}', [PhotoGameController::class, 'edit'])->name('photos.edit');
            Route::put('/fotos/{photo}', [PhotoGameController::class, 'update'])->name('photos.update');
            Route::delete('/fotos/{photo}', [PhotoGameController::class, 'destroy'])->name('photos.destroy');
        });

        Route::get('/simulador', [SimulatorController::class, 'show'])->name('simulator');
        Route::post('/simulador/mensaje', [SimulatorController::class, 'send'])->name('simulator.send');
        Route::post('/simulador/probar', [SimulatorController::class, 'preview'])->name('simulator.preview');
        Route::post('/simulador/salir', [SimulatorController::class, 'stopPreview'])->name('simulator.preview.stop');
        Route::post('/simulador/reiniciar', [SimulatorController::class, 'reset'])->name('simulator.reset');
    });
});
