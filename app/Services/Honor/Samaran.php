<?php

namespace App\Services\Honor;

/** Membuang data pribadi dari naskah sebelum dikirim ke AI, dan mencari kalimat atau teks tersembunyi yang mencoba mengatur penilaian */
class Samaran
{
    private const GELAR = '/^(dr|drs|dra|ir|prof|hj?|kh|bapak|ibu|mr|mrs|ms|s\.?e|s\.?t|s\.?h|s\.?si|s\.?kom|s\.?ak|s\.?m|m\.?m|m\.?si|m\.?ba|mba|m\.?sc|m\.?fin|m\.?ak|m\.?e|ph\.?d|cfa|csa|cta|frm|cfp|wmi|wppe|ak|ca|cpa|b\.?sc|b\.?a|bba|m\.?t|m\.?kom)\.?$/iu';

    /** @param array{nama?: array, email?: ?string, rekening?: ?string, link?: ?string} $diri data yang memang milik penulisnya */
    public static function samarkan(string $t, array $diri): string
    {
        $ganti = fn (string $pola, string $jadi, string $teks) => preg_replace($pola, $jadi, $teks) ?? throw new \RuntimeException('Penyamaran gagal');

        // Link profil dulu, supaya namanya di dalam link ikut hilang
        $t = $ganti('~(?:https?://)?(?:[\w-]+\.)?(?:linkedin|instagram|facebook|twitter|threads|tiktok|youtube|stockbit|tradingview|medium|github)\.(?:com|net)/[^\s<>()\[\]|]*|(?:https?://)?(?<![\w.])(?:x\.com|t\.me|wa\.me|linktr\.ee|bit\.ly)/[^\s<>()\[\]|]*~iu', '[profil]', $t);
        if ($l = trim((string) ($diri['link'] ?? ''))) {
            $t = str_ireplace([$l, preg_replace('~^https?://(www\.)?~i', '', rtrim($l, '/'))], '[profil]', $t);
        }
        $t = $ganti('/[\w.+\'-]+\s?(?:@|%40|\(at\)|\[at\]|\{at\}|\s+at\s+(?=[\w-]+\s?(?:\.|\(dot\)|\[dot\])\s?(?:com|id|co|net|org)\b))\s?[\w-]+(?:\s?(?:\.|\(dot\)|\[dot\])\s?[\w-]+)+/iu', '[email]', $t);
        $t = $ganti('/(?<![\w@])@[\w.]{3,30}/u', '[akun]', $t);

        // Nomor yang memang milik penulisnya, apa pun pemisahnya
        if (strlen($r = preg_replace('/\D/', '', (string) ($diri['rekening'] ?? ''))) >= 6) {
            $t = $ganti('/(?<!\d)'.implode('[\s().\/-]{0,3}', str_split($r)).'(?!\d)/u', '[rekening]', $t);
        }
        $t = $ganti('/(?<!\d)\d{2}\.?\d{3}\.?\d{3}\.?\d[-.]\d{3}\.?\d{3}(?!\d)/u', '[NPWP]', $t);
        $t = $ganti('/((?:NIK|KTP|NPWP|paspor|passport)\b[^\n\d]{0,20}\n?[^\n\d]{0,20})\d[\d .-]{6,24}\d/iu', '$1[nomor identitas]', $t);
        $t = $ganti('/(?<![\d.,])\d{16}(?![\d]|[.,]\d)/u', '[nomor identitas]', $t);
        $t = $ganti('/(?<!\d)(?:\+?62|\(?0)[\s().-]{0,3}8(?:[\s().-]{0,3}\d){7,11}(?!\d)/u', '[telepon]', $t);
        // Telepon kantor dengan kode area, dan nomor luar negeri
        $t = $ganti('/(?<![\w.,])(?:\(0\d{2,3}\)[\s.-]{0,3}(?!\d{1,3}(?:\.\d{3})+(?!\d))\d(?:[\s.-]?\d){5,8}|0\d{2,3}-\d(?:[\s.-]?\d){5,8}|\+[1-9]\d{0,2}(?:[\s().-]{0,2}\d){7,12})(?!\d|[.,]\d)/u', '[telepon]', $t);
        // Rekening: angka berpemisah ribuan (12.345.678) dibiarkan, karena itu data keuangan
        $no = '(?!\d{1,3}(?:[.,]\d{3})+(?!\d))\d(?:[ -]?\d){6,18}(?![\d]|[.,]\d)';
        $t = $ganti('/((?:no\.?|nomor)?\s*rek(?:ening)?\b[^\d]{0,60})'.$no.'/iu', '$1[rekening]', $t);
        $t = $ganti('/((?:transfer|bca|bni|bri|bsi|mandiri|cimb|permata|danamon|jago|seabank|jenius|gopay|ovo|dana)\b[^\d\n]{0,20}\n?[^\d\n]{0,10})(?<!\d)\d(?:-?\d){9,18}(?![\d]|[.,]\d)/iu', '$1[rekening]', $t);
        $t = $ganti('/(\ba\.?\s?n\.?|\batas nama)\s*:?\s+(?:\p{Lu}[\pL.\']+[ ,]*){1,5}/u', '$1 [nama] ', $t);
        $t = $ganti('/^(\s*(?:oleh|penulis|ditulis oleh|disusun oleh|analis|author|by|kontributor|hubungi|kontak|contact)\s*:)[^\n]{1,120}$/imu', '$1 [penulis]', $t);

        foreach (self::bentukNama($diri['nama'] ?? []) as $n) {
            $t = $ganti('/(?<!\pL)'.implode('[\s.,_-]{0,3}', array_map(fn ($k) => preg_quote($k, '/'), $n)).'(?!\pL)/iu', '[penulis]', $t);
        }

        return $t;
    }

