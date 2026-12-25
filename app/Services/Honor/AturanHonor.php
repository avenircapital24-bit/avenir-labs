<?php

namespace App\Services\Honor;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat rumus honor mitra. Angkanya dari tabel honor_aturan, hitungannya bilangan bulat supaya pembulatannya tidak pernah meleset.
 *
 * Nilai mutu    = empat skor editor dikali bobotnya (30, 30, 25, 15). Menentukan lolos atau tidaknya dan honor mutu.
 * Skor pembaca  = dari peringkat pembaca di antara tulisan mitra sejenis. Peringkat 1 selalu 100, berapa pun pembacanya.
 * Honor         = honor mutu + skor pembaca% x honor pembaca maksimal, paling rendah batas minimalnya.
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

    /** Batas total honor satu tulisan yang ditetapkan pemilik, 25 Desember 2026. Setelan di luar batas ini ditolak. */
    public const BATAS = ['r' => [0, 150000], 'a' => [10000, 50000]];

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

    /** Peringkat 1 sampai 5 memakai skor tetap. Sisanya turun merata dari skor peringkat 6 sampai peringkat terakhir. Tanpa pembaca selalu 0. */
    public static function skorPembaca(object $aturan, int $pembaca, int $peringkat, int $peserta): int
    {
        if ($pembaca <= 0) {
            return 0;
        }
        $skor = self::skorPeringkat($aturan);
        $atas = count($skor) - 1;
        if ($peringkat <= $atas) {
            return $skor[$peringkat - 1];
        }
        $sisa = $peserta - $atas;

        return intdiv(2 * $skor[$atas] * ($peserta - $peringkat + 1) + $sisa, 2 * $sisa);
    }

    /** @return int[] skor peringkat 1 sampai 5, lalu skor peringkat 6 */
    public static function skorPeringkat(object $aturan): array
    {
        return array_map('intval', json_decode((string) ($aturan->skor_peringkat ?? ''), true) ?: [100, 98, 96, 94, 92, 90]);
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

    /** Apakah honornya masih menunggu hitungan pembaca */
    public static function pakaiPembaca(object $aturan, bool $khusus = false): bool
    {
        return $aturan->pembaca_maks > 0 && ! $khusus;
    }

    /** Tiap 1 poin skor pembaca bernilai 1% dari honor pembaca maksimal, dibulatkan ke rupiah terdekat */
    public static function pembaca(object $aturan, int $skor): int
    {
        return intdiv((int) $aturan->pembaca_maks * $skor + 50, 100);
    }

    public static function total(object $aturan, int $mutu, int $pembaca): int
    {
        return max((int) $aturan->minimal, $mutu + $pembaca);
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
     *
     * @return array{0: int, 1: int}
     */
    public static function ambangSaldo(string $jenis, Collection $nilai, ?Collection $aturan = null): array
    {
        $aturan ??= DB::table('honor_aturan')->whereIn('id', $nilai->pluck('aturan_id')->unique())->get();
        $per = $aturan->keyBy('id');
        $pakai = $nilai->pluck('aturan_id')->unique()->map(fn ($i) => $per[$i] ?? null)->filter();
        $ambang = $pakai->isEmpty() ? (int) (self::pada($jenis, now()) ?? self::menunggu($jenis))->ambang : (int) $pakai->min('ambang');

        return [$nilai->filter(fn ($n) => ! $n->khusus || $per[$n->aturan_id]->khusus_dihitung)->count(), $ambang];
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
