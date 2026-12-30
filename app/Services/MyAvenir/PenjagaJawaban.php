<?php

namespace App\Services\MyAvenir;

/**
 * Memeriksa jawaban AI kalimat demi kalimat sebelum tampil. Kalimat yang angkanya tidak ada di hasil alat, menyebut metrik yang tidak dipakai di sini, atau mengajak beli atau jual, tidak pernah sampai ke layar.
 * Yang diperiksa keberadaan angkanya (nilai, satuan, dan pembulatannya), bukan apakah angkanya dipasang ke nama yang benar. Ajakan diperiksa AjakanJawaban.
 */
class PenjagaJawaban
{
    private const KALI = ['k' => 1e3, 'ribu' => 1e3, 'thousand' => 1e3, 'm' => 1e6, 'juta' => 1e6, 'million' => 1e6, 'b' => 1e9, 'miliar' => 1e9, 'milyar' => 1e9, 'billion' => 1e9, 't' => 1e12, 'triliun' => 1e12, 'trillion' => 1e12];

    private const TOLAK_AJAKAN = 'Aku tidak memberi ajakan beli atau jual, atau target harga.';

    private const BULAN = '(?:Jan(?:uari|uary)?|Feb(?:ruari|ruary)?|Mar(?:et|ch)?|Apr(?:il)?|Mei|May|Jun[ie]?|Jul[iy]?|Agu(?:s|stus)?|Aug(?:ust)?|Sep(?:tember)?|Okt(?:ober)?|Oct(?:ober)?|Nov(?:ember)?|Des(?:ember)?|Dec(?:ember)?)';

    private const PERIODE = '(?:hari|sesi|minggu|pekan|bulan|kuartal|triwulan|semester|tahun|jam|menit|detik|days?|weeks?|months?|quarters?|years?|sessions?)';

    /** Yang dihitung di kalimatnya sendiri, bukan data: "2 hal", "3 emiten" */
    private const BENDA = '(?:hal|poin (?:penting|utama|yang)|catatan|pertanyaan|cara|bagian|emiten|kode|perusahaan|sisi|pihak|arah|kelompok|pelaku|sumber|angka|pilihan|contoh|langkah|alasan|faktor|data|panel|rata-rata(?:nya)?|besar|terbesar|teratas|nama|things|points|companies|stocks|reasons|factors)';

    /** Tidak dipakai di My Avenir, dengan atau tanpa angka */
    private const RISIKO = '(?i:c?var|value at risk|beta|alpha|sharpe|sortino|treynor|(?:max(?:imum)? )?drawdown|expected shortfall|dcf|discounted cash flow|wacc|monte carlo|metrik risiko|rasio risiko|skor risiko|risk score)';

    /** Tidak dibaca alat mana pun, kecuali memang tertulis di hasil alat */
    private const RASIO = '(?:PER|PBV|P\/E|P\/B|PEG|EV\/EBITDA|EBITDA|ROE|ROA|ROIC|DER|EPS|BVPS|NIM|NPL|LDR|CAGR|FCF|(?i:price to earnings|price to book|return on equity|return on assets|debt to equity|dividend yield))';

    /** Angkanya tidak dibaca alat mana pun. Diperiksa cuma kalau diikuti angka, dan kalau tidak tertulis di hasil alat. */
    private const TAK_DIBACA = '(?:PE|price to earnings?|price to book|dividen|yield|imbal hasil|bagi hasil|kas|utang|ekuitas|aset|kapitalisasi|market cap|pangsa pasar|karyawan|pabrik|free float|saham beredar)';

