<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Services\Cms\Rekam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu pintu untuk angka makro yang diisi orang atau agent, dari CMS maupun MCP. Pemeriksaan, penyimpanan, dan riwayatnya sama.
 * Dipanggil di dalam transaksi. Kesalahan isian dilempar sebagai InvalidArgumentException dengan kalimat yang bisa langsung dibaca pengisinya.
 *
 * $siapa: ['jalur' => 'cms' atau 'mcp', 'oleh' => nama, 'user_id' => ?string, 'ip' => ?string]
 */
class Pengisi
{
    public const MAKS_TAUTAN = 500;

    /** Pesan kesalahan tautan, atau null kalau benar. Tautan yang membawa kunci atau kata sandi ditolak, karena tautannya disimpan dan ditampilkan. */
    public static function galatTautan(?string $x): ?string
    {
        $x = trim((string) $x);
        if ($x === '') {
            return 'Tautan sumbernya belum diisi.';
        }
        $u = parse_url($x);
        if (mb_strlen($x) > self::MAKS_TAUTAN || ! preg_match('~^https?://~i', $x) || filter_var($x, FILTER_VALIDATE_URL) === false || ! str_contains($u['host'] ?? '', '.')) {
            return 'Tautan sumbernya belum benar. Tulis lengkap dari https:// dan paling banyak '.self::MAKS_TAUTAN.' huruf.';
        }

        return isset($u['user']) || isset($u['pass']) || preg_match('/(^|&)((api|app|access|auth|service|subscription|client|user|x)?[_-]?(key|token|secret)|password|signature|sig|auth)=/i', $u['query'] ?? '') ? 'Tautannya memuat kunci atau token. Pakai alamat halaman publiknya.' : null;
    }

    /** Pemeriksaan yang sama dengan pratinjau di CMS, ditambah sumber dan tautannya. @return array<int, array<string, mixed>> */
    public static function periksa(array $kirim): array
    {
        $hasil = IsianMassal::periksa($kirim);
        foreach ($hasil as $i => $x) {
            $sumber = trim((string) ($kirim[$i]['sumber'] ?? ''));
            $galat = $x['st'] === 'tolak' ? null : ($sumber === '' ? 'Sumbernya belum diisi.' : (mb_strlen($sumber) > 120 ? 'Nama sumbernya paling banyak 120 huruf.' : self::galatTautan($kirim[$i]['tautan'] ?? null)));
            if ($galat) {
                $hasil[$i] = ['st' => 'tolak', 'pesan' => $galat] + $x;
            }
        }

        return $hasil;
    }

    /** Baris yang harus disetujui satu per satu: menimpa angka otomatis, atau bergerak jauh dari angka sebelumnya. */
    public static function perluYakin(array $x): bool
    {
        return $x['st'] === 'otomatis' || (! in_array($x['st'], ['tolak', 'sama'], true) && $x['loncat']);
    }

