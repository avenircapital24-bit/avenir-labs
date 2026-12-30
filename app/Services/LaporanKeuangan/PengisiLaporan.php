<?php

namespace App\Services\LaporanKeuangan;

use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Memasukkan semua file "FinancialStatement-*.xlsx" yang sudah kita punya ke tabel fs_*, sedikit demi sedikit dan aman diulang.
 * Sumbernya: dokumen yang dulu dibaca pembaca versi lama, unggahan admin di server ini, arsip unggahan di R2, dan arsip Google Drive tim.
 * Tidak mengambil apa pun dari situs IDX.
 */
class PengisiLaporan
{
    public const MAKS_COBA = 3;
    /** Sumber yang sedang putus membuat semua file gagal. Putaran itu dihentikan di sini, supaya jatah mencoba file lainnya tidak ikut habis. */
    private const MAKS_GAGAL_BERUNTUN = 5;
    /** Ruang database per file, diukur di MariaDB 10.11 dengan 110 file: 160 KB. */
    private const BYTE_PER_FILE = 165 * 1024;
    private const TANDA_PENUH = 'laporan_keuangan_isi_berhenti';
    /** Unggahan disimpan server menurut isinya, dan sebagian besar xlsx dari IDX dikenali sebagai zip, jadi nama simpanannya berakhiran .zip, dan beberapa .bin. */
    private const AKHIRAN = '/\.(xlsx|zip|bin)$/i';
    private const NAMA = '/FinancialStatement-(\d{4})-(Tahunan|III|II|I)-([A-Z0-9]+)\.xlsx$/i';

    /** Nama asli unggahan admin kadang ada tambahannya, misalnya "(1)". */
    private const NAMA_LONGGAR = '/FinancialStatement-(\d{4})-(Tahunan|III|II|I)-([A-Z0-9]+)/i';

    private array $terbuka = [];
    private float $dilihat = 0;
    private ?string $sibuk = null;
    /** @var array<string, true> */
    private array $kodeMasuk = [];
    /** @var list<int> nomor baris antrean yang sudah diurutkan, dikerjakan dari depan */
    private array $giliran = [];
    /** @var array<string, float>|null */
    private ?array $kapitalisasi = null;

    public function __construct(private DynamicFinancialStatementService $layanan) {}

    public function tersedia(): bool
    {
        return Schema::hasTable('fs_fill_items') && Schema::hasTable('fs_source_documents') && Schema::hasTable('fs_notes');
    }

    public function sisa(): int
    {
        return DB::table('fs_fill_items')->where('status', 'menunggu')->count();
    }

    /** Kumpulkan daftar file dari semua sumber, atau dari satu sumber saja. Satu sumber yang gagal tidak menghentikan yang lain. */
    public function daftar(?callable $kabar = null, ?string $hanya = null): array
    {
        $hasil = [];
        // Arsip yang dibuka cara lama (pesannya belum menyebut "masuk antrean"), termasuk yang gagal karena kurang ruang disk, didaftar sekali lagi isinya.
        DB::table('fs_fill_items')->where('sumber', 'r2')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status', 'selesai')->where(fn ($q) => $q->whereNull('pesan')->orWhere('pesan', 'not like', '%masuk antrean%')))
                ->orWhere(fn ($q) => $q->where('status', 'gagal')->where('pesan', 'like', 'Ruang disk tidak cukup%')))
            ->update(['status' => 'menunggu', 'percobaan' => 0, 'updated_at' => now()]);
        foreach (['dokumen' => 'dariDokumen', 'unggahan' => 'dariUnggahan', 'r2' => 'dariR2', 'drive' => 'dariDrive', 'catatan' => 'dariCatatan'] as $sumber => $cara) {
            if ($hanya && $hanya !== $sumber) {
                continue;
            }
            try {
                $hasil[$sumber] = $this->{$cara}();
            } catch (\Throwable $e) {
                $hasil[$sumber] = 0;
                $kabar && $kabar("Sumber {$sumber} tidak terbaca: " . $e->getMessage());
                report($e);
            }
        }
        // Yang gagal dicoba lagi di putaran berikutnya, paling banyak tiga kali.
        DB::table('fs_fill_items')->where('status', 'gagal')->where('percobaan', '<', self::MAKS_COBA)->when($hanya, fn ($q) => $q->whereIn('sumber', $hanya === 'r2' ? ['r2', 'arsip'] : [$hanya]))->update(['status' => 'menunggu', 'updated_at' => now()]);

