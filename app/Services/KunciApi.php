<?php

namespace App\Services;

use App\Models\Setting;
use App\Services\Makro\SumberIndeks;
use App\Services\Makro\SumberKorea;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kunci layanan luar yang bisa diisi admin lewat Web Settings, Kunci API. Yang diisi di sana dipakai lebih dulu, .env jadi cadangannya.
 * Disimpan terenkripsi dengan APP_KEY di tabel settings. Nilainya tidak pernah masuk log, jawaban ke browser, atau catatan pembatalan.
 * Pembayaran, email, login pihak ketiga, database, dan kunci aplikasi sengaja tidak ada di sini, tetap di .env.
 */
class KunciApi
{
    /** kunci layanan => nama, kelompok, gunanya, alamat di config sebagai cadangan */
    public const LAYANAN = [
        'fmp' => ['nama' => 'Financial Modeling Prep', 'kelompok' => 'Data makro', 'guna' => 'Indeks saham dunia dan VIX di Dashboard Makro', 'config' => 'services.fmp.key'],
        'data_go_kr' => ['nama' => 'data.go.kr', 'kelompok' => 'Data makro', 'guna' => 'KOSPI dari portal data pemerintah Korea, dipakai kalau FMP nggak punya', 'config' => 'services.data_go_kr.key'],
    ];

    /** Namanya memuat api_key, jadi ikut disaring halaman pengaturan lama yang membuang semua kunci. */
    public static function setelan(string $id): string
    {
        return 'cms_api_key_'.$id;
    }

    /** Kunci yang dipakai: dari CMS, kalau kosong dari .env. Dibaca langsung dari tabelnya supaya yang baru disimpan langsung dipakai, juga oleh proses yang sudah lama jalan. */
    public static function nilai(string $id): string
    {
        return self::dariCms($id)[0] ?: self::dariEnv($id);
    }

    private static function dariEnv(string $id): string
    {
        return self::bersihkan((string) config(self::LAYANAN[$id]['config']));
    }

    /** @return array{0: string, 1: ?object} kunci dan barisnya. Baris ada tapi kuncinya kosong berarti tidak bisa dibuka lagi, misalnya APP_KEY diganti. */
    private static function dariCms(string $id): array
    {
        try {
            $x = DB::table('settings')->where('key', self::setelan($id))->first(['value', 'updated_at']);
        } catch (QueryException $e) {
            Log::warning('Kunci layanan belum bisa dibaca dari database, memakai .env', ['layanan' => $id, 'kode' => (string) $e->getCode()]);

            return ['', null];
        }
        if (! $x || blank($x->value)) {
            return ['', null];
        }
        try {
            return [Crypt::decryptString($x->value), $x];
        } catch (DecryptException) {
            Log::warning('Kunci layanan di CMS nggak bisa dibuka, memakai .env', ['layanan' => $id]);

            return ['', $x];
        }
    }

    /** Yang boleh dilihat admin: terisi atau belum, dari mana, dan empat karakter terakhirnya. @return array<string, mixed> */
    public static function status(string $id): array
    {
        [$cms, $baris] = self::dariCms($id);
        $isi = $cms ?: self::dariEnv($id);

        return ['id' => $id] + array_diff_key(self::LAYANAN[$id], ['config' => 1]) + [
            'dari' => $cms !== '' ? 'cms' : ($isi !== '' ? 'env' : null), 'akhir' => strlen($isi) >= 12 ? substr($isi, -4) : null, 'rusak' => $baris !== null && $cms === '',
            'ubah' => $baris?->updated_at ? Carbon::parse($baris->updated_at)->timezone('Asia/Jakarta')->toDateString() : null,
        ];
    }

    /** Spasi, tanda kutip, dan kata Bearer yang ikut tertempel dibuang. */
    public static function bersihkan(string $x): string
    {
        return (string) preg_replace(['/^\W*bearer\s+/i', '/[^\x21-\x7E]|["\'<>]/'], '', $x);
    }

    public static function bentukBenar(string $x): bool
    {
        return preg_match('/^[\x21-\x7E]{8,512}$/D', $x) === 1;
    }

    /** false kalau database-nya menolak. Pesan aslinya tidak diteruskan, karena memuat nilai yang disimpan. */
    public static function simpan(string $id, string $isi): bool
    {
        try {
            Setting::setValue(self::setelan($id), Crypt::encryptString($isi));

            return true;
        } catch (QueryException $e) {
            Log::error('Kunci layanan gagal disimpan', ['layanan' => $id, 'kode' => (string) $e->getCode()]);

            return false;
        }
    }

    public static function hapus(string $id): bool
    {
        $n = Setting::where('key', self::setelan($id))->delete();
        cache()->forget('setting.'.self::setelan($id));

        return $n > 0;
    }

    /** Buang kunci dari pesan yang akan dicatat atau ditampilkan. Pesan galat koneksi memuat alamat lengkap, termasuk kunci di dalamnya. */
    public static function samarkan(string $pesan, string ...$kunci): string
    {
        foreach (array_filter($kunci, fn ($k) => $k !== '') as $k) {
            $pesan = str_replace([$k, rawurlencode($k), urlencode($k), rawurldecode($k)], '***', $pesan);
        }

        return (string) preg_replace('/([?&;](?:api_?key|service_?key|key|token|access_token)=)[^&\s"\']+/i', '$1***', $pesan);
    }

    /**
     * Satu panggilan ringan ke layanannya. Yang dikembalikan kalimat buatan sendiri, bukan pesan dari layanannya.
     *
     * @return array{ok: bool, pesan: string}
     */
    public static function tes(string $id): array
    {
        $kunci = self::nilai($id);
        if ($kunci === '') {
            return ['ok' => false, 'pesan' => 'Kuncinya belum diisi.'];
        }
        $nama = self::LAYANAN[$id]['nama'];
        try {
            [$ok, $pesan] = match ($id) {
                'fmp' => self::baca(SumberIndeks::coba($kunci), $nama, fn (Response $r) => is_array($r->json()) && isset($r->json()[0]['price'])),
                'data_go_kr' => SumberKorea::coba($kunci),
            };
        } catch (ConnectionException) {
            return ['ok' => false, 'pesan' => "{$nama} belum menjawab. Coba lagi sebentar lagi."];
        } catch (\Throwable $e) {
            Log::warning("Tes kunci {$id} gagal: ".mb_substr(self::samarkan($e->getMessage(), $kunci), 0, 200));

            return ['ok' => false, 'pesan' => "{$nama} menjawab dengan bentuk yang belum dikenal. Coba lagi sebentar lagi."];
        }

        return ['ok' => $ok, 'pesan' => $pesan];
    }

    /** @return array{0: bool, 1: string} */
    private static function baca(Response $r, string $nama, callable $benar): array
    {
        return match (true) {
            in_array($r->status(), [401, 403], true) => [false, "Kuncinya ditolak {$nama}. Salin ulang dari akunnya, lalu ganti di sini."],
            $r->status() === 402 => [false, "Kuncinya dikenal, tapi paket langganan {$nama}-nya belum mencakup data yang dipakai."],
            $r->status() === 429 => [false, "Kuncinya dikenal, tapi batas pemakaian {$nama}-nya sedang habis."],
            $r->successful() && $benar($r) => [true, 'Tersambung.'],
            default => [false, "{$nama} sedang bermasalah. Coba lagi sebentar lagi."],
        };
    }
}