    /**
     * Simpan banyak baris. Diperiksa ulang di sini, dan satu baris bermasalah membatalkan semuanya.
     *
     * @param  array<int, array{id: string, per: string, nilai: float|int|string, sumber: string, tautan: string, catatan?: ?string, yakin?: ?bool}>  $kirim
     * @return array{batch: string, jumlah: int, baris: array<int, array<string, mixed>>}
     */
    public static function simpan(array $kirim, Rekam $rekam, array $siapa): array
    {
        $kirim = array_values($kirim);
        $hasil = self::periksa($kirim);
        foreach ($hasil as $i => $x) {
            $nama = ($x['nama'] ?? $x['id']).' '.($x['periode'] ?? $x['per']);
            if ($x['st'] === 'tolak') {
                throw new \InvalidArgumentException("{$nama}: {$x['pesan']} Belum ada yang disimpan.");
            }
            if (self::perluYakin($x) && ! ($kirim[$i]['yakin'] ?? false)) {
                throw new \InvalidArgumentException($nama.($x['loncat'] ? ' bergerak jauh dari angka sebelumnya' : ' sudah punya angka otomatis').', jadi harus dicentang dulu. Belum ada yang disimpan.');
            }
        }
        $simpan = array_filter($hasil, fn ($x) => $x['st'] !== 'sama');
        if (! $simpan) {
            throw new \InvalidArgumentException('Semua angkanya sudah sama dengan yang tersimpan.');
        }
        uasort($simpan, fn ($a, $b) => $a['per'] <=> $b['per']);
        $satuan = DB::table('macro_series')->whereIn('series_key', array_unique(array_column($simpan, 'id')))->orderBy('as_of_date')->orderBy('id')->pluck('unit', 'series_key');
        $catat = [];
        foreach ($simpan as $i => $x) {
            $k = ['series_key' => $x['id']] + array_combine(['label', 'region', 'unit', 'frequency'], Simpanan::keterangan($x['id']));
            $v = ['nilai' => $x['nilai'], 'periode' => $x['periode'], 'tanggal' => $x['per'], 'sumber' => trim($kirim[$i]['sumber']), 'tautan' => trim($kirim[$i]['tautan']), 'catatan' => trim((string) ($kirim[$i]['catatan'] ?? '')) ?: null, 'lalu' => self::sebelum($x['id'], $x['per'])];
            self::tulis(['unit' => $satuan[$x['id']] ?? $k['unit']] + $k, $v, $rekam, $siapa['user_id'] ?? null);
            $catat[] = ['id' => $x['id'], 'lama' => $x['lama']] + $v;
        }
        self::sambung($simpan, $rekam);

        return ['batch' => self::catat($catat, $rekam, $siapa), 'jumlah' => count($simpan), 'baris' => array_values($simpan)];
    }

    /** Satu baris di tanggalnya. Tanggal yang sudah ada diganti, dan isi lamanya dicatat supaya bisa dikembalikan. */
    public static function tulis(array $k, array $v, Rekam $rekam, ?string $userId): void
    {
        $id = DB::table('macro_series')->where('series_key', $k['series_key'])->whereDate('as_of_date', $v['tanggal'])->value('id');
        $isi = $k + [
            'period_label' => $v['periode'], 'as_of_date' => $v['tanggal'], 'value' => $v['nilai'], 'previous_value' => $v['lalu'], 'source' => $v['sumber'],
            'status' => $v['nilai'] === null ? 'unavailable' : 'manual', 'is_optional' => false, 'notes' => $v['catatan'], 'updated_by' => $userId,
        ];
        if ($id) {
            $rekam->baris('macro_series', ['id' => $id], fn () => MacroSeries::findOrFail($id)->fill($isi)->save());

            return;
        }
        $id = MacroSeries::create($isi)->id;
        $rekam->catatan[] = ['t' => 'macro_series', 'w' => ['id' => $id], 'lama' => null, 'baru' => ['value' => DB::table('macro_series')->where('id', $id)->value('value')]];
    }

    /**
     * Riwayat isian. Barisnya ikut di catatan Rekam: waktu diurungkan dari CMS, yang diisi cuma dibatalkan_at, jadi riwayatnya tetap ada.
     *
     * @param  array<int, array<string, mixed>>  $baris
     */
    public static function catat(array $baris, Rekam $rekam, array $siapa): string
    {
        $batch = (string) Str::ulid();
        $sebelum = json_encode($rekam->catatan);
        $kini = now();
        foreach ($baris as $i => $b) {
            $id = DB::table('macro_isian')->insertGetId([
                'batch' => $batch, 'jalur' => $siapa['jalur'], 'series_key' => $b['id'], 'as_of_date' => $b['tanggal'], 'periode' => $b['periode'], 'nilai' => $b['nilai'], 'nilai_lama' => $b['lama'], 'sumber' => $b['sumber'], 'tautan' => $b['tautan'] ?: null,
                'oleh' => mb_substr($siapa['oleh'], 0, 80), 'user_id' => $siapa['user_id'] ?? null, 'ip' => $siapa['ip'] ?? null, 'sebelum' => $i === 0 ? $sebelum : null, 'created_at' => $kini, 'updated_at' => $kini,
            ]);
            $rekam->catatan[] = ['t' => 'macro_isian', 'w' => ['id' => $id], 'lama' => ['dibatalkan_at' => $kini->toDateTimeString()], 'baru' => ['dibatalkan_at' => null]];
        }

        return $batch;
    }

