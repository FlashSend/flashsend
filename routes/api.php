<?php

use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FileRequestController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API di upload multipart (prefisso /api, stateless)
|--------------------------------------------------------------------------
|
| Limiti definiti in AppServiceProvider:
|   multipart-init  → creazione transfer (anti spam)
|   multipart       → presign/resume/complete/abort, per IP + transfer (un file da 30 GB
|                     fa ~615 richieste di presign, quindi il limite è generoso)
|
*/

Route::post('/transfers/multipart/init', [TransferController::class, 'init'])
    ->middleware('throttle:multipart-init')
    ->name('api.multipart.init');

Route::middleware('throttle:multipart')->prefix('/transfers/{transfer}/multipart')->group(function () {
    Route::post('/presign-part', [TransferController::class, 'presignPart'])->name('api.multipart.presign-part');
    Route::post('/resume', [TransferController::class, 'resume'])->name('api.multipart.resume');
    Route::post('/complete', [TransferController::class, 'complete'])->name('api.multipart.complete');
    Route::post('/abort', [TransferController::class, 'abort'])->name('api.multipart.abort');
});

// Ripresa di un download interrotto: niente sessione né CSRF, che dopo una lunga pausa sarebbero scaduti.
Route::post('/transfers/{transfer}/download/resume', [TransferController::class, 'resumeDownload'])
    ->middleware('throttle:download-resume')
    ->name('api.transfers.download-resume');

// Ricevuta di download ed eliminazione anticipata (solo con il token di upload del mittente).
Route::middleware('throttle:owner')->prefix('/transfers/{transfer}')->group(function () {
    Route::post('/status', [TransferController::class, 'status'])->name('api.transfers.status');
    Route::post('/delete', [TransferController::class, 'destroy'])->name('api.transfers.delete');
});

// Richieste di file ("chiedimi un file").
Route::post('/requests', [FileRequestController::class, 'store'])
    ->middleware('throttle:request-create')
    ->name('api.requests.store');

Route::middleware('throttle:owner')->prefix('/requests/{fileRequest}')->group(function () {
    Route::post('/inbox', [FileRequestController::class, 'inbox'])->name('api.requests.inbox');
    Route::post('/close', [FileRequestController::class, 'close'])->name('api.requests.close');
});

// Feedback anonimo dopo l'upload.
Route::post('/feedback', [FeedbackController::class, 'store'])
    ->middleware('throttle:feedback')
    ->name('api.feedback');