        return $hasil;
    }

    /**
     * Demo dan Live satu server, jadi pengisian ini tidak boleh menghabiskan disknya. Diperiksa sebelum tiap file.
     * Berhenti kalau sisa disk di bawah batas, atau tabel fs_* sudah melewati jatahnya. Antrean dikerjakan dari laporan terbaru,
     * jadi yang tertinggal adalah periode paling lama. Lanjut sendiri begitu ruangnya ada lagi.
     */
    public function alasanBerhenti(int $tambahan = 0): ?string
    {
        $batas = (float) config('services.laporan_keuangan.sisa_disk_gb') * 1024 ** 3;
        $sisa = $this->sisaDisk();
        if ($sisa !== null && $sisa - $tambahan < $batas) {
            return sprintf('sisa disk %.1f GB, batasnya %.1f GB', $sisa / 1024 ** 3, $batas / 1024 ** 3);
        }
        if ($sibuk = $this->serverSibuk()) {
            return $sibuk;
        }
        $jatah = (float) config('services.laporan_keuangan.jatah_gb') * 1024 ** 3;
        $pakai = $this->ukuranTabel();

        return $pakai > $jatah ? sprintf('tabel laporan keuangan sudah %.1f GB, jatahnya %.1f GB', $pakai / 1024 ** 3, $jatah / 1024 ** 3) : null;
    }

    /** Build situs menghabiskan memori server kecil sampai MySQL pernah dimatikan, jadi pengisian mengalah dan dilanjutkan putaran berikutnya. */
    public function serverSibuk(?string $jugaMenunggu = null): ?string
    {
        if (microtime(true) - $this->dilihat < 3) {
            return $this->sibuk;
        }
        $proc = (string) config('services.laporan_keuangan.folder_proc', '/proc');
        $this->dilihat = microtime(true);
        $this->sibuk = null;
        $batas = (float) config('services.laporan_keuangan.sisa_ram_mb', 500);
        if (preg_match('/^MemAvailable:\s+(\d+) kB/m', (string) @file_get_contents("{$proc}/meminfo"), $m) && $m[1] / 1024 < $batas) {
            return $this->sibuk = sprintf('sisa memori %d MB, batasnya %d MB', $m[1] / 1024, $batas);
        }
        foreach (glob("{$proc}/[0-9]*/cmdline") ?: [] as $f) {
            // Cukup nama programnya dan perintah pertamanya, supaya skrip yang cuma menyebut kata itu tidak ikut terhitung.
            $perintah = implode(' ', array_slice(explode("\0", (string) @file_get_contents($f, length: 600)), 0, 4));
            if (strlen($perintah) < 400 && preg_match('/\b(vite(\.js)? build|npm (ci|install|run build)|composer(\.phar)? (install|update)|artisan (migrate|config:cache|route:cache|event:cache|view:cache|optimize))\b/', $perintah)) {
                return $this->sibuk = 'situs sedang dibangun';
            }
            if ($jugaMenunggu && strlen($perintah) < 400 && preg_match("/\b{$jugaMenunggu}/", $perintah)) {
                return $this->sibuk = 'proses data lain sedang jalan';
            }
        }

        return null;
    }

    /** Sisa disk paling kecil di antara folder aplikasi, folder sementara, dan folder data MySQL kalau terbaca dari sini. */
    private function sisaDisk(): ?float
    {
        $folder = [storage_path(), sys_get_temp_dir()];
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && in_array(config('database.connections.' . DB::getDefaultConnection() . '.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            $folder[] = (string) (DB::selectOne('select @@datadir as d')->d ?? '');
        }
        $sisa = array_filter(array_map(fn ($f) => $f === '' ? false : @disk_free_space($f), $folder), fn ($n) => $n !== false);

        return $sisa ? (float) min($sisa) : null;
    }

    /** Statistik ukuran di MySQL 8 bisa terlambat sehari, jadi dibandingkan juga dengan perkiraan dari jumlah file. */
    private function ukuranTabel(): float
    {
        $kira = (float) DB::table('fs_filings')->count() * self::BYTE_PER_FILE;
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $kira;
        }

        return max($kira, (float) DB::selectOne("select coalesce(sum(data_length + index_length), 0) as n from information_schema.tables where table_schema = database() and table_name like 'fs\\_%'")->n);
    }

    /** Alasan pengisian terakhir berhenti, untuk admin. Pelanggan cukup tahu laporannya masih dimasukkan. */
    public function sebabBerhenti(): ?string
    {
        return Cache::get(self::TANDA_PENUH);
    }

    /** @return list<string> emiten yang laporannya baru masuk di putaran ini */
    public function kodeBaru(): array
    {
        return array_map('strval', array_keys($this->kodeMasuk));
    }

    /** Kerjakan antrean sampai waktunya habis. */
    public function kerjakan(int $detik, ?string $kode = null, ?callable $kabar = null): array
    {
        $selesai = microtime(true) + $detik;
        $hitung = ['ok' => 0, 'exists' => 0, 'gagal' => 0];
        $beruntun = 0;
        $this->giliran = [];
        // Ditolak pembaca lama karena bentuk filenya belum dikenal. Pesan yang baru berbeda, jadi masing-masing hanya diulang sekali.
        DB::table('fs_fill_items')->where('status', 'gagal')->where('pesan', 'like', '%metadata not found%')->update(['status' => 'menunggu', 'percobaan' => 0, 'pesan' => null, 'updated_at' => now()]);
        while (microtime(true) < $selesai) {
            if ($sebab = $this->alasanBerhenti()) {
                if (Cache::add(self::TANDA_PENUH, $sebab, now()->addDay())) {
                    Log::warning("Pengisian laporan keuangan berhenti: {$sebab}.");
                }
                $kabar && $kabar("Berhenti: {$sebab}.");

                return $hitung + ['sisa' => $this->sisa(), 'berhenti' => $sebab];
            }
            Cache::forget(self::TANDA_PENUH);
            $item = $this->berikutnya($kode);
            if (!$item) {
                break;
            }
            try {
                $r = $this->satu($item);
            } catch (\Throwable $e) {
                $r = ['status' => 'error', 'message' => $e->getMessage()];
            }
            $berhasil = in_array($r['status'], ['ok', 'exists'], true);
            if ($r['status'] === 'ok' && isset($r['kode'])) {
                $this->kodeMasuk[$r['kode']] = true;
            }
            $hitung[$berhasil ? $r['status'] : 'gagal']++;
            DB::table('fs_fill_items')->where('id', $item->id)->update([
                'status' => $berhasil ? 'selesai' : 'gagal',
                'percobaan' => $item->percobaan + 1,
                'pesan' => mb_substr((string) ($r['message'] ?? ''), 0, 500) ?: null,
                'updated_at' => now(),
            ]);
            $kabar && $kabar(($berhasil ? "[{$r['status']}] " : '[gagal] ') . $item->nama_file . ($berhasil ? '' : ' ' . ($r['message'] ?? '')));
            $beruntun = $berhasil ? 0 : $beruntun + 1;
            if ($beruntun >= self::MAKS_GAGAL_BERUNTUN) {
                $sebab = "{$beruntun} file berturut-turut gagal, dilanjutkan putaran berikutnya";
                Cache::put(self::TANDA_PENUH, $sebab, now()->addDay());
                Log::warning("Pengisian laporan keuangan berhenti: {$sebab}.");

                return $hitung + ['sisa' => $this->sisa(), 'berhenti' => $sebab];
            }
        }

        return $hitung + ['sisa' => $this->sisa()];
    }

    /**
     * Baris antrean berikutnya: daftar isi arsip dulu, lalu laporan terbaru lebih dulu untuk semua emiten. Di periode yang sama, emiten dengan
     * kapitalisasi terbesar didahulukan. Laporan yang sudah masuk dan tinggal catatannya dikerjakan paling akhir. Satu periode diurutkan sekali, lalu dikerjakan sampai habis.
     */
    private function berikutnya(?string $kode): ?object
    {
        if (!$this->giliran) {
            $kelompok = "case sumber when 'r2' then 0 when 'drive' then 2 when 'catatan' then 3 else 1 end";
            $antre = fn () => DB::table('fs_fill_items')->where('status', 'menunggu')->when($kode, fn ($q) => $q->where(fn ($q) => $q->where('kode', $kode)->orWhere('sumber', 'r2')));
            $depan = $antre()->selectRaw("{$kelompok} as kelompok, urutan")->orderByRaw($kelompok)->orderByDesc('urutan')->first();
            if (!$depan) {
                return null;
            }
            $besar = $this->kapitalisasi();
            $this->giliran = $antre()->whereRaw("{$kelompok} = ?", [$depan->kelompok])->where('urutan', $depan->urutan)->orderBy('id')->get(['id', 'kode'])
                ->sortByDesc(fn ($b) => $besar[$b->kode] ?? 0)->pluck('id')->all();
        }

        return DB::table('fs_fill_items')->find(array_shift($this->giliran));
    }

    /** @return array<string, float> harga penutupan terakhir dikali jumlah saham, hanya untuk mengurutkan antrean */
    private function kapitalisasi(): array
    {
        if ($this->kapitalisasi === null) {
            $hari = Schema::hasTable('stock_prices') ? DB::table('stock_prices')->max('date') : null;
            $this->kapitalisasi = $hari ? DB::table('stock_prices')->where('date', $hari)->selectRaw('kode, close * listed_shares as nilai')->pluck('nilai', 'kode')
                ->mapWithKeys(fn ($n, $k) => [strtoupper(str_replace('.JK', '', (string) $k)) => (float) $n])->all() : [];
        }

        return $this->kapitalisasi;
    }

    private function satu(object $item): array
    {
        $masuk = fn (string $jalur, ?string $alamat = null, ?string $nama = null) => $this->layanan->ingestXlsx($jalur, $nama ?? $item->nama_file, null, true, $alamat, janganTimpa: true);

        if ($item->sumber === 'unggahan') {
            // Filenya sudah ada di server ini, jadi tidak disalin lagi ke fs-immutable.
            return is_file($item->kunci) ? $masuk($item->kunci, $this->jalurLokal($item->kunci)) : ['status' => 'error', 'message' => 'File sudah tidak ada di server.'];
        }
        if ($item->sumber === 'dokumen') {
            $uri = (string) DB::table('fs_source_documents')->where('id', $item->kunci)->value('storage_uri');
            if (!str_starts_with($uri, 'https://')) {
                return Storage::disk('local')->exists($uri) ? $masuk(Storage::disk('local')->path($uri)) : ['status' => 'error', 'message' => 'Salinan file tidak ada di server.'];
            }

            return $this->unduh($uri, fn ($jalur) => $masuk($jalur, $uri));
        }
        if ($item->sumber === 'drive') {
            return $this->unduh($item->kunci, fn ($jalur) => $masuk($jalur, $item->kunci));
        }

        if ($item->sumber === 'arsip') {
            return $this->dariArsip($item, $masuk);
        }
        if ($item->sumber === 'catatan') {
            $uri = (string) DB::table('fs_filings as f')->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')->where('f.id', $item->kunci)->value('d.storage_uri');

            return $this->denganFile($uri, fn (string $jalur) => $this->layanan->lengkapiCatatan((int) $item->kunci, $jalur));
        }

        return $this->daftarArsip($item->kunci);
    }

    /** File asli sebuah laporan yang sudah tersimpan, di mana pun letaknya. */
    private function denganFile(string $uri, callable $lalu): array
    {
        if (str_starts_with($uri, 'https://')) {
            return $this->unduh($uri, $lalu);
        }
        if (!str_starts_with($uri, 'r2:')) {
            return $uri !== '' && Storage::disk('local')->exists($uri) ? $lalu(Storage::disk('local')->path($uri)) : ['status' => 'error', 'message' => 'Salinan file tidak ada di server.'];
        }
        [$jalurR2, $nama] = explode('#', substr($uri, 3), 2) + [1 => ''];
        [$arsip, $isi] = $this->arsip($jalurR2);
        $letak = array_values(array_filter($isi, fn ($k) => basename((string) $k) === $nama, ARRAY_FILTER_USE_KEY))[0] ?? null;
        if (!$letak) {
            return ['status' => 'error', 'message' => 'File tidak ada lagi di arsipnya.'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fs_isi_');
        try {
            file_put_contents($tmp, $arsip->ambil($letak));

            return $lalu($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private function jalurLokal(string $jalur): ?string
    {
        $akar = rtrim(Storage::disk('local')->path(''), '/') . '/';

        return str_starts_with($jalur, $akar) ? substr($jalur, strlen($akar)) : null;
    }

    private function unduh(string $alamat, callable $lalu): array
    {
        if (!str_starts_with($alamat, 'https://drive.google.com/')) {
            return ['status' => 'error', 'message' => 'Alamat file bukan Google Drive.'];
        }
        usleep(150_000);
        $tmp = tempnam(sys_get_temp_dir(), 'fs_isi_');
        try {
            $jawab = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36'])->timeout(60)->retry(2, 1500, throw: false)->get($alamat);
            if (!$jawab->successful() || !str_starts_with($jawab->body(), 'PK')) {
                return ['status' => 'error', 'message' => 'Google Drive menjawab ' . $jawab->status() . ' tanpa file xlsx.'];
            }
            file_put_contents($tmp, $jawab->body());

            return $lalu($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Satu arsip zip dari `backup:financial-uploads-to-r2`: tiap laporan di dalamnya jadi satu baris antrean, jadi bisa diprioritaskan per emiten
     * dan yang terbaru dikerjakan dulu. Arsipnya tidak diunduh.
     */
    private function daftarArsip(string $jalurR2): array
    {
        // Di dalam arsip nama filenya nama acak dari server. Unggahan paling akhir didahulukan, supaya laporan yang direvisi yang dipakai.
        $asli = $this->namaAsli();
        $urut = $asli->keys()->flip();
        $sudah = DB::table('fs_source_documents')->where('storage_uri', 'like', 'r2:%')->pluck('storage_uri')->flip();
        $file = [];
        $lewat = 0;
        foreach (array_keys($this->arsip($jalurR2)[1]) as $nama) {
            $dasar = basename((string) $nama);
            $tampil = $asli[$dasar] ?? $dasar;
            // Nama acak yang tidak ada di riwayat unggahan server ini tetap dicoba; isinya diperiksa pembacanya. Rasio dan ringkasan dilewati.
            $laporan = preg_match(self::NAMA_LONGGAR, $tampil) || !isset($asli[$dasar]) && preg_match('/^[A-Za-z0-9_]{12,}\./', $dasar);
            if (!preg_match(self::AKHIRAN, $dasar) || !$laporan || isset($sudah["r2:{$jalurR2}#{$dasar}"])) {
                $lewat++;
                continue;
            }
            $file[] = ["{$jalurR2}#{$nama}", $tampil, $urut[$dasar] ?? -1];
        }
        usort($file, fn ($a, $b) => $b[2] <=> $a[2]);

        return ['status' => 'ok', 'message' => "{$this->catat('arsip', $file)} masuk antrean, {$lewat} dilewati"];
    }

    private function dariArsip(object $item, callable $masuk): array
    {
        [$jalurR2, $nama] = explode('#', $item->kunci, 2);
        if (preg_match(self::NAMA_LONGGAR, $item->nama_file, $m) && $this->sudahTayang(strtoupper($m[3]), (int) $m[1], strtoupper($m[2]))) {
            return ['status' => 'exists', 'message' => 'Periode ini sudah tayang.'];
        }
        [$arsip, $isi] = $this->arsip($jalurR2);
        if (!isset($isi[$nama])) {
            return ['status' => 'error', 'message' => 'File tidak ada lagi di arsipnya.'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fs_isi_');
        try {
            file_put_contents($tmp, $arsip->ambil($isi[$nama]));

            return $masuk($tmp, 'r2:' . $jalurR2 . '#' . basename($nama));
        } finally {
            @unlink($tmp);
        }
    }

    private function sudahTayang(string $kode, int $tahun, string $periode): bool
    {
        return DB::table('fs_filings as f')->where('f.kode', $kode)->where('f.fiscal_year', $tahun)->where('f.is_current_published', true)->whereNotIn('f.id', LaporanTertukar::ditahan($kode))
            ->where('f.quarter', ['I' => 'Q1', 'II' => 'Q2', 'III' => 'Q3', 'TAHUNAN' => 'FY'][$periode])
            ->whereExists(fn ($q) => $q->from('fs_filing_sheets as s')->whereColumn('s.filing_id', 'f.id')->where('s.parse_status', DynamicFinancialStatementService::PARSER))->exists();
    }

    /** @return array{0: ArsipJauh, 1: array<string, array>} daftar isinya cukup dibaca sekali per putaran */
    private function arsip(string $jalurR2): array
    {
        if (!isset($this->terbuka[$jalurR2])) {
            $arsip = new ArsipJauh(Storage::disk('s3'), $jalurR2);
            $this->terbuka[$jalurR2] = [$arsip, $arsip->isi()];
        }

        return $this->terbuka[$jalurR2];
    }

    /** @param iterable<array{0:string,1:string}> $file pasangan kunci dan nama file */
    private function catat(string $sumber, iterable $file): int
    {
        $n = 0;
        foreach (collect($file)->chunk(200) as $potong) {
            $baris = [];
            foreach ($potong as [$kunci, $nama]) {
                $cocok = preg_match($sumber === 'arsip' ? self::NAMA_LONGGAR : self::NAMA, $nama, $m);
                if (!$cocok && !in_array($sumber, ['r2', 'dokumen', 'arsip', 'catatan'], true) || strlen($kunci) > 191) {
                    continue;
                }
                $baris[] = ['sumber' => $sumber, 'kunci' => $kunci, 'nama_file' => $cocok && $sumber !== 'arsip' ? $m[0] : mb_substr($nama, 0, 255), 'kode' => $cocok ? strtoupper($m[3]) : null,
                    'urutan' => $cocok ? $m[1] * 4 + ['I' => 1, 'II' => 2, 'III' => 3, 'TAHUNAN' => 4][strtoupper($m[2])] : 0,
                    'status' => 'menunggu', 'created_at' => now(), 'updated_at' => now()];
            }
            $n += DB::table('fs_fill_items')->insertOrIgnore($baris);
        }

        return $n;
    }

    private function dariDokumen(): int
    {
        return $this->catat('dokumen', DB::table('fs_source_documents as d')->join('fs_filings as f', 'f.source_document_id', '=', 'd.id')
            ->whereExists(fn ($q) => $q->from('fs_filing_sheets as s')->whereColumn('s.filing_id', 'f.id')->where('s.parse_status', '!=', DynamicFinancialStatementService::PARSER))
            ->get(['d.id', 'd.original_filename'])->map(fn ($d) => [(string) $d->id, $d->original_filename]));
    }

    /** Laporan yang masuk sebelum catatannya ikut disimpan. */
    private function dariCatatan(): int
    {
        return $this->catat('catatan', DB::table('fs_source_documents as d')->join('fs_filings as f', 'f.source_document_id', '=', 'd.id')->where('f.is_current_published', true)
            ->whereNotExists(fn ($q) => $q->from('fs_notes as n')->whereColumn('n.filing_id', 'f.id'))
            ->get(['f.id', 'd.original_filename'])->map(fn ($d) => [(string) $d->id, $d->original_filename]));
    }

    private function dariUnggahan(): int
    {
        return $this->catat('unggahan', $this->fileUnggahan());
    }

    /** @return \Illuminate\Support\Collection<int, array{0:string,1:string}> jalur file di server ini dan nama aslinya */
    private function fileUnggahan(): \Illuminate\Support\Collection
    {
        $folder = [Storage::disk('local')->path('financial-ratios-uploads'), storage_path('app/private/financial-ratios-uploads')];
        $asli = $this->namaAsli();

        return collect($folder)->unique()->filter(fn ($d) => is_dir($d))->flatMap(fn ($d) => glob($d . '/*') ?: [])->filter(fn ($f) => preg_match(self::AKHIRAN, $f))
            ->map(fn ($f) => [$f, $asli[basename($f)] ?? basename($f)])->values();
    }

    /** Unggahan admin disimpan dengan nama acak; nama aslinya ada di riwayat unggahan server ini. */
    private function namaAsli(): \Illuminate\Support\Collection
    {
        return Schema::hasTable('financial_ratio_uploads')
            ? DB::table('financial_ratio_uploads')->whereNotNull('file_path')->orderBy('id')->pluck('filename', 'file_path')->mapWithKeys(fn ($nama, $jalur) => [basename($jalur) => $nama])
            : collect();
    }

    private function dariR2(): int
    {
        if (!config('filesystems.disks.s3.key') || !config('filesystems.disks.s3.bucket')) {
            return 0;
        }

        return $this->catat('r2', collect(Storage::disk('s3')->files('backups/financial-uploads'))->filter(fn ($f) => str_ends_with($f, '.zip'))->map(fn ($f) => [$f, basename($f)]));
    }

    private function dariDrive(): int
    {
        $folder = (string) config('services.laporan_keuangan.folder_drive');
        if ($folder === '') {
            return 0;
        }
        $keluar = popen('timeout 600 python3 -u ' . escapeshellarg(base_path('scripts/sync_gdrive_fs_xlsx.py')) . ' ' . escapeshellarg($folder) . ' --stream-list 2>/dev/null', 'r');
        $sudah = DB::table('fs_source_documents')->where('storage_uri', 'like', 'https://drive.google.com/%')->pluck('storage_uri')->flip();
        $file = [];
        while ($keluar && ($baris = fgets($keluar)) !== false) {
            $d = json_decode($baris, true);
            if (($d['type'] ?? '') === 'file' && !isset($sudah[$d['url']])) {
                $file[] = [$d['url'], $d['name']];
            }
        }
        $keluar && pclose($keluar);

        return $this->catat('drive', $file);
    }

    /** Keadaan pengisian di server ini. Cuma jumlah, tanpa angka laporan, dan tidak mengubah apa pun. */
    public function ringkas(?string $kode = null): array
    {
        $tayang = fn () => DB::table('fs_filings')->where('is_current_published', true)->when($kode, fn ($q) => $q->where('kode', $kode));
        $antrean = [];
        foreach (DB::table('fs_fill_items')->when($kode, fn ($q) => $q->where('kode', $kode))->selectRaw('sumber, status, count(*) as n')->groupBy('sumber', 'status')->orderBy('sumber')->orderBy('status')->get() as $b) {
            $antrean[$b->sumber][$b->status] = (int) $b->n;
        }
        $file = $this->fileUnggahan();

        return [
            'emiten_tayang' => $tayang()->distinct()->count('kode'),
            'laporan_tayang' => $tayang()->count(),
            'mata_uang' => $tayang()->selectRaw('currency, count(distinct kode) as n')->groupBy('currency')->orderBy('currency')->pluck('n', 'currency')->map(fn ($n) => (int) $n)->all(),
            'antrean' => $antrean,
            // Yang namanya tidak dikenali tidak ikut dimasukkan, jadi selisihnya perlu terlihat.
            'file_unggahan' => ['semua' => $file->count(), 'laporan_keuangan' => $file->filter(fn ($f) => preg_match(self::NAMA, $f[1], $m) && (!$kode || strtoupper($m[3]) === $kode))->count()],
            'terakhir_dikerjakan' => DB::table('fs_fill_items')->where('percobaan', '>', 0)->max('updated_at'),
            'berhenti' => $this->alasanBerhenti(),
        ];
    }

    /** Kapan daftar file terakhir dikumpulkan. */
    public function perluDaftarBaru(): bool
    {
        return Cache::add('laporan_keuangan_daftar_file', now()->toIso8601String(), now()->addHours(20));
    }
}
