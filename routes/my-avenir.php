<?php

use App\Http\Controllers\MyAvenir\MyAvenirController;
use App\Http\Middleware\BukaMyAvenir;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/* My Avenir, khusus admin. Tanpa middleware auth, karena tamu harus mendapat 404 dan bukan diarahkan ke halaman masuk. */
Route::middleware(BukaMyAvenir::class)->group(function () {
    Route::get('/my-avenir', [MyAvenirController::class, 'halaman'])->name('my-avenir');

    Route::prefix('/api/my-avenir')->name('my-avenir.')->middleware('throttle:60,1')->group(function () {
        Route::get('/keadaan', [MyAvenirController::class, 'keadaan'])->name('keadaan');
        Route::get('/data/{kode}', [MyAvenirController::class, 'data'])->where('kode', '[A-Za-z]{4}')->name('data');
        Route::get('/flow/{kode}', [MyAvenirController::class, 'flow'])->where('kode', '[A-Za-z]{4}')->name('flow');
        Route::get('/riset/{kode}', [MyAvenirController::class, 'riset'])->where('kode', '[A-Za-z]{4}')->name('riset');
        Route::get('/cari', [MyAvenirController::class, 'cari'])->name('cari');
        Route::get('/makro', [MyAvenirController::class, 'makro'])->name('makro');
        Route::post('/pesan', [MyAvenirController::class, 'pesan'])->name('pesan');
        Route::post('/pesan/alir', [MyAvenirController::class, 'alir'])->name('alir');
        Route::post('/ai', [MyAvenirController::class, 'ai'])->name('ai');
        Route::post('/status', [MyAvenirController::class, 'status'])->name('status');
        Route::post('/misi/{id}', [MyAvenirController::class, 'misi'])->whereUlid('id')->name('misi');
        Route::post('/misi/{id}/periksa', [MyAvenirController::class, 'periksa'])->whereUlid('id')->name('periksa');
        Route::post('/tesis/{id}', [MyAvenirController::class, 'tesis'])->whereUlid('id')->name('tesis');
        Route::post('/kejadian/{id}/tesis', [MyAvenirController::class, 'revisi'])->whereNumber('id')->name('revisi');
        Route::post('/dibaca', [MyAvenirController::class, 'dibaca'])->name('dibaca');
        Route::delete('/', [MyAvenirController::class, 'hapus'])->name('hapus');
    });
});

// Cara akses yang salah juga 404, bukan 405, supaya alamatnya tidak ketahuan ada
Route::any('/my-avenir/{x?}', fn () => abort(404))->where('x', '.*')->withoutMiddleware(PreventRequestForgery::class);
Route::any('/api/my-avenir/{x?}', fn () => abort(404))->where('x', '.*')->withoutMiddleware(PreventRequestForgery::class);
