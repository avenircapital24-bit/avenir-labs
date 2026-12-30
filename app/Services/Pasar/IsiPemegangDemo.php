<?php

namespace App\Services\Pasar;

use App\Services\Harga\IsiKisaranDemo;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Pdo\Mysql;
use RuntimeException;

/**
 * Hanya untuk Demo: daftar pemegang saham (data publik KSEI dan IDX) disalin dari Live.
 *
 * Yang disentuh cuma tabel ownership_snapshots dan berkas JSON-nya. Live cuma dibaca. Yang sudah sama dilewati, jadi aman
 * dijalankan berulang, dan isi lama Demo disimpan sebelum diganti.
 */
class IsiPemegangDemo
{
    private const SNAPSHOT = 12; // sama dengan yang dibaca DeskBriefController::emitenProfileOwnership

    private const POLA_BERKAS = '#^ownership_data/ownership_data_\d+\.json$#';

    private const POLA_CADANGAN = '/^pemegang_\d{8}_\d{6}$/';

    private const SISA_DISK = 2_000_000_000;

    private ?string $folder = null;

    /** Nama berkasnya memakai nomor snapshot, jadi nomornya dipertahankan. @return array<string, int> dengan $tulis false: yang akan diganti */
    public function jalankan(bool $tulis): array
    {
        [$dari, $ke] = $this->tempat();
        $live = $this->sumber()->table('ownership_snapshots')->whereNotNull('file_path')->orderByDesc('period_date')->orderByDesc('id')->limit(self::SNAPSHOT)->get();
        $kolom = array_flip(array_intersect(Schema::getColumnListing('ownership_snapshots'), $this->sumber()->getSchemaBuilder()->getColumnListing('ownership_snapshots')));
        $n = ['snapshot' => $live->count(), 'sudah_sama' => 0, 'berkas_disalin' => 0, 'snapshot_baru' => 0, 'dilewati' => 0];
        foreach ($live as $s) {
            $berkas = (string) $s->file_path;
            $punya = DB::table('ownership_snapshots')->where('id', $s->id)->first();
            if (! preg_match(self::POLA_BERKAS, $berkas) || ! is_file("$dari/$berkas") || is_link("$dari/$berkas")
                || ($punya && (substr((string) $punya->period_date, 0, 10) !== substr((string) $s->period_date, 0, 10) || ($punya->file_path && $punya->file_path !== $berkas)))) {
                $n['dilewati']++;

                continue;
            }
            $ada = is_file("$ke/$berkas");
            $sama = $ada && hash_file('sha256', "$dari/$berkas") === hash_file('sha256', "$ke/$berkas");
            if ($sama && $punya?->file_path) {
                $n['sudah_sama']++;

                continue;
            }
            $n['berkas_disalin'] += (int) ! $sama;
            $n['snapshot_baru'] += (int) ! $punya;
            if (! $tulis) {
                continue;
            }
            $this->siapkanFolder();
            if ($ada && ! $sama) {
                $this->salin("$ke/$berkas", $this->folder.'/'.basename($berkas));
            }
            $this->catat(['id' => $s->id, 'berkas' => $berkas, 'berkas_ada' => $ada, 'baris_ada' => (bool) $punya, 'file_path' => $punya?->file_path]);
            if (! $sama) {
                $this->salin("$dari/$berkas", "$ke/$berkas");
            }
            $punya ? DB::table('ownership_snapshots')->where('id', $s->id)->update(['file_path' => $berkas])
                : DB::table('ownership_snapshots')->insert(array_intersect_key((array) $s, $kolom));
        }
        if ($n['dilewati'] === $live->count()) {
            throw new RuntimeException('tidak satu pun berkas pemegang saham di Live bisa disalin.');
        }
        if ($this->folder) {
            $this->lupakan();
        }

        return $n;
    }

    public function cadangan(): ?string
    {
        return $this->folder ? basename($this->folder) : null;
    }

