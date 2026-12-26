<?php

namespace App\Services\Harga;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Hanya untuk Demo: harga buka, tertinggi, dan terendah yang dulu dibuat unggahan lama diganti angka bursa dari
 * salinan yang sudah ada di repo (storage/app/watchlist_history_universe.json).
 *
 * Yang disentuh hanya baris tanpa sumbu yang penutupannya sama persis dengan salinan. Penutupan yang berbeda berarti
 * harganya sudah disesuaikan split atau aksi korporasi, jadi dilewati. Kolom lain tidak berubah, dan angka lamanya
 * disimpan di tabel cadangan supaya bisa dikembalikan.
 */
class IsiKisaranDemo
{
    public const CADANGAN = 'stock_prices_kisaran_lama';

    /**
     * Alamat situsnya, atau folder yang ditulis deploy-demo.yml. Folder dan database Live selalu ditolak,
     * walau APP_URL-nya salah isi.
     */
    public static function diDemo(): bool
    {
        if (str_contains(base_path(), 'live') || str_contains((string) DB::connection()->getDatabaseName(), 'live')) {
            return false;
        }

        return parse_url((string) config('app.url'), PHP_URL_HOST) === 'demo.researchavenir.com' || base_path() === '/home/avenir/public_html';
    }

    /**
     * @return array<string, int> hitungan per alasan; `diisi` jumlah baris yang diganti (atau akan diganti)
     */
    public function jalankan(bool $tulis = true, ?string $berkas = null): array
    {
        $this->pastikanDemo();
        $berkas ??= storage_path('app/watchlist_history_universe.json');
        $uni = is_file($berkas) ? (json_decode((string) file_get_contents($berkas), true)['uni'] ?? null) : null;
        if (empty($uni['days']) || empty($uni['e'])) {
            throw new RuntimeException('Salinan data bursa tidak ditemukan atau kosong.');
        }
        if ($tulis) {
            $this->siapkanCadangan();
        }

        $n = ['diisi' => 0, 'sudah_punya_sumbu' => 0, 'sudah_sama' => 0, 'penutupan_beda' => 0, 'tidak_ada_di_salinan' => 0];
        foreach ($uni['days'] as $i => $tanggal) {
            $ganti = [];
            foreach (DB::table('stock_prices')->whereDate('date', $tanggal)->where('close', '>', 0)->orderBy('id')
                ->get(['id', 'kode', 'open', 'high', 'low', 'close']) as $r) {
                $hasil = $this->bandingkan($r, $uni['e'][$r->kode] ?? null, $i);
                if (is_string($hasil)) {
                    $n[$hasil]++;

                    continue;
                }
                $ganti[] = [$r, $hasil];
                $n['diisi']++;
            }
            if ($tulis && $ganti) {
                DB::transaction(fn () => $this->simpan($ganti, $tanggal));
            }
        }
        KisaranHarga::lupakan();

        return $n;
    }

    /** Kembalikan angka lama. Baris yang sesudahnya diunggah ulang (angkanya sudah lain) tidak disentuh. */
    public function batalkan(): int
    {
        $this->pastikanDemo();
        if (! Schema::hasTable(self::CADANGAN)) {
            return 0;
        }
        $kembali = 0;
        DB::table(self::CADANGAN)->orderBy('stock_price_id')->chunkById(1000, function ($baris) use (&$kembali) {
            DB::transaction(function () use ($baris, &$kembali) {
                $kini = DB::table('stock_prices')->whereIn('id', $baris->pluck('stock_price_id'))->get(['id', 'open', 'high', 'low'])->keyBy('id');
                foreach ($baris as $b) {
                    $r = $kini->get($b->stock_price_id);
                    if ($r && self::sama($r->open, $b->open_baru) && self::sama($r->high, $b->high_baru) && self::sama($r->low, $b->low_baru)) {
                        DB::table('stock_prices')->where('id', $b->stock_price_id)
                            ->update(['open' => $b->open_lama, 'high' => $b->high_lama, 'low' => $b->low_lama]);
                        $kembali++;
                    }
                }
                DB::table(self::CADANGAN)->whereIn('stock_price_id', $baris->pluck('stock_price_id'))->delete();
            });
        }, 'stock_price_id');
        KisaranHarga::lupakan();

        return $kembali;
    }

    /** @return string|array{open: ?float, high: float, low: float} alasan dilewati, atau angka penggantinya */
    private function bandingkan(object $r, ?array $e, int $i): string|array
    {
        [$o, $h, $l, $c] = array_map(fn ($k) => (float) ($e[$k][$i] ?? 0), ['o', 'h', 'l', 'c']);
        if (! ($c > 0 && $h > 0 && $l > 0 && $l <= $c && $c <= $h)) {
            return 'tidak_ada_di_salinan';
        }
        $c0 = (float) $r->close;
        [$o0, $h0, $l0] = [(float) $r->open, (float) $r->high, (float) $r->low];
        if ($h0 > 0 && $l0 > 0 && ! KisaranHarga::tanpaSumbu($o0 > 0 ? $o0 : $c0, $h0, $l0, $c0)) {
            return 'sudah_punya_sumbu';
        }
        if (! self::sama($c0, $c)) {
            return 'penutupan_beda';
        }
        // harga buka yang kosong di bursa tetap kosong
        $baru = ['open' => $o >= $l && $o <= $h ? $o : null, 'high' => $h, 'low' => $l];

        return self::sama($r->open, $baru['open']) && self::sama($h0, $h) && self::sama($l0, $l) ? 'sudah_sama' : $baru;
    }

    private function simpan(array $ganti, string $tanggal): void
    {
        $kini = now();
        foreach (array_chunk($ganti, 200) as $potong) {
            DB::table(self::CADANGAN)->insertOrIgnore(array_map(fn ($g) => [
                'stock_price_id' => $g[0]->id, 'kode' => $g[0]->kode, 'date' => $tanggal,
                'open_lama' => $g[0]->open, 'high_lama' => $g[0]->high, 'low_lama' => $g[0]->low,
                'open_baru' => $g[1]['open'], 'high_baru' => $g[1]['high'], 'low_baru' => $g[1]['low'], 'diisi_pada' => $kini,
            ], $potong));
        }
        foreach ($ganti as [$r, $baru]) {
            DB::table('stock_prices')->where('id', $r->id)->update($baru);
        }
    }

    private function siapkanCadangan(): void
    {
        if (Schema::hasTable(self::CADANGAN)) {
            return;
        }
        Schema::create(self::CADANGAN, function (Blueprint $t) {
            $t->unsignedBigInteger('stock_price_id')->primary();
            $t->string('kode');
            $t->date('date');
            foreach (['open_lama', 'high_lama', 'low_lama', 'open_baru', 'high_baru', 'low_baru'] as $k) {
                $t->decimal($k, 15, 2)->nullable();
            }
            $t->timestamp('diisi_pada')->nullable();
        });
    }

    private function pastikanDemo(): void
    {
        if (! self::diDemo()) {
            throw new RuntimeException('Hanya untuk Demo.');
        }
    }

    private static function sama($a, $b): bool
    {
        return ($a === null) === ($b === null) && abs((float) $a - (float) $b) < 0.005;
    }
}
