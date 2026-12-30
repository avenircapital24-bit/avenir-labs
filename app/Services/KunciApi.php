<?php

namespace App\Services;

use App\Models\Setting;
use App\Services\Makro\SumberIndeks;
use App\Services\Makro\SumberKorea;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Kunci layanan luar yang bisa diisi admin lewat Web Settings, Kunci API. Yang diisi di sana dipakai lebih dulu, .env jadi cadangannya.
 * Disimpan terenkripsi dengan APP_KEY di tabel settings. Nilainya tidak pernah masuk log, jawaban ke browser, atau catatan pembatalan.
 * Pembayaran, email, login pihak ketiga, database, dan kunci aplikasi sengaja tidak ada di sini, tetap di .env.
 */
class KunciApi
{
    /**
     * kunci layanan => nama, kelompok, gunanya, alamat di config sebagai cadangan.
     * env: yang sejak dulu dibaca langsung dari .env, bukan lewat config. jatah: sekali tes memakai satu panggilan berbayar atau terbatas. opsional: kunci cadangan.
     * lama: setelan lama yang belum terenkripsi, dibaca sebelum config seperti semula.
     */
    public const LAYANAN = [
        'fmp' => ['nama' => 'Financial Modeling Prep', 'kelompok' => 'Data makro', 'guna' => 'Indeks saham dunia dan VIX di Dashboard Makro', 'config' => 'services.fmp.key'],
        'data_go_kr' => ['nama' => 'data.go.kr', 'kelompok' => 'Data makro', 'guna' => 'KOSPI dari portal data pemerintah Korea, dipakai kalau FMP nggak punya', 'config' => 'services.data_go_kr.key'],
        'fred' => ['nama' => 'FRED', 'kelompok' => 'Data makro', 'guna' => 'Minyak WTI, indeks dolar, PDB, PCE, dan ritel Amerika Serikat', 'config' => 'services.fred.key'],
        'bps' => ['nama' => 'BPS WebAPI', 'kelompok' => 'Data makro', 'guna' => 'Inflasi dan neraca perdagangan', 'config' => 'services.bps.key'],
        'sectors' => ['nama' => 'Sectors', 'kelompok' => 'Data saham', 'guna' => 'Data emiten, indeks sektor, dan broker summary', 'config' => 'services.sectors.key', 'jatah' => true],
        'sectors_2' => ['nama' => 'Sectors, cadangan pertama', 'kelompok' => 'Data saham', 'guna' => 'Dipakai waktu jatah kunci sebelumnya habis', 'config' => null, 'env' => 'SECTOR_API_KEY_2', 'jatah' => true, 'opsional' => true],
        'sectors_3' => ['nama' => 'Sectors, cadangan kedua', 'kelompok' => 'Data saham', 'guna' => 'Dipakai waktu jatah kunci sebelumnya habis', 'config' => null, 'env' => 'SECTOR_API_KEY_3', 'jatah' => true, 'opsional' => true],
        'invezgo' => ['nama' => 'Invezgo', 'kelompok' => 'Data saham', 'guna' => 'Broker summary', 'config' => 'services.invezgo.api_key', 'jatah' => true],
        'rapidapi' => ['nama' => 'RapidAPI', 'kelompok' => 'Data saham', 'guna' => 'Cadangan harga saham', 'config' => 'services.rapidapi.key', 'env' => 'RAPIDAPI_KEY', 'jatah' => true, 'opsional' => true],
        'gdrive' => ['nama' => 'Google Drive', 'kelompok' => 'Data saham', 'guna' => 'Membaca file laporan keuangan dari folder Drive', 'config' => null, 'env' => 'GOOGLE_DRIVE_API_KEY', 'opsional' => true],
        'gemini' => ['nama' => 'Gemini', 'kelompok' => 'AI', 'guna' => 'Analis AI di Watchlist dan usulan nilai tulisan mitra', 'config' => 'services.gemini.api_key'],
        'datadunia' => ['nama' => 'Datadunia', 'kelompok' => 'AI', 'guna' => 'Analis AI di Watchlist, dipakai lebih dulu daripada Gemini kalau terisi', 'config' => 'services.datadunia.api_key', 'opsional' => true],
        'chatgpt' => ['nama' => 'OpenAI', 'kelompok' => 'AI', 'guna' => 'Draf riset dan isian emiten otomatis', 'config' => 'services.chatgpt.api_key', 'lama' => 'chatgpt_api_key', 'opsional' => true],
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
        $l = self::LAYANAN[$id];

        return self::bersihkan((string) ((isset($l['lama']) ? Setting::getValue($l['lama']) : null) ?: ($l['config'] ? config($l['config']) : null) ?: (isset($l['env']) ? env($l['env']) : null)));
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

        return ['id' => $id] + array_diff_key(self::LAYANAN[$id], ['config' => 1, 'env' => 1, 'lama' => 1]) + ['jatah' => false, 'opsional' => false] + [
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
            $pesan = str_replace([$k, rawurlencode($k), urlencode($k), rawurldecode($k), trim((string) json_encode($k), '"')], '***', $pesan);
        }

        return (string) preg_replace('/([?&;](?:api_?key|service_?key|key|token|access_token)=)[^&\s"\']+/i', '$1***', $pesan);
    }