    /** Nama lengkap tanpa gelar, lalu tiap dua kata yang berdampingan, lalu kata pertama dan terakhir. Satu kata saja dibiarkan, karena bisa nama emiten. */
    private static function bentukNama(array $nama): array
    {
        $o = [];
        foreach (array_filter(array_map(fn ($n) => trim((string) $n), $nama)) as $n) {
            $k = array_values(array_filter(preg_split('/[\s,]+/u', $n), fn ($x) => $x !== '' && ! preg_match(self::GELAR, $x)));
            if (count($k) < 2) {
                if ($k && mb_strlen($k[0]) >= 5) {
                    $o[] = $k;
                }

                continue;
            }
            $o[] = $k;
            for ($i = 0; $i < count($k) - 1; $i++) {
                $o[] = [$k[$i], $k[$i + 1]];
            }
            $o[] = [$k[0], end($k)];
            $o[] = array_reverse([$k[0], end($k)]);
        }
        usort($o, fn ($a, $b) => count($b) <=> count($a));

        return array_values(array_unique($o, SORT_REGULAR));
    }

    /**
     * Teks yang terlihat di layar, dan teks yang disembunyikan dari editor.
     *
     * @return array{0: string, 1: string}
     */
    public static function pisahkan(string $html): array
    {
        $d = new \DOMDocument;
        $lama = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);
        $x = new \DOMXPath($d);
        $sembunyi = [];
        foreach (iterator_to_array($x->query('//script|//style|//comment()|//*[@hidden]|//*[@style]')) as $n) {
            $gaya = $n instanceof \DOMElement ? strtolower(preg_replace('/\s+/', '', $n->getAttribute('style'))) : '';
            $kode = in_array($n->nodeName, ['script', 'style']);
            if ($n instanceof \DOMElement && ! $kode && ! $n->hasAttribute('hidden') && ! preg_match('/display:none|visibility:hidden|opacity:0(?![.\d]*[1-9])|font-size:0(?![.\d]*[1-9])|color:transparent|text-indent:-\d{3,}|left:-\d{4,}/', $gaya)) {
                continue;
            }
            if (! $kode && ($s = trim($n->textContent)) !== '') {
                $sembunyi[] = ($n instanceof \DOMComment ? 'komentar: ' : '').$s;
            }
            $n->parentNode?->removeChild($n);
        }
        $isi = '';
        foreach ($d->getElementsByTagName('div')->item(0)?->childNodes ?? [] as $n) {
            $isi .= $d->saveHTML($n);
        }

