<?php

namespace App\Services\Mcp;

use App\Models\ActivityLog;
use App\Models\MarketSnapshot;
use App\Services\Cms\Rekam;
use App\Services\Makro\IsianMassal;
use App\Services\Makro\Kesegaran;
use App\Services\Makro\Pengisi;
use App\Services\Makro\Simpanan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data Makro untuk agent, menumpang server MCP utama dengan izin yang sama seperti menulis artikel.
 * Menyimpan selalu dua langkah: check_macro_values memberi kode, save_macro_values menyimpan persis yang diperiksa itu. Aturannya satu dengan CMS (Makro\Pengisi).
 * Kunci MCP dipakai bersama, jadi nama pengisi adalah pengakuan agentnya. Alamat IP-nya ikut dicatat.
 */
class MakroMcpService
{
    public const TOOLS = ['list_macro_series', 'get_macro_history', 'check_macro_values', 'save_macro_values', 'undo_macro_values'];

    /** Yang mengubah data, jadi ikut saklar services.makro.mcp_tulis (MCP_ALLOW_WRITE) dan catatan tulis MCP. */
    public const TULIS = ['save_macro_values', 'undo_macro_values'];

    private const MENIT_BERLAKU = 30;

    public static function toolsSchema(): array
    {
        $teks = fn (string $d, array $o = []) => ['type' => 'string', 'description' => $d] + $o;
        $pengisi = $teks('Nama agent atau orang yang mengisi, misalnya "Baskara". Dicatat di riwayat.', ['minLength' => 2, 'maxLength' => 60]);

        return [
            ['name' => 'list_macro_series', 'description' => 'Daftar semua seri Dashboard Makro: satuan, batas wajar, cara menulis tanggalnya, angka terakhir, sumber, tautan, siapa yang mengisi, umur data dalam hari, dan tanda "lama" kalau rilis barunya mestinya sudah ada. Mulai dari sini sebelum mengisi.', 'inputSchema' => ['type' => 'object', 'properties' => [
                'wilayah' => $teks('Saring wilayah', ['enum' => ['domestik', 'global']]),
                'frekuensi' => $teks('Saring frekuensi', ['enum' => ['daily', 'weekly', 'monthly', 'quarterly']]),
                'hanya_lama' => ['type' => 'boolean', 'description' => 'true: cuma yang datanya lama atau belum ada'],
                'cari' => $teks('Kata di nama atau kunci seri, misalnya "sbn"'),
            ]]],
            ['name' => 'get_macro_history', 'description' => 'Riwayat satu seri: angka yang tersimpan, dan semua isian dari CMS maupun MCP lengkap dengan sumber, tautan, waktu isi, angka yang digantikan, dan yang sudah dibatalkan.', 'inputSchema' => ['type' => 'object', 'required' => ['id'], 'properties' => [
                'id' => $teks('Kunci seri dari list_macro_series, misalnya sbn_1y'),
                'limit' => ['type' => 'integer', 'description' => 'Banyaknya baris terbaru, 1 sampai 100. Default 30'],
            ]]],
            ['name' => 'check_macro_values', 'description' => 'Langkah 1. Memeriksa satu atau banyak angka tanpa menyimpan. Pakai angka yang benar-benar dibaca di halaman penerbit resminya, bukan perkiraan dan bukan Yahoo. Kalau semua baris lolos, jawabannya memuat kode_periksa untuk save_macro_values. Baris yang menimpa angka otomatis atau meloncat jauh diberi perlu_disetujui.', 'inputSchema' => ['type' => 'object', 'required' => ['pengisi', 'baris'], 'properties' => [
                'pengisi' => $pengisi,
                'baris' => ['type' => 'array', 'minItems' => 1, 'maxItems' => IsianMassal::MAKS, 'items' => ['type' => 'object', 'required' => ['id', 'per', 'nilai', 'sumber', 'tautan'], 'properties' => [
                    'id' => $teks('Kunci seri dari list_macro_series'),
                    'per' => $teks('Tanggal observasi YYYY-MM-DD untuk seri harian, mingguan, dan yang bertanggal sendiri. Periode seperti "Nov 2026" atau "3Q26" untuk bulanan dan kuartalan. Bukan tanggal mengisi dan bukan tanggal rilis.'),
                    'nilai' => ['type' => 'number', 'description' => 'Angka dalam satuan serinya, desimal memakai titik'],
                    'sumber' => $teks('Nama penerbit datanya', ['maxLength' => 120]),
                    'tautan' => $teks('Alamat https halaman tempat angkanya dibaca, tanpa kunci atau token', ['maxLength' => Pengisi::MAKS_TAUTAN]),
                    'catatan' => $teks('Opsional', ['maxLength' => 255]),
                ]]],
            ]]],
            ['name' => 'save_macro_values', 'description' => 'Langkah 2. Menyimpan persis baris yang sudah diperiksa check_macro_values, langsung tampil di Dashboard Makro. Satu baris bermasalah membatalkan semuanya. Jawabannya memuat batch untuk membatalkan.', 'inputSchema' => ['type' => 'object', 'required' => ['pengisi', 'kode_periksa'], 'properties' => [
                'pengisi' => $pengisi,
                'kode_periksa' => $teks('Kode dari check_macro_values, berlaku '.self::MENIT_BERLAKU.' menit'),
                'setujui' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Nomor baris perlu_disetujui yang sudah dicek ulang ke sumbernya dan memang benar'],
            ]]],
            ['name' => 'undo_macro_values', 'description' => 'Membatalkan satu kiriman save_macro_values. Angka sebelumnya kembali, riwayatnya tetap tercatat. Ditolak kalau angkanya sudah diubah lagi.', 'inputSchema' => ['type' => 'object', 'required' => ['pengisi', 'batch'], 'properties' => [
                'pengisi' => $pengisi,
                'batch' => $teks('Kode batch dari save_macro_values'),
                'alasan' => $teks('Opsional, ikut dicatat', ['maxLength' => 160]),
            ]]],
        ];
    }

