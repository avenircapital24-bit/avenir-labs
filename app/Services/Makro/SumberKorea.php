<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Services\KunciApi;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Penutupan KOSPI dari portal data pemerintah Korea (data.go.kr nomor 15094807), milik Financial Services Commission.
 * Lisensinya KOGL Tipe 1: boleh dipakai komersial asal sumbernya disebut, jadi tidak perlu MAKRO_IZIN. Angkanya terbit hari bursa berikutnya sesudah 13.00 waktu Korea.
 * Baru jalan bila kunci data.go.kr terisi.
 */
class SumberKorea
{
    public const NAMA = 'Financial Services Commission Korea';

    private const SERI = 'idx_ks11';

    private const BATAS = 400;

    /** Portalnya memberi dua bentuk kunci. Bentuk yang sudah disandikan dikembalikan dulu, supaya tidak tersandi dua kali. */
    private static function ambil(string $dari, string $kunci): Response
    {
        return Http::connectTimeout(5)->timeout(20)->get('https://apis.data.go.kr/1160100/GetMarketIndexInfoService_V3/getStockMarketIndex_V3', ['serviceKey' => str_contains($kunci, '%') ? rawurldecode($kunci) : $kunci, 'resultType' => 'json', 'numOfRows' => self::BATAS, 'pageNo' => 1, 'idxNm' => '코스피', 'beginBasDt' => $dari]);
    }

    /** Satu panggilan untuk tombol tes. Kunci yang ditolak kadang dijawab HTTP 200 berisi XML. @return array{0: bool, 1: string} */
    public static function coba(string $kunci): array
    {
        $r = self::ambil(gmdate('Ymd', now()->timestamp - 20 * 86400), $kunci);
        if ($r->status() === 429) {
            return [false, 'Kuncinya dikenal, tapi batas pemakaian hariannya sedang habis.'];
        }
        if ($r->serverError()) {
            return [false, 'data.go.kr sedang bermasalah. Coba lagi sebentar lagi.'];
        }
        try {
            self::baca($r->json());
        } catch (\RuntimeException) {
            return [false, 'Kuncinya ditolak data.go.kr. Cek lagi salinannya, dan pastikan layanan nomor 15094807 sudah disetujui di akunnya. Kunci baru kadang butuh waktu sampai aktif.'];
        }

        return [true, 'Tersambung.'];
    }

    public static function tarik(): int|string
    {
        $kunci = KunciApi::nilai('data_go_kr');
        if ($kunci === '') {
            return 'dilewati, kunci data.go.kr belum diisi';
        }
        $akhir = MacroSeries::where('series_key', self::SERI)->whereNotNull('value')->orderByDesc('as_of_date')->first(['as_of_date', 'source']);
        $per = $akhir ? $akhir->as_of_date->format('Y-m-d') : null;
        if ($per && str_contains((string) $akhir->source, SumberIndeks::NAMA) && ! Kesegaran::basi($per, (string) $akhir->source, now()->toDateString())) {
            return 'dilewati, KOSPI sudah terisi dari '.SumberIndeks::NAMA;
        }
        $kini = now()->timestamp;
        $dari = gmdate('Ymd', max($kini - 400 * 86400, min($per ? strtotime($per.' UTC') : 0, $kini) - 12 * 86400));
        try {
            $r = self::ambil($dari, $kunci);
            if (! $r->successful()) {
                throw new \RuntimeException('HTTP '.$r->status());
            }
            $isi = self::baca($r->json());
        } catch (\Throwable $e) {
            $pesan = mb_substr(KunciApi::samarkan($e->getMessage(), $kunci), 0, 160);
            Log::warning("Sumber makro KOSPI gagal: {$pesan}");

            return "gagal: {$pesan}";
        }
        SumberIndeks::cocokkan(self::SERI, $isi, json_decode(file_get_contents(resource_path('data-makro/internasional.json')), true, 512, JSON_THROW_ON_ERROR)['indeks']['ks11'] ?? null);

        return SumberResmi::tulisBanyak(self::SERI, $isi, self::NAMA.' (KRX, data.go.kr)');
    }

    /** @return array<string, float> tanggal => penutupan */
    public static function baca(mixed $isi): array
    {
        // Kunci yang ditolak dijawab dengan XML, jadi isinya bukan larik.
        $r = is_array($isi) ? ($isi['response'] ?? null) : null;
        if (! is_array($r) || (string) ($r['header']['resultCode'] ?? '') !== '00') {
            throw new \RuntimeException('ditolak portal, kode '.preg_replace('/[^0-9A-Z_]/', '', (string) ($r['header']['resultCode'] ?? 'TANPA_JSON')));
        }
        $baris = $r['body']['items']['item'] ?? [];
        $baris = isset($baris['basDt']) ? [$baris] : (is_array($baris) ? $baris : []);
        if ((int) ($r['body']['totalCount'] ?? 0) > self::BATAS) {
            throw new \RuntimeException('barisnya lebih banyak dari satu halaman');
        }
        $m = [];
        foreach ($baris as $x) {
            // "코스피 200" dan sejenisnya indeks lain.
            if (is_array($x) && ($x['idxNm'] ?? '') === '코스피' && preg_match('/^(\d{4})(\d{2})(\d{2})$/', (string) ($x['basDt'] ?? ''), $t) && checkdate((int) $t[2], (int) $t[3], (int) $t[1]) && is_numeric($x['clpr'] ?? null) && $x['clpr'] > 0) {
                $m["{$t[1]}-{$t[2]}-{$t[3]}"] = round((float) $x['clpr'], 2);
            }
        }
        if (! $m) {
            throw new \RuntimeException('tidak ada penutupan KOSPI yang terbaca');
        }
        ksort($m);

        return $m;
    }
}
