<?php

use App\Http\Controllers\Mitra\ArticleController;
use App\Http\Controllers\Mitra\TulisController;
use Illuminate\Support\Facades\Route;

/* Editor mitra yang baru. File ini dimuat dari dalam grup auth dan role:mitra di routes/web.php, namanya diawali "mitra." */
Route::get('/tulis', [TulisController::class, 'halaman'])->name('cms.tulis');

Route::prefix('cms')->name('cms.')->group(function () {
    Route::get('/cari', [TulisController::class, 'cari'])->name('cari');
    Route::get('/judul', [TulisController::class, 'judul'])->name('judul');
    Route::get('/emiten', [TulisController::class, 'emiten'])->name('emiten');
    Route::post('/gambar', [ArticleController::class, 'uploadEditorImage'])->name('gambar');
    Route::get('/tulisan/{jenis}/{id}', [TulisController::class, 'show'])->whereIn('jenis', ['artikel', 'katalog'])->whereNumber('id')->name('tulisan.show');
    Route::post('/tulisan/{jenis}', [TulisController::class, 'simpan'])->whereIn('jenis', ['artikel', 'katalog'])->name('tulisan.simpan');
});
