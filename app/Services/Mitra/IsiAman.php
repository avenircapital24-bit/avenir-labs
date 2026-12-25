<?php

namespace App\Services\Mitra;

/**
 * Memeriksa isi tulisan mitra di server sebelum disimpan, dengan daftar izin.
 *
 * Yang dihasilkan editor lolos huruf demi huruf: teks, tabel, gambar, grafik SVG, catatan kaki, dan gayanya. Yang di luar daftar dilepas.
 * HTML-nya tidak dirapikan lewat parser DOM, karena parser itu menulis ulang isi yang sudah benar. Tiap tag dibaca lalu ditulis lagi
 * dari daftar izin, jadi hasilnya cuma berisi tag dan atribut yang dikenal, dan tanda < lain menjadi teks.
 */
class IsiAman
{
    private const HTML = 'a abbr address article aside b bdi bdo big blockquote br caption center cite code col colgroup dd del details dfn div dl dt em figcaption figure font footer h1 h2 h3 h4 h5 h6 header hr i img ins kbd li main mark nav ol p picture pre q s samp section small source span strike strong sub summary sup table tbody td tfoot th thead time tr tt u ul var wbr';

    /** Ditulis dengan huruf kecil semua, tulisan aslinya (misalnya linearGradient) tetap dipakai */
    private const SVG = 'svg g a defs symbol use image path rect circle ellipse line polyline polygon text tspan textpath lineargradient radialgradient stop clippath mask pattern marker filter feblend fecolormatrix fecomponenttransfer fecomposite feconvolvematrix fediffuselighting fedisplacementmap fedistantlight fedropshadow feflood fefunca fefuncb fefuncg fefuncr fegaussianblur femerge femergenode femorphology feoffset fepointlight fespecularlighting fespotlight fetile feturbulence';

    private const KOSONG = 'br col hr img source wbr';

    /** Tutupnya boleh tidak ditulis, jadi tidak ditambahkan */
    private const TUTUP_BEBAS = 'p li dt dd tr td th thead tbody tfoot colgroup';

    /** Dilepas beserta isinya, karena isinya bukan tulisan */
    private const BUANG_ISI = 'script style iframe noscript noembed noframes textarea title xmp plaintext';

    /** Selain daftar di atas, nama tag yang dibuang dari judul dan ringkasan */
    private const TAG_LAIN = 'html head body meta link base form input button select option optgroup label fieldset legend output progress meter datalist video audio track object embed param applet canvas map area template slot dialog menu marquee math frame frameset foreignobject desc metadata animate animatemotion animatetransform set';

    private const ATRIBUT = 'class style title lang dir alt width height loading decoding colspan rowspan scope span align valign border cellpadding cellspacing bgcolor color face size start reversed type value datetime open headers abbr role rel target hidden tabindex sizes';

    /** Penanda dari editor baru dan editor lama. data- lain dilepas, karena dashboard memakai data- buat tombolnya */
    private const PENANDA = 'data-avenir data-cat data-catatan data-isi data-kotak data-sumber data-tabel data-awal data-total data-belang data-garis data-jarak data-tegak data-rata data-angka data-hitung data-hasil data-list data-row';

    private const ATRIBUT_SVG = 'xmlns xmlns:xlink version viewbox preserveaspectratio x y x1 y1 x2 y2 cx cy r rx ry fx fy d points dx dy rotate textlength lengthadjust startoffset method spacing side pathlength transform fill fill-opacity fill-rule stroke stroke-width stroke-opacity stroke-linecap stroke-linejoin stroke-miterlimit stroke-dasharray stroke-dashoffset opacity font-family font-size font-style font-weight font-variant font-stretch text-anchor dominant-baseline alignment-baseline baseline-shift letter-spacing word-spacing text-decoration writing-mode direction visibility display overflow pointer-events vector-effect shape-rendering text-rendering image-rendering color-interpolation color-interpolation-filters clip-path clip-rule clippathunits mask maskunits maskcontentunits patternunits patterncontentunits patterntransform gradientunits gradienttransform spreadmethod offset stop-color stop-opacity marker-start marker-mid marker-end markerwidth markerheight markerunits refx refy orient filter filterunits primitiveunits in in2 result stddeviation mode type values operator k1 k2 k3 k4 order kernelmatrix divisor bias targetx targety edgemode preservealpha flood-color flood-opacity lighting-color surfacescale diffuseconstant specularconstant specularexponent azimuth elevation z pointsatx pointsaty pointsatz limitingconeangle scale xchannelselector ychannelselector radius basefrequency numoctaves seed stitchtiles tablevalues slope intercept amplitude exponent focusable paint-order mix-blend-mode isolation';

