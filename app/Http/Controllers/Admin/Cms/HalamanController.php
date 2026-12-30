<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\BukaMyAvenir;
use App\Services\Honor\HonorMitra;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Membuka halaman dashboard dan editor admin yang baru. Datanya diambil terpisah lewat DataController dan TulisanController.
 */
class HalamanController extends Controller
{
    public function dashboard(Request $request)
    {
        if (! config('cms.admin_baru')) {
            return app()->call([app(DashboardController::class), 'index']);
        }
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        return response()->view('admin-cms.dashboard', ['cms' => $this->dasar($request) + [
            'hari' => now()->toDateString(),
            'jam' => now()->format('H.i'),
            'rute' => [
                'data' => route('admin.cms.data', [], false),
                'menu' => '/admin/cms/menu',
                'isi' => '/admin/cms/isi',
                'tindakan' => '/admin/cms/tindakan',
                'tulis' => route('admin.cms.tulis', [], false),
                'keluar' => route('logout', [], false),
                'profil' => route('profile.edit', [], false),
            ],
        ]])->header('Cache-Control', 'no-store');
    }

    public function tulis(Request $request)
    {
        if (! config('cms.admin_baru')) {
            return redirect()->route('admin.articles.create');
        }
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        return response()->view('admin-cms.form', ['cms' => $this->dasar($request) + [
            'penulis' => ['@type' => 'Person', 'name' => $request->user()->name],
            'rute' => [
                'tulisan' => '/admin/cms/tulisan',
                'cari' => route('admin.cms.cari', [], false),
                'judul' => route('admin.cms.judul', [], false),
                'emiten' => route('admin.cms.emiten', [], false),
                'gambar' => route('admin.articles.upload-image', [], false),
            ],
        ]])->header('Cache-Control', 'no-store');
    }

    private function dasar(Request $request): array
    {
        $user = $request->user();

        return [
            'csrf' => csrf_token(),
            'pedoman' => HonorMitra::aktif(),
            // Bukan situs asli: konfirmasi kirim email mengingatkan bahwa alamat penerimanya bisa asli
            'demo' => $request->getHost() === 'demo.researchavenir.com' || ! app()->isProduction(),
            'studio' => BukaMyAvenir::terbuka($user),
            'saya' => ['nama' => $user->name, 'email' => $user->email, 'admin' => $user->hasRole('admin')],
        ];
    }
}