    public function execute(string $nama, array $a): array
    {
        try {
            return ['status' => 'success'] + match ($nama) {
                'list_macro_series' => $this->daftar($a),
                'get_macro_history' => $this->riwayat($a),
                'check_macro_values' => $this->periksa($a),
                'save_macro_values' => $this->simpan($a),
                'undo_macro_values' => $this->batalkan($a),
            };
        } catch (\InvalidArgumentException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            report($e);

            return ['status' => 'error', 'message' => 'Data makro belum bisa diproses. Tidak ada yang disimpan.'];
        }
    }

    /* ---------- Membaca ---------- */

    private function daftar(array $a): array
    {
        [$kini, $sehat] = [now('Asia/Jakarta')->toDateString(), Kesegaran::sehat()];
        $terbaru = $this->terbaru();
        $asal = Pengisi::asal($terbaru);
        $cari = mb_strtolower($this->teks($a, 'cari'));
        $seri = [];
        foreach (IsianMassal::daftar() as $s) {
            $x = $terbaru->get($s['id']);
            $per = $x ? substr((string) $x->as_of_date, 0, 10) : null;
            $isi = $x ? $asal->get($s['id'].'|'.$per) : null;
            $lama = ! $x || Kesegaran::lama($s['id'], $s['per'], $per, (string) $x->source, $kini, $sehat);
            if ((($a['wilayah'] ?? '') ?: $s['wilayah']) !== $s['wilayah'] || (($a['frekuensi'] ?? '') ?: $s['per']) !== $s['per'] || (($a['hanya_lama'] ?? false) === true && ! $lama) || ($cari !== '' && ! str_contains(mb_strtolower($s['nama'].' '.$s['id']), $cari))) {
                continue;
            }
            $seri[] = [
                'id' => $s['id'], 'nama' => $s['nama'], 'wilayah' => $s['wilayah'], 'satuan' => $s['satuan'], 'frekuensi' => $s['per'], 'batas_wajar' => $s['batas'],
                'cara_menulis_per' => $s['sendiri'] || in_array($s['per'], ['daily', 'weekly'], true) ? 'tanggal, misalnya 2026-12-30' : 'periode, misalnya '.($s['per'] === 'quarterly' ? '3Q26' : 'Nov 2026'),
                'terakhir' => $x ? ['tanggal' => $per, 'periode' => $x->period_label, 'nilai' => (float) $x->value, 'sumber' => $x->source, 'tautan' => $isi->tautan ?? Pengisi::tautanCatatan($x->notes), 'cara' => $x->status === 'live' ? 'otomatis atau data awal' : 'diisi tangan', 'diisi_oleh' => $isi->oleh ?? null, 'waktu_isi' => $this->waktu($isi->created_at ?? $x->updated_at)] : null,
                'umur_hari' => $x ? intdiv(strtotime($kini) - strtotime($per), 86400) : null, 'lama' => $lama,
            ];
        }

        return ['per' => $this->waktu(now()), 'jumlah' => count($seri), 'seri' => $seri, 'tidak_bisa_diisi_di_sini' => $this->bursa($kini)];
    }

