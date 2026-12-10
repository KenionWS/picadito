<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\SimulatorController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Páginas públicas
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/terminos', [PublicPageController::class, 'terms'])->name('terms');

// Webhook de la WhatsApp Cloud API
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('wa.signature');

// Logo y favicon (archivos de /brand)
Route::get('/brand/{file}', BrandController::class)->where('file', '[a-z\-]+\.svg')->name('brand');

// Panel admin
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [AuthController::class, 'show'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    });

    Route::middleware('auth:admin')->group(function () {
        Route::redirect('/', '/admin/simulador');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/simulador', [SimulatorController::class, 'show'])->name('simulator');
        Route::post('/simulador/mensaje', [SimulatorController::class, 'send'])->name('simulator.send');
        Route::post('/simulador/reiniciar', [SimulatorController::class, 'reset'])->name('simulator.reset');
    });
});