    /** @var array<string, array<string, int>> */
    private static array $daftar = [];

    /** Ada yang dilepas dari isi terakhir yang diperiksa */
    public bool $berubah = false;

    /** @var array<string, int> berapa tag tiap nama yang masih terbuka */
    private array $terbuka = [];

    public function bersihkan(?string $html): ?string
    {
        $this->berubah = false;
        if ($html === null || $html === '') {
            return $html;
        }
        $h = str_replace("\0", '', $html);
        $this->berubah = $h !== $html;
        $n = strlen($h);
        $hasil = '';
        $buka = []; // [nama kecil, nama asli]
        $this->terbuka = [];
        for ($i = 0; $i < $n;) {
            $l = strpos($h, '<', $i);
            if ($l === false) {
                $hasil .= substr($h, $i);
                break;
            }
            $hasil .= substr($h, $i, $l - $i);
            $i = $l;
            if (preg_match('~\G</?([a-zA-Z][^\s/>]*)~', $h, $m, 0, $i)) {
                $tutup = $h[$i + 1] === '/';
                [$atribut, $sendiri, $akhir] = $this->atribut($h, $i + strlen($m[0]), $n);
                $i = $akhir;
                if ($atribut === null) { // tagnya terpotong di ujung
                    $this->berubah = true;
                    break;
                }
                $asli = $m[1];
                $nama = strtolower($asli);
                if ($tutup) {
                    $hasil .= $this->tutup($nama, $buka);
                } elseif ($this->ada('BUANG_ISI', $nama)) {
                    $this->berubah = true;
                    $i = preg_match('~</'.preg_quote($nama, '~').'(?=[\s/>])[^>]*>~i', $h, $t, PREG_OFFSET_CAPTURE, $i) ? $t[0][1] + strlen($t[0][0]) : $n;
                } else {
                    $hasil .= $this->buka($nama, $asli, $atribut, $sendiri, $buka);
                }
            } elseif (preg_match('~\G<!--(?:>|->|.*?--!?>|.*\z)~s', $h, $m, 0, $i) || preg_match('~\G<(?:[!?]|/[^a-zA-Z])[^>]*(?:>|\z)~', $h, $m, 0, $i)) {
                $this->berubah = true; // komentar
                $i += strlen($m[0]);
            } else {
                $hasil .= '&lt;';
                $i++;
            }
        }
        foreach (array_reverse($buka) as [$nama, $asli]) {
            $hasil .= $this->ada('TUTUP_BEBAS', $nama) ? '' : "</$asli>";
        }

        return $hasil;
    }

    /** Isian tulisan mitra yang mau disimpan: isinya diperiksa, judul dan ringkasannya jadi teks biasa */
    public function tulisan(array $data): array
    {
        foreach (['title', 'excerpt', 'subtitle'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = $this->teks($data[$k]);
            }
        }
        if (isset($data['content'])) {
            $data['content'] = $this->bersihkan($data['content']);
        }

        return $data;
    }

    /** Buat isian yang ditampilkan sebagai teks biasa, misalnya ringkasan. Tanda < di tulisan biasa ("PER <10x") tetap ada. */
    public function teks(?string $s): ?string
    {
        if ($s === null || ! str_contains($s, '<')) {
            return $s;
        }
        $nama = str_replace(' ', '|', implode(' ', [self::HTML, self::SVG, self::BUANG_ISI, self::TAG_LAIN]));
        $habis = '(*COMMIT)(*F)'; // penutupnya sudah tidak ada sampai ujung, jadi tidak perlu dicari lagi dari tag berikutnya
        $pola = [
            "~<script(?=[\\s/>])[^>]*>(?:.*?</script\\s*>|$habis)~is", "~<style(?=[\\s/>])[^>]*>(?:.*?</style\\s*>|$habis)~is",
            "~<!--(?:.*?-->|$habis)~s", "~</?(?:$nama)(?=[\\s/>])[^>]*(?:>|$habis)~i",
        ];
        $sisa = 10;
        do { // potongan yang dibuang bisa menyambung potongan lain
            $lama = $s;
            $s = preg_replace($pola, '', $lama) ?? $lama;
        } while ($s !== $lama && --$sisa > 0);

        return preg_replace('~<(?=[a-zA-Z/!?])~', '< ', $s); // spasi membuat sisanya tidak pernah dibaca sebagai tag
    }