    /** Dari berkas bursa yang diunggah di Admin, dan dipakai juga oleh Desk Brief dan backtest. Mengisinya di sini akan membuat dua angka yang berbeda. */
    private function bursa(string $kini): array
    {
        $l = [];
        foreach (['IHSG' => 'IHSG', 'FOREIGN_NET_TODAY' => 'Arus asing bersih'] as $k => $nama) {
            // IHSG disaring seperti di halaman lain, jadi salinan penutupan kemarin tidak terbaca sebagai angka hari ini
            $x = ($k === 'IHSG' ? MarketSnapshot::ihsgResmi()->toBase() : DB::table('market_snapshots')->where('symbol_or_metric', $k))->orderByDesc('date')->orderByDesc('id')->first(['date', 'value', 'source']);
            $per = $x ? substr((string) $x->date, 0, 10) : null;
            $l[] = ['nama' => $nama, 'tanggal' => $per, 'nilai' => $x ? (float) $x->value : null, 'sumber' => $x->source ?? null, 'lama' => ! $x || Kesegaran::basi($per, '', $kini), 'keterangan' => 'Ikut berkas bursa yang diunggah di Admin'];
        }

        return $l;
    }

    private function terbaru()
    {
        $akhir = DB::table('macro_series')->whereNotNull('value')->whereNotNull('as_of_date')->where('status', '!=', 'unavailable')->selectRaw('series_key as kunci, max(as_of_date) as akhir')->groupBy('series_key');

        return DB::table('macro_series')->joinSub($akhir, 'a', fn ($j) => $j->on('a.kunci', '=', 'macro_series.series_key')->on('a.akhir', '=', 'macro_series.as_of_date'))->get(['macro_series.*'])->keyBy('series_key');
    }

    private function riwayat(array $a): array
    {
        $id = $this->teks($a, 'id');
        [$nama, , $satuan, $frekuensi] = Simpanan::keterangan($id);
        $n = max(1, min(100, (int) ($a['limit'] ?? 30)));
        $angka = DB::table('macro_series')->where('series_key', $id)->whereNotNull('as_of_date')->whereNotNull('value')->orderByDesc('as_of_date')->limit($n)->get();
        $asal = Pengisi::asal($angka);

        return [
            'id' => $id, 'nama' => $nama, 'satuan' => $satuan, 'frekuensi' => $frekuensi,
            'angka' => $angka->map(function ($x) use ($asal) {
                $per = substr((string) $x->as_of_date, 0, 10);
                $i = $asal->get($x->series_key.'|'.$per);

                return ['tanggal' => $per, 'periode' => $x->period_label, 'nilai' => (float) $x->value, 'sumber' => $x->source, 'tautan' => $i->tautan ?? Pengisi::tautanCatatan($x->notes), 'diisi_oleh' => $i->oleh ?? null, 'waktu_isi' => $this->waktu($i->created_at ?? $x->updated_at), 'catatan' => $x->notes];
            })->all(),
            'isian' => DB::table('macro_isian')->where('series_key', $id)->orderByDesc('id')->limit($n)->get()->map(fn ($x) => [
                'waktu_isi' => $this->waktu($x->created_at), 'oleh' => $x->oleh, 'jalur' => $x->jalur, 'tanggal' => substr((string) $x->as_of_date, 0, 10), 'nilai' => $x->nilai === null ? null : (float) $x->nilai, 'menggantikan' => $x->nilai_lama === null ? null : (float) $x->nilai_lama, 'sumber' => $x->sumber, 'tautan' => $x->tautan,
                'batch' => $x->batch, 'dibatalkan' => $x->dibatalkan_at !== null,
            ])->all(),
        ];
    }

    /* ---------- Mengisi ---------- */

