<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\DasborData;
use App\Services\Cms\MenuData;
use App\Services\Cms\Modul;
use App\Services\Cms\Tulisan;
use Illuminate\Http\Request;

/**
 * Data untuk dashboard admin. Semua jawabannya khusus akun yang meminta, jadi tidak boleh disimpan browser atau proxy.
 */
class DataController extends Controller
{
    public function semua(Request $request, DasborData $data)
    {
        return $this->json($data->semua($request->user()->hasRole('admin')));
    }

    public function menu(Request $request, MenuData $menu, string $id)
    {
        if ($modul = Modul::untukMenu($id)) {
            abort_unless($modul::TIM || $request->user()->hasRole('admin'), 403);

            return $this->json(app($modul)->data($request));
        }
        $boleh = in_array($id, MenuData::TIM) || (in_array($id, MenuData::ADMIN) && $request->user()->hasRole('admin'));
        abort_unless($boleh, in_array($id, MenuData::ADMIN) ? 403 : 404);

        return $this->json($menu->ambil($id, $request));
    }

    /** Naskah lengkap satu tulisan untuk panel review. Tampilannya di bingkai tertutup, jadi skrip di dalam naskah tidak pernah jalan. */
    public function isi(Request $request, string $jenis, int $id)
    {
        $row = Tulisan::cari($jenis, $id);
        abort_unless(Tulisan::boleh($row, $request->user()), 403);
        $cover = (string) $row->{Tulisan::JENIS[$jenis]['cover']};

        return $this->json([
            'html' => (string) $row->content, 'cover' => $cover !== '' ? (preg_match('~^(https?://|/)~i', $cover) ? $cover : '/storage/'.$cover) : null,
            'pdf' => Tulisan::tautanPdf($row),
        ] + DasborData::ukur((string) $row->content));
    }

    private function json(array $data)
    {
        return response()->json($data, 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