    /** Isi Demo sebelum satu pengisian. @return int snapshot yang dikembalikan */
    public function kembalikan(string $nama): int
    {
        [, $ke] = $this->tempat();
        $folder = $this->akar().'/'.$nama;
        if (! preg_match(self::POLA_CADANGAN, $nama) || ! is_file("$folder/isi.jsonl")) {
            throw new RuntimeException("cadangan $nama tidak ditemukan.");
        }
        $n = 0;
        foreach (file("$folder/isi.jsonl", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $x) {
            $x = json_decode($x, true, flags: JSON_THROW_ON_ERROR);
            $simpanan = $folder.'/'.basename($x['berkas']);
            if (! $x['berkas_ada']) {
                File::delete("$ke/{$x['berkas']}");
            } elseif (is_file($simpanan)) { // tidak ada simpanannya berarti berkasnya waktu itu sudah sama
                $this->salin($simpanan, "$ke/{$x['berkas']}");
            }
            // Baris yang sudah ada cuma diubah, karena tabel lain menunjuk ke nomornya
            $baris = DB::table('ownership_snapshots')->where('id', $x['id']);
            $x['baris_ada'] ? $baris->update(['file_path' => $x['file_path']]) : $baris->delete();
            $n++;
        }
        $this->lupakan();

        return $n;
    }

    private function lupakan(): void
    {
        DB::table('master_stocks')->pluck('code')->each(fn ($k) => Cache::forget("emiten_profile_ownership_v4_$k"));
    }

    /**
     * Sambungan ke Live. Kuncinya ikut dipasang tiap kali tersambung, termasuk sesudah terputus: MySQL menolak perintah menulis,
     * dan perintah baca yang ditinggal prosesnya berhenti sendiri dalam satu menit.
     */
    private function sumber(): Connection
    {
        if (! config('database.connections.isi_demo_sumber')) {
            $db = (string) config('services.market_sync.source_db');
            $asal = config('database.connections.'.config('services.market_sync.source_connection'));
            if ($db === '' || $db === DB::connection()->getDatabaseName()) {
                throw new RuntimeException('database sumbernya sama dengan Demo.');
            }
            config(['database.connections.isi_demo_sumber' => [
                'url' => null, 'database' => $db,
                'options' => [Mysql::ATTR_INIT_COMMAND => 'SET SESSION transaction_read_only=1, SESSION max_execution_time=60000'] + ($asal['options'] ?? []),
            ] + $asal]);
        }

        return DB::connection('isi_demo_sumber');
    }

    /** Folder berkas Live dan Demo. Ditolak di luar Demo, atau kalau keduanya folder yang sama. @return array{string, string} */
    private function tempat(): array
    {
        if (! IsiKisaranDemo::diDemo()) {
            throw new RuntimeException('hanya untuk Demo.');
        }
        $dari = realpath(config('services.market_sync.source_storage').'/public');
        $ke = realpath((config('services.market_sync.target_storage') ?: storage_path('app')).'/public');
        if (! $dari || ! $ke) {
            throw new RuntimeException('folder berkas Live atau Demo tidak terbaca.');
        }
        // Folder ownership_data bisa berupa tautan, jadi ujungnya ikut dibandingkan
        $ujung = fn ($f) => (realpath("$f/ownership_data") ?: "$f/ownership_data").'/';
        foreach ([["$dari/", "$ke/"], [$ujung($dari), $ujung($ke)]] as [$a, $b]) {
            if (str_starts_with($a, $b) || str_starts_with($b, $a)) {
                throw new RuntimeException('folder tujuannya folder Live.');
            }
        }

        return [$dari, $ke];
    }

    private function catat(array $x): void
    {
        $baris = json_encode($x, JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents("{$this->folder}/isi.jsonl", $baris, FILE_APPEND) !== strlen($baris)) {
            throw new RuntimeException('cadangan isi lama gagal ditulis.');
        }
    }

    private function siapkanFolder(): void
    {
        if ($this->folder) {
            return;
        }
        $f = $this->akar().'/pemegang_'.now()->format('Ymd_His');
        File::ensureDirectoryExists($f, 0750);
        if (disk_free_space($f) < self::SISA_DISK) {
            throw new RuntimeException('sisa disk kurang dari 2 GB.');
        }
        $this->folder = $f;
    }

    private function akar(): string
    {
        return rtrim((string) config('services.market_sync.backup_dir'), '/');
    }

    private function salin(string $dari, string $ke): void
    {
        File::ensureDirectoryExists(dirname($ke));
        if (! copy($dari, "$ke.baru") || hash_file('sha256', $dari) !== hash_file('sha256', "$ke.baru") || ! chmod("$ke.baru", 0664) || ! rename("$ke.baru", $ke)) {
            File::delete("$ke.baru");
            throw new RuntimeException('berkas '.basename($ke).' gagal disalin.');
        }
    }
}