    private function periksa(array $a): array
    {
        $pengisi = $this->pengisi($a);
        $baris = $a['baris'] ?? null;
        if (! is_array($baris) || ! $baris || count($baris) > IsianMassal::MAKS) {
            throw new \InvalidArgumentException('Isi "baris" dengan 1 sampai '.IsianMassal::MAKS.' angka.');
        }
        $kirim = [];
        foreach (array_values($baris) as $i => $b) {
            foreach (['id', 'per', 'sumber', 'tautan', 'catatan'] as $k) {
                if (! is_array($b) || isset($b[$k]) && ! is_string($b[$k])) {
                    throw new \InvalidArgumentException('Baris '.($i + 1).": bentuknya belum benar, \"{$k}\" harus teks.");
                }
            }
            // "7,67" atau "18.495" dalam bentuk teks bisa terbaca keliru, jadi cuma angka JSON yang diterima
            $kirim[] = ['id' => trim($b['id'] ?? ''), 'per' => trim($b['per'] ?? ''), 'nilai' => is_int($b['nilai'] ?? null) || is_float($b['nilai'] ?? null) ? $b['nilai'] : '', 'sumber' => trim($b['sumber'] ?? ''), 'tautan' => trim($b['tautan'] ?? ''), 'catatan' => mb_substr(trim($b['catatan'] ?? ''), 0, 255)];
        }
        $hasil = Pengisi::periksa($kirim);
        $tolak = count(array_filter($hasil, fn ($x) => $x['st'] === 'tolak'));
        $baru = count(array_filter($hasil, fn ($x) => ! in_array($x['st'], ['tolak', 'sama'], true)));
        $kode = null;
        if (! $tolak && $baru) {
            $kode = Str::random(32);
            Cache::put(self::kunci($kode), ['pengisi' => $pengisi, 'baris' => $kirim, 'sidik' => self::sidik($hasil)], now()->addMinutes(self::MENIT_BERLAKU));
        }

        return [
            'tersimpan' => false, 'kode_periksa' => $kode, 'berlaku_menit' => $kode ? self::MENIT_BERLAKU : null,
            'ringkas' => $tolak ? "{$tolak} baris ditolak. Betulkan atau buang barisnya, lalu periksa lagi." : ($baru ? "{$baru} angka siap disimpan dengan save_macro_values." : 'Semua angkanya sudah sama dengan yang tersimpan.'),
            'baris' => array_map(fn ($x, $i) => [
                'nomor' => $i + 1, 'id' => $x['id'], 'nama' => $x['nama'] ?? null, 'tanggal' => $x['per'], 'periode' => $x['periode'] ?? null, 'nilai' => $x['nilai'], 'satuan' => $x['satuan'] ?? null,
                'hasil' => ['baru' => 'tanggal baru', 'ganti' => 'mengganti isian tangan', 'otomatis' => 'menimpa angka otomatis', 'sama' => 'sudah sama, dilewati', 'tolak' => 'ditolak'][$x['st']], 'pesan' => $x['pesan'],
                'angka_sekarang' => $x['lama'], 'sumber_sekarang' => $x['sumberLama'], 'pembanding' => $x['banding'] === null ? null : ['tanggal' => $x['bandingPer'], 'nilai' => $x['banding']], 'perlu_disetujui' => Pengisi::perluYakin($x), 'meloncat' => $x['loncat'],
            ], $hasil, array_keys($hasil)),
        ];
    }