    /** Kembalikan satu kiriman MCP. Ditolak utuh kalau ada barisnya yang sudah diubah lagi. @return int banyaknya angka yang dikembalikan */
    public static function batalkan(string $batch): int
    {
        $l = DB::table('macro_isian')->where('batch', $batch)->where('jalur', 'mcp')->orderBy('id')->lockForUpdate()->get(['id', 'sebelum', 'dibatalkan_at']);
        if ($l->isEmpty()) {
            throw new \InvalidArgumentException('Kirimannya tidak ditemukan. Yang bisa dibatalkan dari sini cuma isian lewat MCP.');
        }
        if ($l[0]->dibatalkan_at) {
            throw new \InvalidArgumentException('Kiriman ini sudah dibatalkan.');
        }
        if (! Rekam::kembalikan(json_decode((string) $l[0]->sebelum, true) ?: [])) {
            throw new \InvalidArgumentException('Angkanya sudah diubah lagi sesudah itu, jadi tidak bisa dibatalkan otomatis.');
        }
        DB::table('macro_isian')->where('batch', $batch)->update(['dibatalkan_at' => now(), 'updated_at' => now()]);

        return $l->count();
    }

    /**
     * Isian yang menghasilkan angka sekarang. Angka yang berubah lewat jalur lain sesudahnya tidak dipasangkan dengan pengisi lamanya.
     *
     * @param  iterable<object>  $baris  baris macro_series
     * @return Collection<string, object> 'seri|tanggal' => baris macro_isian
     */
    public static function asal(iterable $baris): Collection
    {
        $nilai = collect($baris)->filter(fn ($x) => $x->as_of_date !== null)->mapWithKeys(fn ($x) => [$x->series_key.'|'.substr((string) $x->as_of_date, 0, 10) => $x->value]);
        if ($nilai->isEmpty()) {
            return collect();
        }
        $kunci = $nilai->keys()->map(fn ($k) => explode('|', $k));

        return DB::table('macro_isian')->whereNull('dibatalkan_at')->whereIn('series_key', $kunci->pluck(0)->unique()->values())->whereDate('as_of_date', '>=', $kunci->pluck(1)->min())->orderBy('id')->get()
            ->keyBy(fn ($x) => $x->series_key.'|'.substr((string) $x->as_of_date, 0, 10))
            ->filter(fn ($x, $k) => $nilai->has($k) && ($x->nilai === null) === ($nilai[$k] === null) && abs((float) $x->nilai - (float) $nilai[$k]) < 0.00005);
    }

    /** Tautan rilis yang ikut di catatan data awal. */
    public static function tautanCatatan(?string $catatan): ?string
    {
        return preg_match('~https?://[^\s"\'<>]+~', (string) $catatan, $m) ? rtrim($m[0], '.,;)') : null;
    }

    private static function sebelum(string $kunci, string $per): ?float
    {
        $v = DB::table('macro_series')->where('series_key', $kunci)->whereNotNull('value')->whereDate('as_of_date', '<', $per)->orderByDesc('as_of_date')->value('value');

        return $v === null ? null : (float) $v;
    }

    /** Tanggal yang sudah ada tepat sesudah isian baru: kolom "sebelumnya" ikut dibetulkan. Nilainya nggak disentuh. */
    private static function sambung(array $simpan, Rekam $rekam): void
    {
        foreach (collect($simpan)->where('frekuensi', 'daily')->groupBy('id') as $kunci => $l) {
            $baru = $l->pluck('per')->flip();
            $lalu = null;
            foreach (DB::table('macro_series')->where('series_key', $kunci)->whereNotNull('value')->whereDate('as_of_date', '>=', $l->min('per'))->orderBy('as_of_date')->get(['id', 'as_of_date', 'value', 'previous_value']) as $b) {
                $hari = substr((string) $b->as_of_date, 0, 10);
                if (! $baru->has($hari) && $lalu !== null && $baru->has($lalu[0]) && (float) $b->previous_value !== $lalu[1]) {
                    $rekam->ubah('macro_series', ['id' => $b->id], ['previous_value' => $lalu[1]]);
                }
                $lalu = [$hari, (float) $b->value];
            }
        }
    }
}
