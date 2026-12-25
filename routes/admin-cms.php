<?php

use App\Http\Controllers\Admin\Cms\DataController;
use App\Http\Controllers\Admin\Cms\HalamanController;
use App\Http\Controllers\Admin\Cms\TindakanController;
use App\Http\Controllers\Admin\Cms\TulisanController;
use Illuminate\Support\Facades\Route;

/*
 * Dashboard dan editor admin yang baru. File ini dimuat dari dalam grup admin|tim_internal di routes/web.php.
 * Data dan tindakan yang khusus admin dijaga lagi di DataController dan TindakanController.
 */
Route::get('/tulis', [HalamanController::class, 'tulis'])->name('cms.tulis');

Route::prefix('cms')->name('cms.')->group(function () {
    Route::get('/data', [DataController::class, 'semua'])->name('data');
    Route::get('/menu/{id}', [DataController::class, 'menu'])->where('id', '[a-z]+')->name('menu');
    Route::get('/isi/{jenis}/{id}', [DataController::class, 'isi'])->whereIn('jenis', ['artikel', 'katalog', 'news'])->whereNumber('id')->name('isi');
    Route::post('/tindakan/{nama}', [TindakanController::class, 'jalankan'])->where('nama', '[a-z.]+')->name('tindakan');

    Route::get('/cari', [TulisanController::class, 'cari'])->name('cari');
    Route::get('/judul', [TulisanController::class, 'judul'])->name('judul');
    Route::get('/emiten', [TulisanController::class, 'emiten'])->name('emiten');
    Route::get('/tulisan/{jenis}/{id}', [TulisanController::class, 'show'])->whereIn('jenis', ['artikel', 'katalog', 'news'])->whereNumber('id')->name('tulisan.show');
    Route::post('/tulisan/{jenis}', [TulisanController::class, 'simpan'])->whereIn('jenis', ['artikel', 'katalog', 'news'])->name('tulisan.simpan');
});
