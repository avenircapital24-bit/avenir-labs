<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\KunciApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Web Settings, bagian Kunci API. Khusus admin. Kunci cuma ditulis: tidak pernah ada di jawaban, log, atau catatan pembatalan.
 * Yang dicatat di log cuma siapa, kapan, dan layanan yang mana.
 */
class KunciLayanan extends Modul
{
    public const MENU = 'kunciapi';

    public const TIM = false;

    public const AKSI = [
        'kunciapi.simpan' => ['simpan', false, false],
        'kunciapi.hapus' => ['hapus', false, false],
    ];

    /** Jeda antar tes satu layanan, supaya jatah panggilannya nggak habis karena tombol ditekan berulang */
    private const JEDA_TES = 10;

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->has('tes')) {
            $id = (string) $request->query('tes');
            abort_unless(isset(KunciApi::LAYANAN[$id]), 404);

            return ['tes' => Cache::add('kunciapi:tes:'.$id, 1, self::JEDA_TES) ? KunciApi::tes($id) : ['ok' => false, 'pesan' => 'Baru saja dites. Tunggu sepuluh detik, lalu coba lagi.']];
        }

        return ['rows' => array_map($this->baris(...), array_keys(KunciApi::LAYANAN))];
    }

    private function baris(string $id): array
    {
        $x = KunciApi::status($id);

        return ['ubah' => $x['ubah'] ? $this->data->hari($x['ubah']) : null] + $x;
    }

    private function layanan(Request $r): string
    {
        $id = $r->input('id');

        return is_string($id) && isset(KunciApi::LAYANAN[$id]) ? $id : throw new Tolak('Layanannya nggak dikenal. Muat ulang halaman dulu.');
    }

    public function simpan(Request $r): void
    {
        $id = $this->layanan($r);
        $x = KunciApi::bersihkan(is_string($r->input('isi')) ? $r->input('isi') : '');
        if (! KunciApi::bentukBenar($x)) {
            throw new Tolak($x === '' ? 'Kuncinya belum diisi.' : 'Bentuk kuncinya belum benar. Salin utuh dari akun layanannya.');
        }
        if (! KunciApi::simpan($id, $x)) {
            throw new Tolak('Kuncinya belum tersimpan, database-nya sedang sibuk. Coba lagi.');
        }
        Cache::forget('kunciapi:tes:'.$id);
        $this->sasaran[] = $id;
        $this->balasan['baris'] = $this->baris($id);
    }

    public function hapus(Request $r): void
    {
        $id = $this->layanan($r);
        if (! KunciApi::hapus($id)) {
            throw new Tolak('Kunci di CMS memang belum diisi.');
        }
        $this->sasaran[] = $id;
        $this->balasan['baris'] = $this->baris($id);
    }
}