    private function simpan(array $a): array
    {
        $pengisi = $this->pengisi($a);
        $kode = $this->teks($a, 'kode_periksa');
        $x = preg_match('/^[A-Za-z0-9]{32}$/', $kode) ? Cache::get(self::kunci($kode)) : null;
        if (! $x) {
            throw new \InvalidArgumentException('Kode periksanya tidak dikenal atau sudah lewat. Jalankan check_macro_values lagi.');
        }
        if ($x['pengisi'] !== $pengisi) {
            throw new \InvalidArgumentException('Nama pengisinya beda dengan waktu diperiksa.');
        }
        // Permintaan yang dikirim ulang mendapat jawaban yang sama, tidak menyimpan dua kali
        if (isset($x['jawaban'])) {
            return $x['jawaban'] + ['diulang' => true];
        }
        if (! Cache::add(self::kunci($kode).':jalan', 1, 60)) {
            throw new \InvalidArgumentException('Kiriman ini masih diproses. Tunggu sebentar, lalu kirim lagi dengan kode yang sama.');
        }
        try {
            $setuju = array_map('intval', array_filter(is_array($a['setujui'] ?? null) ? $a['setujui'] : [], 'is_numeric'));
            $jawab = DB::transaction(function () use ($x, $setuju, $pengisi) {
                $hasil = Pengisi::periksa($x['baris']);
                if (self::sidik($hasil) !== $x['sidik']) {
                    throw new \InvalidArgumentException('Data serinya berubah sejak diperiksa. Jalankan check_macro_values lagi. Belum ada yang disimpan.');
                }
                $kurang = array_keys(array_filter($hasil, fn ($h, $i) => Pengisi::perluYakin($h) && ! in_array($i + 1, $setuju, true), ARRAY_FILTER_USE_BOTH));
                if ($kurang) {
                    throw new \InvalidArgumentException('Baris '.implode(', ', array_map(fn ($i) => $i + 1, $kurang)).' menimpa angka otomatis atau meloncat jauh. Cek lagi ke sumbernya, lalu tulis nomornya di "setujui". Belum ada yang disimpan.');
                }
                $r = Pengisi::simpan(array_map(fn ($b) => $b + ['yakin' => true], $x['baris']), new Rekam, ['jalur' => 'mcp', 'oleh' => $pengisi, 'ip' => request()->ip()]);
                $this->catatLog('simpan', "{$pengisi} mengisi {$r['jumlah']} angka Data Makro lewat MCP, batch {$r['batch']}", array_map(fn ($b) => $b['id'].' '.$b['per'], $r['baris']));

                return ['tersimpan' => true, 'batch' => $r['batch'], 'jumlah' => $r['jumlah'], 'baris' => array_map(fn ($b) => ['id' => $b['id'], 'tanggal' => $b['per'], 'periode' => $b['periode'], 'nilai' => $b['nilai'], 'menggantikan' => $b['lama']], $r['baris'])];
            }, 3);
            Cache::put(self::kunci($kode), ['jawaban' => $jawab] + $x, now()->addDay());
        } finally {
            Cache::forget(self::kunci($kode).':jalan');
        }

        return $jawab;
    }

    private function batalkan(array $a): array
    {
        $pengisi = $this->pengisi($a);
        $batch = $this->teks($a, 'batch');
        $alasan = Str::limit(strip_tags($this->teks($a, 'alasan')), 160);
        $n = DB::transaction(function () use ($batch, $pengisi, $alasan) {
            $n = Pengisi::batalkan($batch);
            $this->catatLog('batal', "{$pengisi} membatalkan {$n} angka Data Makro lewat MCP, batch {$batch}".($alasan ? ". Alasan: {$alasan}" : ''));

            return $n;
        }, 3);

        return ['dibatalkan' => $n, 'batch' => $batch, 'jumlah' => $n];
    }

    /* ---------- Alat ---------- */

    private static function kunci(string $kode): string
    {
        return 'mcp:makro:periksa:'.$kode;
    }

    /** Keadaan tabel yang dilihat waktu diperiksa. Kalau berubah, persetujuannya sudah tidak berlaku. */
    private static function sidik(array $hasil): string
    {
        return md5(json_encode(array_map(fn ($x) => [$x['st'], $x['per'], $x['nilai'], $x['lama'], $x['sumberLama'], $x['banding'], $x['bandingPer'], $x['loncat']], $hasil)));
    }

    private function teks(array $a, string $k): string
    {
        return is_string($a[$k] ?? null) ? trim($a[$k]) : '';
    }

    private function pengisi(array $a): string
    {
        $x = trim(preg_replace('/\s+/u', ' ', strip_tags($this->teks($a, 'pengisi'))) ?? '');
        if (mb_strlen($x) < 2 || mb_strlen($x) > 60) {
            throw new \InvalidArgumentException('Isi "pengisi" dengan nama agent atau orangnya, 2 sampai 60 huruf.');
        }

        return $x;
    }

    private function waktu($x): ?string
    {
        return $x ? Carbon::parse($x)->timezone('Asia/Jakarta')->format('Y-m-d H:i').' WIB' : null;
    }

    private function catatLog(string $aksi, string $pesan, array $sasaran = []): void
    {
        ActivityLog::create(['user_id' => null, 'action' => 'cms.makro.mcp.'.$aksi, 'description' => $pesan.($sasaran ? ' ('.Str::limit(implode(', ', $sasaran), 160).')' : ''), 'ip_address' => request()->ip(), 'user_agent' => Str::limit((string) request()->userAgent(), 250)]);
    }
}
