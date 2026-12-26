<?php

namespace App\Services\Honor;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat rumus honor mitra. Angkanya dari tabel honor_aturan, hitungannya bilangan bulat supaya pembulatannya tidak pernah meleset.
 *
 * Nilai mutu    = empat skor editor dikali bobotnya (30, 30, 25, 15). Menentukan lolos atau tidaknya dan honor mutu, yang dibayar sekali per tulisan.
 * Dana pembaca  = nominal sebulan yang diisi admin, dibagi menurut porsi pembaca tiap tulisan di bulan itu. Lihat DanaPembaca.
 */
final class AturanHonor
{
    public const JENIS = ['r' => 'riset', 'a' => 'artikel'];

    /** Bobot dalam persen, pedoman halaman 2 */
    public const BOBOT = ['akurasi' => 30, 'analisis' => 30, 'originalitas' => 25, 'penyajian' => 15];

    /** Quality gate. Semuanya harus sudah dicek dan aman, berapa pun nilainya. */
    public const GATE = [
        'data' => 'Datanya asli, nggak ada yang direkayasa',
        'orisinal' => 'Tulisannya orisinal, bukan plagiarisme',
        'sumber' => 'Sumbernya ada dan bisa dibuka',
        'material' => 'Nggak ada kesalahan material yang belum dibetulkan',
        'konflik' => 'Konflik kepentingan sudah diungkapkan',
        'mandiri' => 'Karya utuh, bukan pecahan atau duplikat tulisan lain',
    ];

    public const MAKS_REVISI = 2;

    /** Batas honor mutu satu tulisan yang ditetapkan pemilik, 25 Desember 2026. Setelan di luar batas ini ditolak. */
    public const BATAS = ['r' => [0, 100000], 'a' => [10000, 50000]];

    /** Nilai mutu minimal buat riset. Artikel tidak punya nilai minimal, editor yang memutuskan diterima atau tidak. */
    public const RISET_LULUS = 60;

    /** Riset dengan nilai mutu di bawah ini wajib perbaikan final sebelum disetujui */
    public const RISET_TANPA_PERBAIKAN = 70;

    /** Nilai mutu: 85,25 jadi 85 dan 84,5 jadi 85 */
    public static function kualitas(array $skor): int
    {
        $n = 0;
        foreach (self::BOBOT as $k => $bobot) {
            $n += (int) $skor[$k] * $bobot;
        }

        return intdiv($n + 50, 100);
    }

    public static function lolos(string $jenis, int $kualitas): bool
    {
        return $jenis !== 'r' || $kualitas >= self::RISET_LULUS;
    }

    /** Honor mutu, dikunci waktu tulisannya disetujui. Brief khusus nominalnya tetap. */
    public static function mutu(object $aturan, int $kualitas, bool $khusus = false): int
    {
        if ($khusus && $aturan->khusus) {
            return (int) $aturan->khusus;
        }
        $tarif = self::tarif($aturan);
        foreach ($tarif as $p) {
            if ($kualitas >= $p['min']) {
                return $p['honor'];
            }
        }

        return end($tarif)['honor'];
    }

    /** Honor satu tulisan yang masuk saldo. Brief khusus nominalnya tetap, yang lain paling rendah batas minimalnya. */
    public static function total(object $aturan, int $mutu, bool $khusus = false): int
    {
        return $khusus ? $mutu : max((int) $aturan->minimal, $mutu);
    }

    /**
     * Dana satu jenis tulisan dibagi menurut porsi pembacanya, dibulatkan ke bawah, dan satu tulisan paling banyak sekian persen dananya.
     * Yang tidak terbagi (batas, pembulatan, atau tidak ada pembaca sama sekali) jadi sisa, jadi yang dibayar tidak pernah melebihi dananya.
     *
     * @param  array<int, int>  $pembaca  nomor tulisan => jumlah pembaca
     * @return array{0: array<int, int>, 1: int} bagian tiap tulisan dan sisanya
     */
    public static function bagi(int $dana, int $batas, array $pembaca): array
    {
        $semua = array_sum($pembaca);
        $maks = intdiv($dana * $batas, 100);
        $bagi = array_map(fn ($n) => $semua > 0 ? min($maks, intdiv($dana * $n, $semua)) : 0, $pembaca);

        return [$bagi, $dana - array_sum($bagi)];
    }

