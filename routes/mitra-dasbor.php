<?php

use App\Http\Controllers\Mitra\Cms\HalamanController;
use App\Http\Controllers\Mitra\Cms\TindakanController;
use Illuminate\Support\Facades\Route;

/* Workspace mitra yang baru. File ini dimuat dari dalam grup auth + role:mitra di routes/web.php. */
Route::get('/dashboard', [HalamanController::class, 'dashboard'])->name('dashboard');
Route::prefix('cms')->name('cms.')->group(function () {
    Route::get('/data', [HalamanController::class, 'data'])->name('data');
    Route::post('/tindakan/{nama}', [TindakanController::class, 'jalankan'])->where('nama', '[a-z.]+')->name('tindakan');
});
