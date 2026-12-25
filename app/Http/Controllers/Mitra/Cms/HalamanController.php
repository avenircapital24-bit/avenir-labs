<?php

namespace App\Http\Controllers\Mitra\Cms;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MitraController;
use App\Services\Mitra\Pendapatan;
use App\Services\Mitra\RuangMitra;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/** Workspace mitra yang baru: satu halaman dan datanya. Tampilan lama tetap ada di ?lama=1. */
class HalamanController extends Controller
{
    public function dashboard(Request $request)
    {
        if (! config('cms.mitra_baru') || $request->boolean('lama')) {
            return app(MitraController::class)->dashboard();
        }
        if ($request->header('X-Inertia')) {
            $request->session()->reflash(); // pesan dari editor lama, misalnya "berhasil diajukan", ditampilkan halaman barunya

            return Inertia::location($request->fullUrl());
        }
        $user = $request->user();
        $s = $request->session();

        return response()->view('mitra-cms.dashboard', ['cms' => [
            'csrf' => csrf_token(),
            'saya' => ['nama' => $user->name, 'email' => $user->email, 'foto' => $user->profile_photo_path ? $user->profile_photo_url : null],
            'hari' => now()->toDateString(),
            'jam' => now()->format('H.i'),
            'pesan' => $s->pull('error') ?: $s->pull('success') ?: $s->pull('info'),
            'rute' => [
                'data' => route('mitra.cms.data', [], false),
                'tindakan' => '/mitra/cms/tindakan',
                'editor' => self::editor(),
                'honor' => Pendapatan::halaman(),
                'daftar' => route('mitra.register', [], false),
                'profil' => route('profile.edit', [], false),
                'lama' => route('mitra.dashboard', ['lama' => 1], false),
                'keluar' => route('logout', [], false),
            ],
        ]])->header('Cache-Control', 'no-store');
    }

    public function data(Request $request, RuangMitra $ruang)
    {
        return response()->json($ruang->data($request->user()), 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Alamat menulis baru dan mengubah tulisan, per jenis. :id diganti nomor tulisannya di layar. Editor baru dipakai begitu rutenya ada. */
    private static function editor(): array
    {
        if (Route::has('mitra.cms.tulis')) {
            $u = route('mitra.cms.tulis', [], false);

            return ['a' => ["$u#artikel/baru", "$u#artikel/:id"], 'r' => ["$u#katalog/baru", "$u#katalog/:id"]];
        }

        return [
            'a' => [route('mitra.articles.create', [], false), route('mitra.articles.edit', ':id', false)],
            'r' => [route('mitra.researches.create', [], false), route('mitra.researches.edit', ':id', false)],
        ];
    }
}