    /** @return array<int, array{min: int, honor: int}> dari nilai tertinggi */
    public static function tarif(object $aturan): array
    {
        $t = array_map(fn ($p) => ['min' => (int) $p['min'], 'honor' => (int) $p['honor']], json_decode($aturan->tarif, true));
        usort($t, fn ($a, $b) => $b['min'] <=> $a['min']);

        return $t;
    }

    /**
     * Aturan yang berlaku di waktu itu. Riset sebelum aturan pertama memakai aturan pertama.
     * Artikel sebelum aturan artikel berlaku tidak punya aturan (null), jadi tidak bisa dinilai dan tidak ada angkanya.
     */
    public static function pada(string $jenis, $waktu, ?Collection $semua = null): ?object
    {
        $l = ($semua ?? self::semua())->where('jenis', $jenis);

        return $l->where('berlaku_mulai', '<=', Carbon::parse($waktu)->toDateTimeString())->last() ?? ($jenis === 'r' ? $l->first() : null);
    }

    /** Semua aturan yang punya tanggal mulai, dari yang paling lama */
    public static function semua(): Collection
    {
        return DB::table('honor_aturan')->whereNotNull('berlaku_mulai')->orderBy('berlaku_mulai')->orderBy('id')->get();
    }

    /** Aturan yang berlaku tepat sebelum aturan ini */
    public static function sebelum(object $aturan): ?object
    {
        return DB::table('honor_aturan')->where('jenis', $aturan->jenis)->where('berlaku_mulai', '<', $aturan->berlaku_mulai)->orderByDesc('berlaku_mulai')->orderByDesc('id')->first();
    }

    /**
     * Berapa tulisan di saldo yang ikut dihitung dan ambangnya. Tiap tulisan membawa aturannya sendiri, jadi ambang yang dinaikkan tidak menahan tulisan lama.
     * Satu tulisan dihitung sekali, entah yang menunggu cair honor mutunya, bagian dana pembacanya, atau dua-duanya.
     *
     * @param  Collection  $dana  nomor tulisan yang bagian dana pembacanya sudah terkunci dan belum cair
     * @return array{0: int, 1: int}
     */
    public static function ambangSaldo(string $jenis, Collection $nilai, Collection $dana, ?Collection $aturan = null): array
    {
        $aturan ??= DB::table('honor_aturan')->whereIn('id', $nilai->pluck('aturan_id')->unique())->get();
        $per = $aturan->keyBy('id');
        $pakai = $nilai->pluck('aturan_id')->unique()->map(fn ($i) => $per[$i] ?? null)->filter();
        $kini = $pakai->isEmpty() || $dana->isNotEmpty() ? (self::pada($jenis, now()) ?? self::menunggu($jenis)) : null;
        $ambang = (int) $pakai->push($kini)->filter()->min('ambang');

        return [$nilai->filter(fn ($n) => ! $n->khusus || $per[$n->aturan_id]->khusus_dihitung)->pluck('tulisan_id')->concat($dana)->map(fn ($i) => (int) $i)->unique()->count(), $ambang];
    }

    /** Jumlah tulisan yang dihitung buat ambang pencairan */
    public static function hitungan(object $aturan, iterable $nilai): int
    {
        return collect($nilai)->filter(fn ($n) => ! $n->khusus || $aturan->khusus_dihitung)->count();
    }

    /** Aturan yang sudah disiapkan tapi belum mulai: tanggalnya kosong atau masih di depan */
    public static function menunggu(string $jenis): ?object
    {
        return DB::table('honor_aturan')->where('jenis', $jenis)->where(fn ($q) => $q->whereNull('berlaku_mulai')->orWhere('berlaku_mulai', '>', now()))->orderByDesc('id')->first();
    }
}