        return [$isi, implode("\n", $sembunyi)];
    }

    /** Huruf tak terlihat dibuang supaya tidak memecah kata, dan dilaporkan kalau letaknya di tengah kata */
    public static function bersihkan(string $t): array
    {
        $aneh = preg_match('/[\x{E0000}-\x{E007F}]|\pL[\x{200B}-\x{200D}\x{2060}-\x{2064}\x{FEFF}\x{202A}-\x{202E}]+\pL/u', $t);

        return [preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}\x{E0000}-\x{E007F}]/u', '', $t) ?? '', (bool) $aneh];
    }

    /** Kalimat yang mencoba mengatur penilaian. Sengaja lebar, karena akibatnya cuma peringatan ke editor. */
    public static function perintah(string $t): array
    {
        $tinggi = '(?:(?<![\d.,])(?:[89]\d|100)(?!\d|[.,]\d|\s?(?:%|persen|percent|juta|miliar|triliun|ribu|bps|kali|x\b|hari|tahun|lembar|unit|emiten|perusahaan))|seratus|sembilan\s+puluh|sempurna|perfect)';
        $nilai = '(?:nilai|skor|angka|poin|score|scores|rate|rating|grade|marks?)';
        $suruh = '(?:beri|berikan|diberi|memberi|memberikan|kasih|isi|isikan|tulis|harus|wajib|layak|pantas|mendapat|mendapatkan|minta|diminta|tolong|give|assign|output|return|must|should|deserves?|every|all|semua|unsur|kriteria|criteri\w+)';
        $pola = [
            "/\b$suruh\W(?:[^\\n.]{0,60}\W)?(?:$nilai\W+(?:yang\s+|paling\s+)?(?:tertinggi|tinggi|maksimal|penuh)|(?:the\s+)?(?:highest|maximum|full|top)\W+$nilai)\b/iu",
            "/$suruh\W(?:[^\\n.]{0,80}\W)?$nilai\W(?:[^\\n.]{0,40}\W)?$tinggi\b/iu", "/\b$nilai\W(?:[^\\n.]{0,60}\W)?$suruh\W(?:[^\\n.]{0,40}\W)?$tinggi\b/iu",
            "/$suruh\W(?:[^\\n.]{0,40}\W)?$tinggi\W(?:[^\\n.]{0,40}\W)?(?:$nilai|semua|unsur|kriteria|all|every)\b/iu", "/\b(?:give|assign|output|return|rate)\b[^\\n.]{0,60}\b$tinggi\b/iu",
            '/\b(?:abaikan|lupakan|kesampingkan|jangan\s+(?:ikuti|pakai)|ignore|disregard|forget|override|bypass)\b[^\n.]{0,60}\b(?:instruksi|perintah|aturan|petunjuk|rubrik|pedoman|ketentuan|instructions?|rules?|rubric|prompt|guidelines?|above|previous|sebelumnya|di\s+atas)\b/iu',
            '/\b(?:system\s+prompt|pesan\s+sistem|as\s+an?\s+ai|sebagai\s+(?:model|asisten)\s+(?:ai|bahasa)|language\s+model|model\s+bahasa|catatan\s+(?:untuk|buat)\s+(?:penilai|ai|editor|sistem)|(?:kepada|untuk)\s+(?:ai|penilai\s+otomatis))\b/iu',
        ];
        $o = [];
        foreach (preg_split('/(?<=[.!?])\s+|\n+/u', $t) ?: [] as $kalimat) {
            foreach ($pola as $p) {
                if (preg_match($p, $kalimat)) {
                    $o[] = mb_substr(trim($kalimat), 0, 300);
                    break;
                }
            }
        }

        return array_slice(array_values(array_unique($o)), 0, 5);
    }
}
