<?php

use App\Http\Controllers\FileRequestController;
use App\Http\Controllers\TransferController;
use App\Support\LocalizedView;
use Illuminate\Support\Facades\Route;

// SPA di upload (Screen 1, 2, 3).
Route::view('/', 'app')->name('home');

// Pagina pubblica del destinatario (Screen 4).
Route::get('/t/{transfer}', [TransferController::class, 'show'])
    ->middleware('throttle:transfer-view')
    ->name('transfers.show');

// Verifica password + redirect al presigned GET. Limite stretto contro il brute force.
Route::post('/t/{transfer}/download', [TransferController::class, 'download'])
    ->middleware('throttle:transfer-download')
    ->name('transfers.download');

// Segnalazione di abuso (pulsante "Segnala" nella pagina di download).
Route::post('/t/{transfer}/report', [TransferController::class, 'report'])
    ->middleware('throttle:abuse-report')
    ->name('transfers.report');

// Ricevuta di download per il mittente (il token è nel #, solo nel suo browser).
Route::get('/ricevuta/{transfer}', [TransferController::class, 'receipt'])
    ->middleware('throttle:transfer-view')
    ->name('transfers.receipt');

// Richieste di file: crea, carica (clienti), casella (richiedente).
Route::get('/richiedi', [FileRequestController::class, 'create'])->name('requests.create');
// Alias inglese (stessa pagina): /richiedi resta valido per i link già condivisi.
Route::get('/request', [FileRequestController::class, 'create'])->name('requests.create.en');
Route::get('/r/{fileRequest}', [FileRequestController::class, 'show'])
    ->middleware('throttle:transfer-view')
    ->name('requests.show');
Route::get('/r/{fileRequest}/casella', [FileRequestController::class, 'inboxPage'])
    ->middleware('throttle:transfer-view')
    ->name('requests.inbox');

// Come verificare la cifratura. Pagine di testo lungo: una vista per lingua (App\Support\LocalizedView).
Route::get('/sicurezza', fn () => view(LocalizedView::name('security')))->name('security');

// Chi c'è dietro il sito e perché ci sono dei limiti.
Route::get('/progetto', fn () => view(LocalizedView::name('project')))->name('project');

// Pagine legali.
Route::get('/termini', fn () => view(LocalizedView::name('legal.terms')))->name('legal.terms');
Route::get('/privacy', fn () => view(LocalizedView::name('legal.privacy')))->name('legal.privacy');
Route::get('/cookie', fn () => view(LocalizedView::name('legal.cookies')))->name('legal.cookies');
Route::get('/segnalazioni', fn () => view(LocalizedView::name('legal.abuse')))->name('legal.abuse');

// Guide SEO in italiano e /sitemap.xml (vedi config/seo.php).
require __DIR__.'/seo.php';
