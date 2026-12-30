<?php

namespace App\Services\MyAvenir;

/**
 * Memeriksa jawaban AI kalimat demi kalimat sebelum tampil. Kalimat yang angkanya tidak ada di hasil alat, atau yang mengajak beli atau jual, tidak pernah sampai ke layar.
 * Yang diperiksa keberadaan angkanya (nilai, satuan, dan pembulatannya), bukan apakah angkanya dipasang ke nama yang benar.
 */
class PenjagaJawaban
{
    private const KALI = ['k' => 1e3, 'ribu' => 1e3, 'm' => 1e6, 'juta' => 1e6, 'b' => 1e9, 'miliar' => 1e9, 'milyar' => 1e9, 't' => 1e12, 'triliun' => 1e12];

    private const TOLAK_AJAKAN = 'Aku tidak memberi ajakan beli atau jual, atau target harga.';

    /** @var list<array{float, string}> nilai dan jenisnya: persen, uang, atau lain */
    private array $sah = [];

    private string $sisa = '';

    private bool $ajakan = false;

    private bool $diAwal = true; // kalimat berikutnya mulai di baris baru

    private bool $telan = false; // baris yang seluruhnya dibuang tidak meninggalkan baris kosong

    public int $dibuang = 0;

    /** Teks yang angkanya boleh dipakai: hasil alat dan tulisan pengguna sendiri */
    public function sahkan(string $teks): void
    {
        array_push($this->sah, ...array_map(fn ($x) => [$x[0], $x[1]], self::angka($teks)));
        preg_match_all('/\b[1-4]Q(\d\d)\b/', $teks, $m);
        array_push($this->sah, ...array_map(fn ($t) => [2000.0 + (int) $t, 'lain'], $m[1]));
    }

    public function ulang(): void
    {
        $this->sisa = '';
        [$this->diAwal, $this->telan] = [true, false];
    }

    /** Potongan jawaban masuk, kalimat yang sudah utuh dan lolos keluar */
    public function alirkan(string $x): string
    {
        $this->sisa .= $x;
        $o = '';
        while (preg_match('/^.*?(?:[.!?](?=\s)|\n)/su', $this->sisa, $m) && $m[0] !== '') {
            $o .= $this->saring($m[0]);
            $this->sisa = substr($this->sisa, strlen($m[0]));
        }

        return $o;
    }

    /** Kalimat terakhir. Yang terpotong karena jatah panjangnya habis tidak ditampilkan. */
    public function akhiri(bool $utuh = true): string
    {
        [$x, $this->sisa] = [$this->sisa, ''];

        return $utuh ? $this->saring($x) : '';
    }

    private function saring(string $k): string
    {
        $k = preg_replace(['/\[([^\]]*)\]\([^)]*\)/u', '~(?:https?://|www\.)\S+~iu', '/\*\*|__|`/u', '/^(\s*)#{1,6}\s+/u', '/^(\s*)[*•]\s+/u', '/\s+[—–]\s+/u'], ['$1', '', '', '$1', '$1- ', ', '], $k);
        if (trim($k) === '') {
            [$telan, $this->telan, $this->diAwal] = [$this->telan && $k === "\n", false, $this->diAwal || str_contains($k, "\n")];

            return $telan ? '' : $k;
        }
        if (self::mengajak($k)) {
            [$sudah, $this->ajakan] = [$this->ajakan, true];
            $k = $sudah ? null : (preg_match('/^\s/', $k) ? ' ' : '').self::TOLAK_AJAKAN;
        } elseif (array_filter(self::angka($k), fn ($x) => ! $this->ada(...$x))) {
            $this->dibuang++;
            $k = null;
        }
        if ($k === null) {
            $this->telan = $this->diAwal;

            return '';
        }
        $this->diAwal = $this->telan = false;

        return $k;
    }

    /** Angka yang ditulis pengguna atau alat, dengan pembulatan yang wajar */
    public function ada(float $n, string $jenis, float $presisi): bool
    {
        // Bilangan kecil tanpa satuan: "dua hal", "3 emiten", nomor daftar
        if ($jenis === 'lain' && $n <= 12 && $n == floor($n)) {
            return true;
        }
        if ($jenis === 'lain' && $presisi === 0.5 && abs($n - now()->year) <= 1) {
            return true;
        }
        foreach ($this->sah as [$v, $j]) {
            if (abs($v - $n) <= $presisi * 1.0001 && ($j === $jenis || ($j !== 'persen' && $jenis !== 'persen'))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{float, string, float}> nilai tanpa tanda, jenis, dan setengah satuan digit terakhirnya */
    public static function angka(string $teks): array
    {
        preg_match_all('/(?<![\p{L}\d])(?<uang>(?:Rp|US\$|USD|IDR)\s?-?)?(?<n>\d[\d.,]*)(?<!\.|,)(?!\d)(?:\s?(?<p>%|persen\b)|\s?(?<s>[KMBT]|ribu|juta|miliar|milyar|triliun)\b)?/u', $teks, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return array_map(function ($x) {
            $kali = self::KALI[mb_strtolower($x['s'] ?? '')] ?? 1;
            [$n, $d] = self::baca($x['n']);

            return [$n * $kali, $x['p'] ? 'persen' : ($x['uang'] || $kali > 1 ? 'uang' : 'lain'), 0.5 * 10 ** -$d * $kali];
        }, $m);
    }

    /** 1.234,5 cara Indonesia, dan 12.5 kalau modelnya menulis desimal dengan titik. @return array{float, int} nilai dan banyak desimalnya */
    private static function baca(string $x): array
    {
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $x) || ! str_contains($x, '.')) {
            $x = str_replace(',', '.', str_replace('.', '', $x));
        } elseif (str_contains($x, ',')) {
            $x = str_replace(',', '', $x);
        }

        return [(float) $x, strlen(explode('.', $x)[1] ?? '')];
    }

    private static function mengajak(string $k): bool
    {
        if (preg_match('/\b(tidak|nggak|enggak|bukan|belum)\b/iu', $k)) {
            return false;
        }
        $aksi = '(?:di|mem|men|meng)?(?:beli|jual|akumulasi|koleksi|cicil|serok|buy|sell|hold|lepas|tahan|masuk)(?:kan)?';

        return preg_match("/\b(?:sebaiknya|saran(?:ku| saya)?|rekomendasi(?:ku| saya)?|layak|waktunya|saatnya|waktu yang tepat|saat yang tepat|lebih baik|pertimbangkan|silakan|mending(?:an)?|ayo|cocok untuk)\b[^.\n]{0,60}\b$aksi\b/iu", $k) === 1
            || preg_match('/^[\s\-]*(?:beli|jual|akumulasi|serok|buy|sell|hold)\b(?! bersih)/iu', $k) === 1
            || preg_match('/\b(?:target harga|harga target|target price|take profit|cut loss|stop loss)\b/iu', $k) === 1;
    }
}