    private const ANGKA_KATA = ['nol' => 0, 'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10, 'sebelas' => 11, 'seratus' => 100, 'seribu' => 1000,
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19,
        'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90];

    /** @var list<array{float, string, bool}> nilai, jenisnya (persen, uang, kali, atau lain), dan apakah dari alat */
    private array $sah = [];

    /** @var array<int, true> tahun yang ada di data atau di pertanyaan */
    private array $tahun = [];

    /** @var list<float> selisih margin kuartal terakhir dengan kuartal lain, dalam poin */
    private array $selisih = [];

    private string $istilah = '';

    private string $sisa = '';

    private bool $ajakan = false;

    private bool $diAwal = true; // kalimat berikutnya mulai di baris baru

    private bool $telan = false; // baris yang seluruhnya dibuang tidak meninggalkan baris kosong

    public int $dibuang = 0;

    /** Teks yang angkanya boleh dipakai: hasil alat, atau tulisan pengguna. Angka dari pengguna cuma boleh diulang sebagai angka pengguna. */
    public function sahkan(string $teks, bool $alat = true): void
    {
        $teks = self::ascii($teks);
        preg_match_all('/(?<!\d)20\d\d(?!\d)|\b[1-4]Q(\d\d)\b/', $teks, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $this->tahun[isset($x[1]) ? 2000 + (int) $x[1] : (int) $x[0]] = true;
        }
        if ($alat) {
            $this->istilah .= ' '.$teks;
            preg_match_all('/"(margin_\w+)":"(-?)([\d.,]+)%"/', $teks, $g, PREG_SET_ORDER);
            foreach (array_unique(array_column($g, 1)) as $nama) {
                $v = array_map(fn ($x) => self::baca($x[3])[0] * ($x[2] ? -1 : 1), array_values(array_filter($g, fn ($x) => $x[1] === $nama)));
                $kini = array_pop($v);
                array_push($this->selisih, ...array_map(fn ($x) => abs($kini - $x), $v));
            }
        } else {
            $teks = self::kataJadiAngka($teks);
        }
        array_push($this->sah, ...array_map(fn ($x) => [$x[0], $x[1], $alat], self::angka(self::tanpaPeriode($teks))));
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
        $x = self::ascii($k);
        if (AjakanJawaban::ada($x)) {
            [$sudah, $this->ajakan] = [$this->ajakan, true];
            $k = $sudah ? null : (preg_match('/^\s/', $k) ? ' ' : '').self::TOLAK_AJAKAN;
        } elseif (mb_strlen($x) > 900 || $this->karangan($x)) { // kalimat sepanjang itu tidak bisa diperiksa dengan pasti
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

    /** Angka atau istilah yang tidak berasal dari hasil alat, atau mengaku memantau */
    private function karangan(string $k): bool
    {
        if ($this->istilahAsing($k) || preg_match('/\b(?:ku(?:pantau|awasi|kabari|ingatkan)|(?:aku|saya)\s+(?:(?:akan|bakal|sudah|udah|bisa|siap|lagi|sedang|terus|mulai|bantu|langsung)\s+)*(?:me(?:mantau|ngawasi|ngabari|ngingatkan)|pantau|awasi|kabari|kabarin|ingatkan|ingetin))/iu', $k)) {
            return true;
        }
        // Pecahan dan huruf angka khusus, lalu pecahan dan jumlah samar yang ditulis dengan kata
        if (preg_match('/[^\P{N}0-9]/u', $k) || preg_match('/\b(?:setengah|separuh|separo)(?:nya)?(?!\s+(?:tahun|hari|jam)\b)|\b(?:sepertiga|seperempat|seperlima|dua pertiga|tiga perempat)\b|\b(?:berlipat|berganda|(?:naik|tumbuh|turun) ganda|dobel|double[ds]?|triple[ds]?|twice|halved|half)\b|\ba (?:quarter|third) of\b|\b(?:belasan|puluhan|ratusan|ribuan|jutaan|miliaran|triliunan)\b/iu', $k)) {
            return true;
        }
        // Contoh perintah pantau yang dikutip bukan data
        $k = self::tanpaPeriode(self::kataJadiAngka(preg_replace('/["“][^"”]*\b(?:pantau|kabari|awasi)\b[^"”]*["”]/iu', '', $k)));
        // Tahun yang ada di datanya, atau tahun ini dan sebelahnya
        $k = preg_replace_callback('/(?<![\d.,\p{L}])(?<t>(?:19|20)\d\d)(?!\d|[.,]\d|\s?(?:%|(?:persen|kali|x|ribu|juta|miliar|triliun|[KMBT])\b))/u', function ($m) use ($k) {
            $awal = substr($k, 0, $m['t'][1]);

            return (isset($this->tahun[(int) $m['t'][0]]) || abs((int) $m['t'][0] - now()->year) <= 1) && ! preg_match('/(?:Rp|\$|harga(?:nya)?|level|support|resistance|di angka|sebesar)\s*$/iu', $awal) ? '' : $m['t'][0];
        }, $k, -1, $n, PREG_OFFSET_CAPTURE);
        if (preg_match('/\bmargin/iu', $k)) {
            $k = preg_replace_callback('/(?<![\d.,])(\d+(?:[.,]\d+)?)(?=\s+poin\b)/iu', function ($m) {
                [$n, $d] = self::baca($m[1]);

                return array_filter($this->selisih, fn ($v) => abs(round($v, $d) - $n) < 1e-6) ? '' : $m[1];
            }, $k);
        }
        if (preg_match('/\b(?:kamu|posisimu|modalmu)\b.{0,30}\b(?:untung|rugi|cuan)\b.{0,20}\d/iu', $k)) {
            return true; // hasil posisi pengguna tidak dihitung di sini
        }
        if (preg_match_all('/(?<!\p{L})('.self::TAK_DIBACA.')(?:[- ]?nya)?(?!\p{L}).{0,30}?\d/iu', $k, $m) && array_filter($m[1], fn ($x) => mb_stripos($this->istilah, $x) === false)) {
            return true;
        }
        // Angka milik pengguna boleh disebut lagi, asal jelas itu dari pengguna
        $pengguna = preg_match('/\b(?:kamu|\p{L}{3,}mu|tadi|pertanyaan)\b/iu', $k) === 1 && ! preg_match('/^\W*(?:betul|benar|ya|iya|yes|right)\b/iu', $k);

        return array_filter(self::angka($k), fn ($x) => ! $this->ada($x[0], $x[1], $x[2], $pengguna)) !== [];
    }

    /** Metrik risiko Terminal dan rasio yang tidak dibaca di sini. Boleh disebut untuk bilang tidak ada, atau untuk menjelaskan artinya. */
    private function istilahAsing(string $k): bool
    {
        $satu = '(?:'.self::RISIKO.'|'.self::RASIO.')(?:[- ]?nya)?';
        $daftar = "$satu(?:\\s*(?:,\\s*(?:dan|atau|and|or)|,|\\/|dan|atau|maupun|serta|seperti|misalnya|and|or)\\s*(?:$satu|metrik (?:risiko )?(?:lain(?:nya)?|sejenis(?:nya)?|Terminal)))*(?:\\s+(?:Terminal|lainnya))?";
        $tidak = AjakanJawaban::TIDAK;
        $k = preg_replace([
            "/$daftar(?:\\s+(?:[A-Z]{4}|memang|juga|itu|ini|masih|saat ini|sekarang|di sini|untuk emiten ini))*\\s+(?:$tidak|isn't|aren't)\\s+(?:(?:bisa|pernah|yet)\\s+)?(?:di(?:pakai|hitung|tampilkan|sediakan|baca|dukung)|ku(?:hitung|baca|pakai|punya)|tersedia|ada(?! (?:masalah|risiko|yang))|aku (?:hitung|punya|pakai)|used|available)/u",
            "/$tidak\\s+(?:(?:bisa|akan|pernah)\\s+)?(?:punya|ada|memakai|menghitung|menampilkan|menyediakan|membaca|memberi|dipakai|have|use)\\s+(?:(?:data|angka|hitungan|metrik|soal|untuk|seperti|risiko)\\s+)*$daftar/u",
        ], ' ', $k, -1, $n);
        if ($n && preg_match('/\b(?:rendah|tinggi|kecil|besar|bagus|aman|buruk|tenang)\b/iu', $k)) {
            return true; // bilang belum dihitung, tapi tetap menilai
        }
        if (! preg_match_all("/(?<![\\p{L}\\d])$satu(?![\\p{L}\\d])/u", $k, $m)) {
            return false;
        }
        // Penjelasan arti istilah: tanpa emiten, tanpa menilai
        if (preg_match('/\b(?:adalah|artinya|mengukur|menggambarkan|membandingkan|singkatan|dihitung dari|measures|means|compares)\b/iu', $k) && ! preg_match('/\b(?:rendah|tinggi|bagus|aman|murah|mahal|kecil|buruk|saat ini|sekarang)\b/iu', $k)
            && ! preg_match('/\b(?!'.self::RASIO.'\b)[A-Z]{4}\b/u', $k)) {
            return false;
        }

        return array_filter($m[0], fn ($x) => preg_match('/^'.self::RISIKO.'/u', $x) || ! str_contains($this->istilah, preg_replace('/[- ]?nya$/u', '', $x))) !== [];
    }

    /** Angka yang ditulis pengguna atau alat, dengan pembulatan yang wajar */
    public function ada(float $n, string $jenis, float $presisi, bool $pengguna = true): bool
    {
        foreach ($this->sah as [$v, $j, $alat]) {
            $beda = abs($v - $n);
            // Tepat di tengah dibulatkan ke atas: 3,5 boleh jadi 4, bukan 3
            if (($alat || $pengguna) && ($beda < $presisi * 0.999 || ($beda <= $presisi * 1.0001 && $n > $v)) && ($j === $jenis || ($n >= 50 && ! array_diff([$j, $jenis], ['uang', 'lain'])) || ($presisi < 0.5 && ! array_diff([$j, $jenis], ['kali', 'lain'])))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{float, string, float}> nilai tanpa tanda, jenis, dan setengah satuan digit terakhirnya */
    public static function angka(string $teks): array
    {
        preg_match_all('/(?<![\p{L}\d_])(?<uang>(?:Rp\.?|US\$|USD|IDR|\$)\s?-?)?(?<n>\d[\d.,]*)(?<!\.|,)(?!\d)(?:\s?(?<p>%|(?:persen|percent)\b)|\s?(?<s>[KMBT]|ribu|juta|miliar|milyar|triliun|thousand|million|billion|trillion)\b|\s?(?<x>kali|x|times)\b)?/u', $teks, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return array_map(function ($x) {
            $kali = self::KALI[mb_strtolower($x['s'] ?? '')] ?? 1;
            [$n, $d] = self::baca($x['n']);

            return [$n * $kali, $x['p'] ? 'persen' : ($x['uang'] || $kali > 1 ? 'uang' : ($x['x'] ? 'kali' : 'lain')), 0.5 * 10 ** -$d * $kali];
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

    /** Huruf lebar, spasi khusus, dan huruf tak terlihat disamakan, supaya tidak ada yang lewat karena bentuk hurufnya */
    private static function ascii(string $x): string
    {
        $x = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', fn ($m) => mb_chr(mb_ord($m[0]) - 0xFEE0), $x);

        return preg_replace(['/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{3000}]/u', '/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u'], [' ', ''], $x);
    }

    /** Tanggal, kuartal, lama waktu, nomor urut, dan jumlah benda di kalimatnya sendiri bukan angka data */
    private static function tanpaPeriode(string $k): string
    {
        [$b, $w, $h] = [self::BULAN, self::PERIODE, '(?:0?[1-9]|[12]\d|3[01])'];
        $k = preg_replace([
            "/(?<![\\d.,])$h(?:\\s*(?:-|sampai|dan)\\s*$h)?\\s+$b\\b/u", "/\\b$b\\s+$h(?![\\d.,]*\\d)/u", "/(?<![\\d.,])$h\\/\\d{1,2}\\/(?=\\d{4})/u", '/(?<!\d)(\d{4})-\d\d-\d\d(?!\d)/u',
            '/(?<![\p{L}\d.,])(?:[1-4]Q|[12]H|[369]M|12M|FY)\s?\d{2}(?:\d{2})?\b|\bQ[1-4]\b/u',
            '/\b(?:kuartal|triwulan|semester|quarter|nomor|no\.|pilihan|langkah|opsi)\s+(?:ke-?\s?)?\d{1,2}(?![\d.,]*\d)|\bke-\d{1,2}(?!\d)/iu',
            '/(?<![\d.,\p{L}])(?:\d|1[0-2])\s+'.self::BENDA.'\b/iu',
            '/^\s*\d{1,2}[.)](?=\s|$)/u',
            '/\b(?:MA|SMA|EMA|WMA)[\s-]?\(?\d{1,3}\)?(?![\d.,]*\d)|\b(?:RSI|ATR|ADX)[\s-]?\(?14\)?(?![\d.,]*\d)|\bMACD\s*\([\d,; ]+\)/u',
            '/\b(?:pukul|jam)\s+\d{1,2}[.:]\d\d\b|\b\d{1,2}[.:]\d\d\s?WI(?:B|TA|T)\b/iu',
        ], ['', '', '', '$1', '', '', '', '', '', ''], $k);
        $k = self::tanpaLamaWaktu($k);

        // Batas RSI yang umum, cuma waktu menjelaskan artinya
        return preg_match('/\bRSI\b/u', $k) && preg_match('/\b(?:biasanya|umumnya|sering|disebut|dianggap|artinya)\b/iu', $k) ? preg_replace('/\b(di (?:bawah|atas)|antara|sampai|dan)\s+(?:30|50|70)(?![\d.,]*\d|\s?%)/iu', '$1', $k) : $k;
    }

    /** "20 sesi terakhir" lama waktu. "Rp610 hari ini", "harganya 610 minggu lalu", dan "naik 45 bulan ini" bukan, angkanya tetap diperiksa. */
    private static function tanpaLamaWaktu(string $k): string
    {
        $harga = '(?:harga|level|support|resistance|laba|pendapatan|rugi|kas|utang|target|RSI)(?:\s?(?:nya|tertinggi(?:nya)?|terendah(?:nya)?|penutupan(?:nya)?|sahamnya|bersih(?:nya)?|[A-Z]{4}))*';

        return preg_replace_callback('/(?<awal>^|.)(?<![\d.,])(?<a>\d{1,3})(?:\s*(?:-|sampai|hingga|atau|dan)\s*(?<b>\d{1,3}))?[\s-](?<w>'.self::PERIODE.')(?:nya)?\b(?<ekor>\s+(?:ini|itu|lalu|kemarin|ago))?/iu', function ($m) use ($k, $harga) {
            $n = max((int) $m['a'][0], (int) ($m['b'][0] ?? 0));
            $awal = substr($k, 0, $m['a'][1]);
            $ekor = mb_strtolower(trim($m['ekor'][0] ?? ''));
            $maks = in_array($ekor, ['lalu', 'ago'], true) ? 12 : (preg_match('/^(?:hari|sesi|days?|sessions?|jam|menit|detik)$/iu', $m['w'][0]) ? 250 : 60);
            $angka = $n > $maks || in_array($ekor, ['ini', 'itu', 'kemarin'], true)
                || preg_match('/(?:Rp\.?|US\$|\$|USD|IDR)\s*$/iu', $awal)
                || preg_match('/\b'.$harga.'\s+(?:(?:\p{L}+\s+)?(?:di|ke|sekitar|kisaran|hampir|jadi|menjadi|sebesar|adalah|cuma|masih|sudah|angka)\s+)+$/iu', $awal)
                || ($n > 60 && preg_match('/\b'.$harga.'\s+$/iu', $awal));

            return $angka ? $m[0][0] : $m['awal'][0];
        }, $k, -1, $c, PREG_OFFSET_CAPTURE);
    }

    /** "dua belas triliun" menjadi "12 triliun". "satu" sendirian hampir selalu bukan angka: salah satu, satu hal. */
    private static function kataJadiAngka(string $k): string
    {
        $kata = implode('|', array_keys(self::ANGKA_KATA)).'|belas|puluh|ratus|ribu|hundred|thousand';
        $k = preg_replace('/\bse(juta|miliar|milyar|triliun)\b/iu', '1 $1', $k);

        return preg_replace_callback("/(?<![\\p{L}\\d-])(?<kata>(?:$kata)(?:[ -](?:$kata))*)(?:\\s+koma(?<koma>(?:\\s+(?:$kata))+))?(?![\\p{L}-])(?<ekor>\\s+(?:juta|miliar|milyar|triliun|million|billion|trillion|kali|persen|percent|times)\\b|\\s?%)?/iu", function ($m) {
            $x = preg_split('/[\s-]+/', mb_strtolower($m['kata']));
            $ekor = $m['ekor'] ?? '';
            $koma = preg_split('/\s+/', mb_strtolower(trim($m['koma'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            if (count($x) === 1 && ! $koma && (! isset(self::ANGKA_KATA[$x[0]]) || ($ekor === '' && in_array($x[0], ['satu', 'one'], true)))) {
                return $m[0];
            }
            [$jumlah, $kini, $akhir] = [0, 0, 0];
            foreach ($x as $w) {
                match ($w) {
                    'belas' => $kini += 10, 'puluh' => $kini += $akhir * 9, 'ratus', 'hundred' => $kini += max($akhir, 1) * 99, 'ribu', 'thousand' => [$jumlah, $kini] = [$jumlah + max($kini, 1) * 1000, 0],
                    default => $kini += $akhir = self::ANGKA_KATA[$w]
                };
            }

            return ($jumlah + $kini).($koma ? ','.implode('', array_map(fn ($w) => self::ANGKA_KATA[$w] ?? '', $koma)) : '').$ekor;
        }, $k);
    }
}