    /**
     * Satu pintu untuk balasan dan galat dari layanan luar sebelum masuk log, api_sync_logs, atau layar.
     * Disamarkan dulu baru dipotong, supaya potongan kunci di ujung tidak lolos.
     *
     * @param  string|array<int, string|null>|null  $kunci  yang dipakai layanannya saat itu, termasuk cadangannya
     */
    public static function untukLog(?string $pesan, string|array|null $kunci, ?int $batas = null): ?string
    {
        if ($pesan === null) {
            return null;
        }
        $pesan = self::samarkan($pesan, ...array_map('strval', array_values((array) $kunci)));

        return $batas === null ? $pesan : mb_substr($pesan, 0, $batas);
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
                'invezgo' => self::cobaInvezgo($nama),
                default => self::cobaLain($id, $kunci, $nama),
            };
        } catch (ConnectionException) {
            return ['ok' => false, 'pesan' => "{$nama} belum menjawab. Coba lagi sebentar lagi."];
        } catch (\Throwable $e) {
            Log::warning("Tes kunci {$id} gagal: ".mb_substr(self::samarkan($e->getMessage(), $kunci), 0, 200));

            return ['ok' => false, 'pesan' => "{$nama} menjawab dengan bentuk yang belum dikenal. Coba lagi sebentar lagi."];
        }

        return ['ok' => $ok, 'pesan' => $pesan];
    }

    /**
     * Alamat yang dipakai sama dengan yang dipakai fiturnya, atau alamat daftar model yang gratis. Kuncinya lewat header kecuali FRED dan BPS yang cuma menerimanya di alamat.
     *
     * @return array{0: bool, 1: string}
     */
    private static function cobaLain(string $id, string $kunci, string $nama): array
    {
        $http = Http::connectTimeout(5)->timeout(15)->acceptJson();
        $hari = now('Asia/Jakarta')->previousWeekday()->toDateString();
        $larik = fn (Response $r) => is_array($r->json());

        return match ($id) {
            'fred' => self::baca($http->get('https://api.stlouisfed.org/fred/series/observations', ['series_id' => 'DGS10', 'api_key' => $kunci, 'file_type' => 'json', 'sort_order' => 'desc', 'limit' => 1]), $nama, fn ($r) => is_array($r->json('observations')), [400]),
            'bps' => self::cobaBps($http->get('https://webapi.bps.go.id/v1/api/list/model/data/lang/ind/domain/0000/var/2263/th/'.(now()->year - 1901).'/key/'.rawurlencode($kunci)), $nama),
            'sectors', 'sectors_2', 'sectors_3' => self::baca($http->withHeaders(['Authorization' => $kunci])->get('https://api.sectors.app/v2/index-daily/ihsg/', ['start' => $hari, 'end' => $hari]), $nama, $larik),
            'rapidapi' => self::cobaRapid($http, $kunci, $nama),
            'gdrive' => self::baca($http->withHeaders(['x-goog-api-key' => $kunci])->get('https://www.googleapis.com/drive/v3/files', ['q' => "'".config('services.laporan_keuangan.folder_drive')."' in parents", 'pageSize' => 1, 'fields' => 'files(id)']), $nama, $larik, [400]),
            'gemini' => self::baca($http->withHeaders(['x-goog-api-key' => $kunci])->get('https://generativelanguage.googleapis.com/v1beta/models', ['pageSize' => 1]), $nama, fn ($r) => is_array($r->json('models')), [400]),
            'chatgpt' => self::baca($http->withToken($kunci)->get('https://api.openai.com/v1/models'), $nama, fn ($r) => is_array($r->json('data'))),
            'datadunia' => self::baca($http->withToken($kunci)->get(rtrim((string) config('services.datadunia.api_host'), '/').'/models'), $nama, $larik),
        };
    }

    private static function cobaRapid(PendingRequest $http, string $kunci, string $nama): array
    {
        $host = config('services.rapidapi.host') ?: env('RAPIDAPI_HOST', 'yahoo-finance166.p.rapidapi.com');

        return self::baca($http->withHeaders(['x-rapidapi-key' => $kunci, 'x-rapidapi-host' => $host])->get("https://{$host}/api/stock/get-chart", ['symbol' => '^JKSE', 'interval' => '1d', 'range' => '1d']), $nama, fn ($r) => is_array($r->json()));
    }

    /** BPS menjawab HTTP 200 juga untuk kunci yang salah, bedanya di isian status. */
    private static function cobaBps(Response $r, string $nama): array
    {
        return $r->successful() && is_array($r->json()) && $r->json('status') !== 'OK'
            ? [false, "Kuncinya ditolak {$nama}. Salin ulang dari akunnya, lalu ganti di sini."]
            : self::baca($r, $nama, fn ($r) => $r->json('status') === 'OK');
    }

    /** Lewat layanannya sendiri, supaya satu panggilan ini ikut terhitung di pemakaian bulanan. */
    private static function cobaInvezgo(string $nama): array
    {
        $hari = now('Asia/Jakarta')->previousWeekday()->toDateString();
        $x = new InvezgoApiService;
        $x->fetchBrokerSummary('BBCA', $hari, $hari);

        return match ($x->getLastResponseStatus()) {
            200, 204 => [true, 'Tersambung.'],
            401, 403 => [false, "Kuncinya ditolak {$nama}. Salin ulang dari akunnya, lalu ganti di sini."],
            429 => [false, "Kuncinya dikenal, tapi batas pemakaian {$nama}-nya sedang habis."],
            default => [false, "{$nama} sedang bermasalah. Coba lagi sebentar lagi."],
        };
    }

    /**
     * @param  array<int, int>  $ditolak  kode lain yang dipakai layanannya untuk kunci yang salah
     * @return array{0: bool, 1: string}
     */
    private static function baca(Response $r, string $nama, callable $benar, array $ditolak = []): array
    {
        return match (true) {
            in_array($r->status(), [401, 403, ...$ditolak], true) => [false, "Kuncinya ditolak {$nama}. Salin ulang dari akunnya, lalu ganti di sini."],
            $r->status() === 402 => [false, "Kuncinya dikenal, tapi paket langganan {$nama}-nya belum mencakup data yang dipakai."],
            $r->status() === 429 => [false, "Kuncinya dikenal, tapi batas pemakaian {$nama}-nya sedang habis."],
            $r->successful() && $benar($r) => [true, 'Tersambung.'],
            default => [false, "{$nama} sedang bermasalah. Coba lagi sebentar lagi."],
        };
    }
}