    /** Alamat yang boleh dipakai link, dan kalau $gambar, juga gambar yang disimpan langsung di dalam isi */
    public function alamat(string $v, bool $gambar = false): bool
    {
        $s = $this->baca($v);
        $s = preg_replace('~[\x00-\x20\x7f]|\xc2[\x80-\xa0\xad]|\xe2\x80[\x8b-\x8f\xa8-\xaf]|\xe2\x81\xa0|\xef\xbb\xbf~', '', $s);
        if (preg_match('~^(?:https?|mailto|tel):~i', $s)) {
            return true;
        }
        if ($gambar && preg_match('~^data:image/(?:png|jpe?g|gif|webp|avif|svg\+xml)[;,]~i', $s)) {
            return true;
        }

        return ! preg_match('~^[^/?#]*[:&\\\\]~', $s); // alamat di situs sendiri tidak punya skema
    }

    /** Nilai atribut seperti yang dibaca browser, sesudah entitasnya diuraikan */
    private function baca(string $v): string
    {
        $s = preg_replace_callback('~&#(?:x0*([0-9a-f]*)|0*([0-9]*));?~i', function ($m) {
            $angka = ($m[2] ?? '') !== '' ? $m[2] : $m[1];
            if (strlen($angka) > 7) {
                return ' ';
            }
            $k = ($m[2] ?? '') !== '' ? (int) $angka : (int) hexdec($angka);

            return $k > 0 && $k < 0x110000 ? (mb_chr($k, 'UTF-8') ?: ' ') : ' ';
        }, $v);

        return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return array{0: ?array, 1: bool, 2: int} atributnya, ditutup sendiri atau tidak, dan posisi sesudah tagnya */
    private function atribut(string $h, int $i, int $n): array
    {
        $daftar = [];
        while ($i < $n) {
            $i += strspn($h, " \t\r\n\f", $i);
            if ($i >= $n) {
                break;
            }
            if ($h[$i] === '>') {
                return [$daftar, false, $i + 1];
            }
            if ($h[$i] === '/') {
                if (($h[$i + 1] ?? '') === '>') {
                    return [$daftar, true, $i + 2];
                }
                $i++;

                continue;
            }
            $p = max(1, strcspn($h, " \t\r\n\f/>=", $i));
            $nama = substr($h, $i, $p);
            $i += $p;
            $j = $i + strspn($h, " \t\r\n\f", $i);
            $nilai = null;
            if (($h[$j] ?? '') === '=') {
                $j++;
                $j += strspn($h, " \t\r\n\f", $j);
                $k = $h[$j] ?? '';
                if ($k === '"' || $k === "'") {
                    $e = strpos($h, $k, $j + 1);
                    if ($e === false) {
                        return [null, false, $n];
                    }
                    $nilai = substr($h, $j + 1, $e - $j - 1);
                    $i = $e + 1;
                } else {
                    $p = strcspn($h, " \t\r\n\f>", $j);
                    $nilai = substr($h, $j, $p);
                    $i = $j + $p;
                }
            }
            $daftar += [strtolower($nama) => [$nama, $nilai]]; // yang ditulis dua kali, yang pertama yang dipakai
        }

        return [null, false, $n];
    }

    private function buka(string $nama, string $asli, array $atribut, bool $sendiri, array &$buka): string
    {
        $svg = $nama === 'svg' || ! empty($this->terbuka['svg']);
        if (! $this->ada($svg ? 'SVG' : 'HTML', $nama)) {
            $this->berubah = true;

            return '';
        }
        $tag = $svg ? $asli : $nama;
        $kosong = $this->ada('KOSONG', $nama) && ! $svg;
        $gambar = in_array($nama, ['img', 'image', 'source'], true);
        $isi = '';
        foreach ($atribut as $kecil => [$tulisan, $nilai]) {
            $aman = $this->nilai($nama, $kecil, $nilai, $svg, $gambar);
            if ($aman === false) {
                $this->berubah = true;
                if ($nama === 'img' && $kecil === 'src') {
                    return ''; // gambar tanpa alamat cuma kotak rusak
                }

                continue;
            }
            $isi .= ' '.($svg ? $tulisan : $kecil).($aman === null ? '' : '="'.str_replace(['"', '<', '>'], ['&quot;', '&lt;', '&gt;'], $aman).'"');
        }
        if (! $kosong && ! ($svg && $sendiri)) {
            $buka[] = [$nama, $tag];
            $this->terbuka[$nama] = ($this->terbuka[$nama] ?? 0) + 1;
        }

        return "<$tag$isi".($svg && $sendiri ? '/>' : '>');
    }

    /** @return string|null|false nilai yang ditulis, null kalau atributnya tanpa nilai, false kalau dilepas */
    private function nilai(string $tag, string $nama, ?string $v, bool $svg, bool $gambar): string|null|false
    {
        $s = (string) $v;
        if ($nama === 'style') {
            return $this->gaya($s);
        }
        if ($nama === 'class') { // kelas yang menempel di layar bisa menutupi halaman
            $kelas = $this->baca($s);
            $bersih = preg_replace('~(?<!\S)(?:\S*:)?!?-?(?:fixed|sticky|\[position:\S*)!?(?!\S)\s*~i', '', $kelas);
            if ($bersih === $kelas) {
                return $v;
            }
            $this->berubah = true;

            return str_replace('&', '&amp;', trim($bersih));
        }
        if (in_array($nama, ['href', 'xlink:href'], true)) {
            $boleh = match (true) {
                $tag === 'a' => $this->alamat($s),
                $tag === 'image' => $this->alamat($s, true),
                default => $svg && preg_match('~^#[\w.:-]+$~', $s) === 1, // use, gradien, dan pola cuma menunjuk ke dalam gambarnya sendiri
            };

            return $boleh ? $v : false;
        }
        if ($nama === 'src') {
            return $gambar && $this->alamat($s, true) ? $v : false;
        }
        if ($nama === 'srcset') {
            return $gambar && ! preg_match('~(?:^|,)\s*(?!https?:)[^\s,/?#]*[:&]~i', $s) ? $v : false;
        }
        if ($nama === 'cite') {
            return $this->alamat($s) ? $v : false;
        }
        if ($nama === 'id') {
            return preg_match('~^[A-Za-z][\w.:-]{0,120}$~', $s) ? $v : false;
        }
        if ($nama === 'name') {
            return $tag === 'a' && preg_match('~^[A-Za-z][\w.:-]{0,120}$~', $s) ? $v : false;
        }
        if (str_starts_with($nama, 'aria-')) {
            return preg_match('~^aria-[a-z]+$~', $nama) ? $v : false;
        }
        if ($nama === 'contenteditable') { // penanda nomor daftar dari editor lama
            return strtolower($s) === 'false' ? $v : false;
        }
        if ($svg && $this->ada('ATRIBUT_SVG', $nama)) {
            return preg_match('~url\s*\(~i', $this->baca($s)) && ! preg_match('~^\s*url\(\s*(?:["\']|&quot;)?#[\w.:-]+(?:["\']|&quot;)?\s*\)\s*$~i', $s) ? false : $v;
        }

        return $this->ada('ATRIBUT', $nama) || $this->ada('PENANDA', $nama) ? $v : false;
    }

    private function gaya(string $v): string|false
    {
        $s = $this->baca($v);
        if (preg_match('~[\\\\<]|/\*|&#|@import|expression\s*\(|javascript:|-moz-binding|behavior\s*:~i', $s)) {
            return false;
        }
        preg_match_all('~(?:url|image-set|image)\s*\(\s*(["\']?)(.*?)\1\s*\)~is', $s, $m);
        foreach ($m[2] as $alamat) {
            if (! $this->alamat($alamat, true)) {
                return false;
            }
        }
        $bersih = preg_replace('~position\s*:\s*(?:fixed|sticky)\s*(?:!\s*important)?\s*;?\s*~i', '', $v);
        if (preg_match('~position\s*:\s*(?:fixed|sticky|-webkit-sticky|var\s*\()~i', $this->baca($bersih))) {
            return false;
        }
        if ($bersih !== $v) {
            $this->berubah = true;
        }

        return $bersih;
    }

    private function tutup(string $nama, array &$buka): string
    {
        if (empty($this->terbuka[$nama])) {
            if ($this->ada('HTML', $nama) || $this->ada('SVG', $nama)) {
                $this->berubah = $this->berubah || ! $this->ada('KOSONG', $nama);
            }

            return '';
        }
        $hasil = '';
        do {
            [$ini, $asli] = array_pop($buka);
            $this->terbuka[$ini]--;
            $hasil .= $ini !== $nama && $this->ada('TUTUP_BEBAS', $ini) ? '' : "</$asli>";
        } while ($ini !== $nama);

        return $hasil;
    }

    private function ada(string $daftar, string $nama): bool
    {
        return isset((self::$daftar[$daftar] ??= array_flip(explode(' ', constant("self::$daftar"))))[$nama]);
    }
}
