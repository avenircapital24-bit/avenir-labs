<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Proyeksi\AksiKorporasi;
use App\Services\Proyeksi\AturanBursa;
use App\Services\Proyeksi\RekamJejak;
use App\Services\Proyeksi\Sesi;
use App\Services\Proyeksi\Setelan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Proyeksi harga AI satu emiten. Cuma membaca, tidak pernah memanggil AI. */
class ProyeksiHargaController extends Controller
{
    public function show(Request $request, string $symbol, RekamJejak $rekam): JsonResponse
    {
        $kode = preg_replace('/\.JK$/', '', strtoupper(trim($symbol)));
        abort_unless(preg_match('/^[A-Z0-9-]{2,20}$/', $kode) === 1, 422, 'Kode saham tidak valid.');
        // Selama mati, member tidak melihat apa pun. Tim melihat contoh tampilannya.
        if (! Setelan::ambil()['aktif']) {
            return response()->json(['aktif' => false, 'tim' => $request->user()->hasAnyRole(['admin', 'tim_internal'])]);
        }
        $p = DB::table('proyeksi_harga')->where('kode', $kode)->where('status', 'selesai')->orderByDesc('tanggal')->first();

        return response()->json(['aktif' => true, 'kode' => $kode, 'proyeksi' => $p ? $this->proyeksi($p) : null, 'rekam' => ['emiten' => $rekam->ringkas($kode), 'semua' => $rekam->ringkas()], 'cukup' => config('proyeksi.min_dinilai')]);
    }

    /** Isi proyeksi yang tersimpan tidak berubah. Kalau sesudahnya ada split, yang ditampilkan disetarakan dengan harga sekarang. */
    private function proyeksi(object $p): array
    {
        $h = json_decode($p->hasil, true);
        $tanggal = substr((string) $p->tanggal, 0, 10);
        $rows = DB::table('stock_prices')->where('kode', $p->kode)->where('date', '>=', date('Y-m-d', strtotime($tanggal.' -90 days')))->where('close', '>', 0)->where('volume', '>', 0)
            ->orderBy('date')->limit(200)->get(['date', 'close', 'last_price', 'listed_shares', 'source'])->map(fn ($r) => AksiKorporasi::baris($r))->all();
        $asal = count(array_filter($rows, fn ($r) => $r['t'] <= $tanggal)) - 1;
        $pembagi = AksiKorporasi::pembagi($rows);
        $aksi = null;
        if ($asal >= 0 && $pembagi[$asal] === null) {
            // Harga sesudah lompatan yang belum jelas tidak dibandingkan dengan proyeksi ini, jadi tidak dinyatakan batal
            $aksi = 'perlu_dicek';
            $rows = array_slice($rows, 0, $asal + 1);
            $pembagi = AksiKorporasi::pembagi($rows);
        }
        $harga = [];
        foreach ($rows as $i => $r) {
            if ($pembagi[$i] !== null) {
                $harga[] = [$r['t'], round($r['c'] / $pembagi[$i], 2)];
            }
        }
        $skala = $asal >= 0 ? RekamJejak::skala((float) $h['harga'], $rows[$asal]['c'], $pembagi[$asal]) : 1.0;
        $setara = fn (float|int $v) => $skala === 1.0 ? $v : AturanBursa::bulat($v / $skala);
        if ($skala !== 1.0) {
            $aksi ??= 'disetarakan';
        }

        $deret = array_values(array_filter($harga, fn ($r) => $r[0] <= $tanggal));
        $sesudah = array_values(array_filter($harga, fn ($r) => $r[0] > $tanggal));
        $batal = array_map(fn ($x) => ['v' => $setara($x['v'])] + $x, $h['batal']);
        $tembus = null;
        foreach ($sesudah as [$t, $c]) {
            if ((isset($h['batal']['bawah']) && $c < $h['batal']['bawah']['v'] / $skala) || (isset($h['batal']['atas']) && $c > $h['batal']['atas']['v'] / $skala)) {
                $tembus = $t;
                break;
            }
        }
        $sesi = $this->sesi();
        $lewat = count(array_filter($sesi, fn ($t) => $t > $tanggal));

        return [
            'tanggal' => $tanggal, 'harga' => $setara($h['harga']), 'keyakinan' => $h['keyakinan'], 'batal' => $batal, 'tembus' => $tembus, 'sesi_lewat' => max($lewat, count($sesudah)), 'aksi' => $aksi, 'henti' => $this->henti($p->kode, $sesi),
            'horizon' => array_map(fn ($x) => array_map($setara, array_diff_key($x, ['sesi' => 1, 'condong' => 1])) + $x, $h['horizon']), 'papan' => $h['papan'] ?? null,
            'teknikal' => array_map(fn ($a) => ['acuan' => array_map(fn ($x) => ($x['j'] === 'harga' ? ['v' => $setara($x['v'])] : []) + $x, $a['acuan'])] + $a, $h['teknikal']), 'risiko' => $h['risiko'], 'tesis_status' => $h['tesis_status'],
            // Kutipan tulisan premium tidak ikut dikirim ke browser
            'tesis' => array_map(fn ($x) => array_diff_key($x, ['kutipan' => 1]), $h['tesis']),
            'model' => config('proyeksi.model')[$p->model]['nama'] ?? $p->model, 'deret' => array_slice($deret, -40), 'nyata' => $sesudah,
        ];
    }

    /** Hari bursa terakhir. Hitungannya memeriksa seluruh emiten, jadi disimpan sebentar. */
    private function sesi(): array
    {
        return cache()->remember('proyeksi.sesi.'.now()->toDateString().'.'.DB::table('stock_prices')->max('date'), now()->addMinutes(10), fn () => app(Sesi::class)->daftar());
    }

    /**
     * Emiten yang tidak ditransaksikan di sesi terakhir. Situs belum menyimpan pengumuman suspensi, jadi ini cuma dugaan dari datanya.
     *
     * @return array{sejak: string, sesi: int, tercatat: bool}|null tercatat: baris harganya ada, tapi volumenya nol
     */
    private function henti(string $kode, array $sesi): ?array
    {
        $akhir = substr((string) DB::table('stock_prices')->where('kode', $kode)->where('volume', '>', 0)->max('date'), 0, 10);
        $tanpa = array_values(array_filter($sesi, fn ($t) => $t > $akhir));

        return $tanpa ? ['sejak' => $akhir, 'sesi' => count($tanpa), 'tercatat' => DB::table('stock_prices')->where('kode', $kode)->where('date', '>', $akhir)->whereIn('date', $tanpa)->exists()] : null;
    }
}
