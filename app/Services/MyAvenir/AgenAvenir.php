<?php

namespace App\Services\MyAvenir;

use App\Models\MyAvenir\Tesis;
use Illuminate\Support\Arr;

/**
 * Agent untuk akun yang boleh membaca data Avenir. Jawabannya aturan tetap di file ini, dan angkanya cuma dari DataAvenir. Dipakai untuk membuat misi,
 * dan untuk menjawab waktu AI (OtakAi) tidak bisa dipakai.
 * Emiten contoh DEMO dan cara kerja misinya diteruskan ke AgenContoh.
 */
class AgenAvenir extends AgenContoh
{
    protected const BATAS_LAIN = ' Bisa juga batas angka makro, misalnya "USD/IDR di atas 18.500", atau "big money jual bersih" dan "ada riset baru".';

    public function __construct(DataContoh $contoh, private DataAvenir $asli, private KodeEmiten $pembaca, private DataMakro $makro, private DataRiset $riset, private AlatPasar $pasar)
    {
        parent::__construct($contoh);
    }

    /** Membuat misi mengubah isi ruang kerja, jadi tidak pernah diserahkan ke AI. Emiten contoh DEMO juga tetap di aturan. */
    public static function perluAturan(string $isi): bool
    {
        $syarat = '(?:kalau|kalo|klo|kl|jika|bila|saat(?! ini)|ketika|pas|begitu|setiap|tiap|waktu)';

        return preg_match('/\bDEMO\b/', $isi) === 1 || self::hentikan($isi) || self::mintaKabar($isi)
            || preg_match('/\b'.self::PANTAU.'\b.*\b'.$syarat.'\b/isu', $isi) === 1 || preg_match('/\b'.$syarat.'\b.*(?:\d|\b(?:naik|turun|tembus|jatuh|bersih|terbit|rilis|keluar)\b).*\b'.self::PANTAU.'\b/isu', $isi) === 1
            || preg_match('/^\W*(?:(?:tolong|coba|bantu|dong|mau|minta|aku|saya|gue|bisa|boleh|pasang|set|setel|bikin|buat|kasih)(?:in|kan)?\s+)*(?:di)?(?:pantau|awasi|alert|alarm|notif|pengingat|reminder)(?:in|kan|ikasi)?\b/iu', $isi) === 1
            || preg_match('/\b(?:bikin|buat|tambah|pasang|set|setel|ubah|ganti|lanjut|mulai|jalan)(?:in|kan)?\b(?!.*\bvisi\b).{0,30}\b(?:misi|pemantauan|alert|alarm|notif\p{L}*|pengingat|reminder)\b/iu', $isi) === 1
            || preg_match('/\b(?:pantau|awasi|alert|alarm|notif|reminder|pengingat)(?:in|kan)?\b.*\b(?:di|ke|sampai|tembus|sentuh)\s*(?:rp\.?\s*)?\d(?!Q)/isu', $isi) === 1;
    }

    private const PANTAU = '(?:(?:di)?pantau(?:in|kan)?|(?:di)?awasi(?:n)?|(?:di)?ingat(?:kan|in)|(?:di)?kabar(?:i|in|kan)|alert|alarm|notif(?:ikasi)?(?:in|kan)?|reminder|pengingat)';

    /** "kasih tau harga SIDO" cuma bertanya. Jadi permintaan pantau kalau ada kejadian yang ditunggu. */
    private static function mintaKabar(string $isi): bool
    {
        [$tahu, $syarat] = ['\b(?:(?:di)?beri ?tahu(?:kan)?|kasih ?(?:tahu|tau)|kabar|infoin|info)\b', '\b(?:kalau|kalo|klo|kl|jika|bila|saat(?! ini)|ketika|pas|begitu)\b'];
        $kejadian = '(?:\d|\b(?:naik|turun|tembus|menembus|jatuh|bersih|terbit|rilis|keluar|di bawah|di atas|menipis|berubah)\b)';

        return ! preg_match('/\b(?:apa|apakah|gimana|bagaimana|kenapa|mengapa|berapa|siapa|dampak\p{L}*|pengaruh\p{L}*|efek\p{L}*|kondisi|keadaan|nasib|artinya)\b/iu', $isi)
            && preg_match("/$tahu.*$syarat.*$kejadian|$syarat.*$kejadian.*$tahu/isu", $isi) === 1;
    }

    /** Menghentikan misi cuma lewat tombolnya */
    private static function hentikan(string $isi): bool
    {
        return preg_match('/\b(?:stop|setop|berhenti|hentikan|hentiin|batal(?:kan|in)?|hapus(?:kan|in)?|matikan|matiin|jeda|udahan|(?:jangan|nggak usah|ga usah|gak usah|tidak usah)(?=(?:\s+(?:lagi|di))?\s+(?:di)?(?:pantau|awasi|kabari|kirim|ingat)))\b.{0,30}\b(?:misi(?:nya)?|(?:di)?pantau(?:in|kan)?|memantau|mantau|pemantauan|awasi|alert(?:nya)?|alarm|notif\p{L}*|pengingat|reminder)\b/iu', $isi) === 1;
    }

    /** @param  ?string  $layar  emiten yang sedang dibuka, dipakai kalau pesannya tidak menyebut kode */
    public function jawab(RuangKerja $r, string $isi, ?string $layar = null): void
    {
        if (self::hentikan($isi)) {
            $r->pesan('pengguna', $isi);
            $r->pesan('agen', 'Misi tidak kuhentikan lewat percakapan, supaya tidak ada yang mati karena salah baca. Buka bagian Misi, lalu tekan Hentikan di misinya.');

            return;
        }
        ['kode' => $kode, 'lain' => $lain, 'asing' => $asing, 'biasa' => $biasa, 'sisa' => $t] = $this->pembaca->baca($isi);
        if (! $kode && ! preg_match('/\bDEMO\b/', $isi) && ! preg_match('/\b'.self::PANTAU.'\b/iu', $isi) && ! self::mintaKabar($isi) && ($h = $this->pasar->dariKalimat($isi))) {
            $r->pesan('pengguna', $isi);
            $r->pesan('agen', ...$h);

            return;
        }
        if (! $kode && ($asing || $biasa)) {
            $this->tanyaEmiten($r, $isi, $asing, $biasa);

            return;
        }
        $kecil = mb_strtolower($isi);
        if (! preg_match('/\bDEMO\b/', $isi) && ! preg_match('/\b'.self::PANTAU.'\b/iu', $isi) && ! self::mintaKabar($isi) && ! preg_match('/\b(simulasi|bagaimana kalau|gimana kalau|kalau bahan|(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b)/u', $kecil) && $this->soalMakro($r, $isi, $kecil, $kode)) {
            return;
        }
        $kode ??= $layar;
        if ($kode === null || $kode === DataContoh::KODE || preg_match('/\bDEMO\b/', $isi)) {
            parent::jawab($r, $isi);

            return;
        }

        $r->pesan('pengguna', $isi);
        // $t tidak lagi memuat kodenya, supaya emiten LABA atau DATA tidak terbaca sebagai pertanyaan
        $ada = fn (string $pola) => preg_match("/\b($pola)/u", $t) === 1;
        $satu = $lain ? "Aku baru bisa satu emiten sekali jawab, jadi ini $kode dulu. " : ($asing ? "Aku tidak menemukan $asing di daftar Avenir, jadi ini $kode saja. " : '');

        // "asing jual berapa" bertanya soal data, "sebaiknya jual?" minta ajakan
        $soalFlow = $ada('flow|smart money|big money|bandar|broker|asing|ritel|net (buy|sell|beli|jual)') && ! $ada('sebaiknya|harus|layak|boleh|rekomendasi|cuan');
        if ($ada('(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b') && ! $ada('harga jual|penjualan') && ! $soalFlow) {
            $r->pesan('agen', 'Aku tidak memberi ajakan beli atau jual. Yang bisa kubantu: menunjukkan data dan sumbernya, dan memantau hal yang bisa membatalkan tesismu.');
        } elseif (preg_match('/\b'.self::PANTAU.'\b|\bmisi\b/iu', $t) === 1 || self::mintaKabar($isi)) {
            $this->usulkanMisi($r, $isi, $t, $kode, $satu);
        } elseif ($ada('simulasi|bagaimana kalau|gimana kalau|kalau bahan|valas|eksposur')) {
            $r->pesan('agen', "Rincian bahan baku dan eksposur mata uang $kode belum ada di data yang tersambung, jadi dampaknya belum bisa kuhitung.");
        } elseif ($ada('pemegang|kepemilikan|ownership|pemilik|pengendali|free float')) {
            $this->kirim($r, $satu, $this->pemegang($kode), 'kepemilikan');
        } elseif ($soalFlow || $ada('akumulasi|distribusi')) {
            $this->kirim($r, $satu, $this->arus($kode), 'flow');
        } elseif ($ada('riset|artikel|berita')) {
            $this->kirim($r, $satu, $this->tulisan($r, $kode, $ada('berita')), 'riset');
        } elseif ($ada('teknikal|harga|rsi|macd|support|resistance|grafik')) {
            $this->kirim($r, $satu, $this->harga($kode), 'teknikal');
        } elseif ($ada('margin|laba|keuangan|fundamental|pendapatan|laporan')) {
            $this->kirim($r, $satu, $this->laporan($kode), 'fundamental');
        } elseif ($ada('tesis')) {
            $x = Tesis::milik($r->user)->with('riwayat')->where('kode', $kode)->first();
            $r->pesan('agen', $x ? "Tesis $kode ada di versi {$x->versi}: ".$x->riwayat->first()->isi['ringkas'] : "Kamu belum punya tesis $kode. Mulai dari satu misi, nanti tesisnya ikut dibuat dan bisa kamu tulis ulang.");
        } elseif ($ada('ringkas|rangkum|cek|lihat|bagaimana|gimana|kartu|kondisi|info|data') || preg_match('/^\W*$/u', $t)) {
            $k = $this->kartu($kode);
            $r->pesan('agen', $satu.($k['baris'] ? "Ini $kode menurut data terakhir yang ada." : "$kode belum bisa kuringkas. {$k['catatan']}"), $k['baris'] ? $k : null);
        } else {
            $r->pesan('agen', 'Aku masih menjawab dari aturan tetap, jadi baru mengerti beberapa hal: menyaring saham, meringkas satu emiten, membaca laporan keuangan, teknikal, pemegang saham, flow, atau risetnya, membaca angka makro, dan memantau margin, harga, flow, angka makro, atau riset baru.', ['jenis' => 'saran', 'isi' => $this->asli->saran($kode)]);
        }
    }

    /** Emitennya tidak jelas atau tidak ada di daftar. Dikatakan apa adanya, tidak diganti dengan emiten yang sedang terbuka. */
    private function tanyaEmiten(RuangKerja $r, string $isi, ?string $asing, ?string $biasa): void
    {
        $r->pesan('pengguna', $isi);
        if ($biasa) {
            $r->pesan('agen', "Maksudmu emiten $biasa? Tulis kodenya dengan huruf besar, supaya tidak kubaca sebagai kata biasa.",
                ['jenis' => 'saran', 'isi' => [preg_replace('/\b'.$biasa.'\b/iu', $biasa, $isi)]]);

            return;
        }
        $mirip = array_slice($this->asli->cari($asing) ?: $this->asli->mirip($asing), 0, 4);
        $r->pesan('agen', (mb_strlen($asing) === 4 ? 'Aku tidak menemukan emiten '.mb_strtoupper($asing).' di daftar Avenir. Coba cek lagi kodenya.' : "Aku tidak yakin emiten mana maksud \"$asing\". Tulis kode empat hurufnya, misalnya SIDO.")
            .($mirip ? ' Yang mirip: '.implode(', ', array_map(fn ($x) => "{$x['kode']} ({$x['nama']})", $mirip)).'.' : ''),
            $mirip ? ['jenis' => 'saran', 'isi' => array_map(fn ($x) => preg_replace('/\b'.preg_quote($asing, '/').'\b/iu', $x['kode'], $isi), $mirip)] : null);
    }

    /** Harga, laporan, teknikal, dan kepemilikan dalam satu kartu. Tiap baris membawa tanggal dan sumbernya, yang tidak ada disebut sekali di catatannya. */
    private function kartu(string $kode): array
    {
        $d = $this->asli->emiten($kode);
        [$h, $f, $t, $o] = [$d['harga'], $d['fundamental'], $d['teknikal'], $d['kepemilikan']];
        $q = $f['kosong'] ? null : $f['kuartal'][count($f['kuartal']) - 1];
        $o1 = $o['pemegang'][0] ?? null;
        $asal = fn (array $x) => $x['kosong'] ? null : $x['sumber'].', '.$x['per'];
        $persen = fn (?float $x) => $x === null ? null : DataContoh::angka($x).'%';

        $baris = [
            ['Harga penutupan', isset($h['harga']) ? DataContoh::angka($h['harga'], 0).($h['ubah'] === null ? '' : ' ('.($h['ubah'] > 0 ? '+' : '').DataContoh::angka($h['ubah'], 2).'%)') : null, $asal($h), 'teknikal'],
            ['RSI 14', isset($t['ukuran']['rsi14']) ? DataContoh::angka($t['ukuran']['rsi14']['v']) : null, $asal($t), 'teknikal'],
            ['Pendapatan', self::uang($q['pendapatan'] ?? null, $f['satuan'] ?? ''), $asal($f), 'fundamental'],
            ['Laba bersih', self::uang($q['laba_bersih'] ?? null, $f['satuan'] ?? ''), $asal($f), 'fundamental'],
            ['Margin kotor', $persen($q['margin_kotor'] ?? null), $asal($f), 'fundamental'],
            ['Pemegang terbesar', $o1 ? $o1['nama'].' '.DataContoh::angka($o1['persen'], 2).'%' : null, $asal($o), 'kepemilikan'],
        ];
        // Bagian yang kosong seluruhnya disebut namanya, bukan tiap angkanya
        $hilang = array_filter(['harga harian' => $h, 'laporan keuangan' => $f, 'daftar pemegang saham' => $o], fn ($x) => $x['kosong']);
        $sebagian = array_map(fn ($b) => $b[3] === 'fundamental' ? mb_strtolower($b[0]).' '.$q['periode'] : $b[0], array_filter($baris, fn ($b) => $b[1] === null && ! $d[$b[3]]['kosong']));

        return ['jenis' => 'kartu', 'kode' => $kode, 'judul' => "$kode, {$d['nama']}", 'baris' => array_values(array_filter($baris, fn ($b) => $b[1] !== null)),
            'catatan' => self::yangTidakAda([...array_keys(array_filter($hilang, fn ($x) => ! isset($x['gagal']))), ...$sebagian], array_keys(array_filter($hilang, fn ($x) => isset($x['gagal']))))];
    }

    /** Yang gagal dibaca disebut terpisah, karena datanya mungkin ada */
    private static function yangTidakAda(array $kosong, array $gagal): ?string
    {
        $daftar = fn (array $x) => Arr::join($x, ', ', count($x) > 2 ? ', dan ' : ' dan ');

        return trim(($kosong ? "Belum ada di data Avenir: {$daftar($kosong)}." : '').($gagal ? " Gagal dibaca: {$daftar($gagal)}. Coba tanya lagi sebentar lagi." : '')) ?: null;
    }

    /** Pertanyaan soal angka makro. $kode terisi kalau pesannya menyebut emiten. */
    private function soalMakro(RuangKerja $r, string $isi, string $t, ?string $kode): bool
    {
        $id = DataMakro::disebut($t);
        if ($kode) {
            // Arus asing per emiten itu bagian Flow, dan rupiah bisa cuma satuan harganya
            $id = array_diff($id, ['flow', ...(preg_match('/kurs|idr/', $t) ? [] : ['idr'])]);
        }
        $umum = preg_match('/\b(makro|ekonomi (indonesia|global|dunia|sekarang))\b/u', $t) === 1;
        $lain = preg_match('/\b(inflasi|suku bunga|pengangguran|pdb|cpi|pce|payroll|sbn|ust|treasury|dxy|dolar index|indeks dolar|kurs (euro?|yen|jpy|yuan|cny|sgd|dolar (singapura|australia))|brent|vix|kredit perbankan|penjualan eceran)\b/u', $t) === 1;
        if (! $id && ! $umum && ! $lain) {
            return false;
        }
        $r->pesan('pengguna', $isi);
        if (! $id && ! $umum) {
            $r->pesan('agen', 'Angka itu belum kubaca dari sini. Coba lihat di Dashboard Makro. Yang bisa kubaca: '.implode(', ', array_map(fn ($x) => $this->makro->satu($x)['nama'], DataMakro::RINGKAS)).', dan beberapa lainnya.');

            return true;
        }
        $ekor = $kode ? " Pengaruhnya ke $kode tidak kuhitung." : '';
        if (count($id) !== 1) {
            $semua = array_map($this->makro->satu(...), array_values($id ?: DataMakro::RINGKAS));
            $nama = fn (bool $gagal) => array_column(array_filter($semua, fn ($x) => $x['kosong'] && $x['gagal'] === $gagal), 'nama');
            $baris = array_map(fn ($x) => [$x['nama'], $x['teks'], "{$x['sumber']}, {$x['per']}", "makro:{$x['id']}"], array_values(array_filter($semua, fn ($x) => ! $x['kosong'])));
            $catatan = self::yangTidakAda($nama(false), $nama(true));
            $r->pesan('agen', ($baris ? 'Ini angka makro terakhir yang ada.' : $catatan).$ekor, $baris ? ['jenis' => 'kartu', 'kode' => null, 'judul' => 'Makro', 'baris' => $baris, 'catatan' => $catatan] : null);

            return true;
        }
        $x = $this->makro->satu($i = array_values($id)[0]);
        $r->pesan('agen', $x['kosong'] ? "{$x['nama']}. {$x['kosong']}" : "{$x['nama']} {$x['teks']} {$x['per']}".($x['lalu'] ? ", sebelumnya {$x['lalu']['teks']} ({$x['lalu']['per']})" : '').'.'.$ekor,
            $x['kosong'] ? null : ['jenis' => 'sumber', 'kode' => null, 'panel' => "makro:$i", 'sumber' => $x['sumber'], 'per' => $x['per']]);

        return true;
    }

    protected function batasLain(string &$t, string $kode, RuangKerja $r): array
    {
        // "turun ke 340" dibaca sebagai batas bawah, dan rencananya tetap harus disetujui
        $angka = '(?=(?:rp\.?\s*)?\d[\d.,]*(?![\d.,]|\s*(?:%|persen|poin)))';
        $t = preg_replace(["/\b(?:turun|jatuh|anjlok|merosot)(?:nya)?\s+(?:(?:sampai|hingga)\s+(?:(?:ke|di)\s+)?|(?:ke|di)\s+)$angka/u", "/\b(?:naik(?:nya)?\s+(?:(?:sampai|hingga)\s+(?:(?:ke|di)\s+)?|(?:ke|di)\s+)|(?:tembus|menembus)\s+(?:ke\s+)?)$angka/u"], ['di bawah ', 'di atas '], $t);
        $p = DataMakro::batas($t);
        if ($kode === DataContoh::KODE) {
            return $p; // emiten contoh tidak punya flow dan riset
        }
        // Yang sudah terbit sekarang dicatat, supaya cuma tulisan sesudahnya yang dianggap baru
        $t = preg_replace('/\b(?:ada\s+)?(?:riset|artikel)(?:nya)?(?:\s+(?:atau|dan|riset|artikel|avenir|soal|tentang|emiten|ini|yang|baru|terbaru|terbit|keluar|tayang|rilis|lagi))*\b/u', ' ', $t, -1, $ada);
        if ($ada) {
            $p[] = ['jenis' => 'riset_baru', 'nilai' => null, 'sejak' => now()->toDateString(), 'ada' => array_column($this->riset->untuk($r->user, $kode)['isi'], 'id')];
        }
        $t = preg_replace_callback('/\b(?:(?<n>big money|smart money|bandar)|(?<ri>(?:broker )?ritel)|(?<as>(?:broker )?(?:institusi )?asing))(?:\s+(?:mulai|sudah|jadi|berbalik|net|lagi))*\s+(?:(?<beli>beli|buy|akumulasi|masuk)|jual|sell|distribusi|keluar)\b(?:\s+bersih)?+(?!\s*(?:di\s?atas|lebih dari|di\s?bawah|kurang dari|sampai|rp|\d))/u', function ($m) use (&$p) {
            $p[] = ['jenis' => ($m['beli'] ?? '') !== '' ? 'flow_beli' : 'flow_jual', 'nilai' => null, 'seri' => $m['n'] !== '' ? 'n' : ($m['ri'] !== '' ? 'ri' : 'as')];

            return ' ';
        }, $t);

        return $p;
    }

    protected function belumTerbaca(string $t): ?string
    {
        if (preg_match('/\b(flow|big money|smart money|bandar|(?<!penjualan )ritel|asing|broker|akumulasi|distribusi)(nya)?\b/u', $t) && ! preg_match('/\barus asing (di\s?atas|di\s?bawah)/u', $t)) {
            return 'Batas flow-nya belum bisa kubaca, jadi misinya belum kubuat. Tulis pelaku dan arahnya saja, misalnya "big money jual bersih", "asing beli bersih", atau "ritel jual bersih". Batas nilainya belum bisa kupantau.';
        }
        if (DataMakro::menyebut($t)) {
            return 'Batas angka makronya belum bisa kubaca, jadi misinya belum kubuat. Tulis nama angkanya, arahnya, dan nilainya, misalnya "BI Rate di atas 6" atau "USD/IDR di atas 18.500". Nama yang bisa dipakai ada di panel Makro.';
        }

        return parent::belumTerbaca($t);
    }

    protected function cocok(array $p, string $kode, RuangKerja $r): array|string|null
    {
        if ($p['jenis'] === 'riset_baru') {
            $d = $this->riset->untuk($r->user, $kode);
            $baru = array_values(array_filter($d['isi'], fn ($x) => $x['terbit'] >= $p['sejak'] && ! in_array($x['id'], $p['ada'], true)));
            if (isset($d['gagal'])) {
                return "$kode. {$d['kosong']}";
            }

            return $baru ? [(count($baru) > 1 ? count($baru).' tulisan baru, yang terakhir: ' : "{$baru[0]['jenis']} baru soal ")."$kode, \"{$baru[0]['judul']}\"", ['kunci' => $baru[0]['id'], 'per' => $baru[0]['tanggal'] ? "terbit {$baru[0]['tanggal']}" : 'tanggal kosong'] + $d, 'riset'] : null;
        }
        if (str_starts_with($p['jenis'], 'flow_')) {
            $d = $this->asli->flow($kode);
            if ($d['kosong']) {
                return "$kode. {$d['kosong']}";
            }
            $x = $d['sesi'][$p['seri']];

            return $x !== null && ($p['jenis'] === 'flow_beli' ? $x > 0 : $x < 0) ? [DataAvenir::PELAKU[$p['seri']]." $kode ".self::bersih($x), $d, 'flow'] : null;
        }
        if (isset($p['seri'])) {
            $x = $this->makro->satu($p['seri']);
            if ($x['kosong']) {
                return "{$x['nama']}. {$x['kosong']}";
            }
            $kena = $p['jenis'] === 'makro_bawah' ? $x['nilai'] < $p['nilai'] : $x['nilai'] > $p['nilai'];

            return $kena ? ["{$x['nama']} {$x['teks']}. Batasmu: ".DataMakro::kalimatBatas($p), $x, "makro:{$p['seri']}"] : null;
        }
        if ($kode === DataContoh::KODE) {
            return parent::cocok($p, $kode, $r);
        }
        if ($p['jenis'] === 'margin_turun') {
            $x = $this->margin($kode);
            if (is_string($x)) {
                return $x;
            }
            [$d, $kini, $lalu] = $x;

            return $kini['margin_kotor'] < $lalu['margin_kotor'] ? ["Margin kotor $kode {$kini['periode']} ".DataContoh::angka($kini['margin_kotor']).'%, turun dari '.DataContoh::angka($lalu['margin_kotor'])."% di {$lalu['periode']}", $d, 'fundamental'] : null;
        }
        $d = $this->asli->harga($kode);
        if ($d['kosong']) {
            return "$kode. {$d['kosong']}";
        }
        $kena = $p['jenis'] === 'harga_bawah' ? $d['harga'] < $p['nilai'] : $d['harga'] > $p['nilai'];

        return $kena ? ["Harga penutupan $kode ".DataContoh::angka($d['harga'], 0).', '.($p['jenis'] === 'harga_bawah' ? 'di bawah' : 'di atas').' batasmu '.DataContoh::angka($p['nilai'], 0), $d, 'teknikal'] : null;
    }

    /** @return array{array, array, array}|string data, kuartal terakhir, kuartal yang sama tahun lalu; atau sebabnya belum bisa dibandingkan */
    private function margin(string $kode): array|string
    {
        $d = $this->asli->fundamental($kode);
        if ($d['kosong']) {
            return "$kode. {$d['kosong']}";
        }
        $kini = $d['kuartal'][count($d['kuartal']) - 1];
        $lalu = collect($d['kuartal'])->first(fn ($x) => $x['q'] === $kini['q'] && $x['tahun'] === $kini['tahun'] - 1);
        $kurang = $kini['margin_kotor'] === null ? $kini['periode'] : (($lalu['margin_kotor'] ?? null) === null ? $kini['q'].'Q'.substr((string) ($kini['tahun'] - 1), -2) : null);

        return $kurang ? "margin kotor $kode $kurang belum ada di data Avenir." : [$d, $kini, $lalu];
    }

    /** @return array{string, array} kalimat dan data asalnya */
    private function laporan(string $kode): array
    {
        $d = $this->asli->fundamental($kode);
        if ($d['kosong']) {
            return [$d['kosong'], $d];
        }
        $q = $d['kuartal'][count($d['kuartal']) - 1];
        $isi = fn (string $n, ?string $v) => "$n ".($v ?? 'belum ada di data');
        $m = $this->margin($kode);
        $banding = is_string($m) ? 'Margin kotornya belum bisa dibandingkan dengan tahun lalu: '.$m
            : 'Margin kotornya '.DataContoh::angka($m[1]['margin_kotor']).'%, '.(($x = $m[1]['margin_kotor'] <=> $m[2]['margin_kotor']) ? ($x > 0 ? 'naik' : 'turun').' dari ' : 'sama dengan ').DataContoh::angka($m[2]['margin_kotor'])."% di {$m[2]['periode']}.";

        return ["$kode {$q['periode']}: ".$isi('pendapatan', self::uang($q['pendapatan'], $d['satuan'])).', '.$isi('laba bersih', self::uang($q['laba_bersih'], $d['satuan'])).". $banding", $d];
    }

    private function harga(string $kode): array
    {
        $d = $this->asli->teknikal($kode);
        if ($d['kosong']) {
            return [$d['kosong'], $d];
        }
        $a = fn (float $x) => DataContoh::angka($x, 0);
        $u = $d['ukuran'];
        $s = "Harga penutupan $kode ".$a($d['harga']);
        if (isset($u['ma20'])) {
            $x = $d['harga'] <=> $u['ma20']['v'];
            $s .= ', '.($x ? ($x > 0 ? 'di atas' : 'di bawah') : 'sama dengan').' rata-rata 20 sesi ('.$a($u['ma20']['v']).')';
        }
        $s .= '. '.($d['tanpa_indikator'] ? "Indikatornya tidak dihitung: {$d['tanpa_indikator']}." : 'RSI 14 di '.DataContoh::angka($u['rsi14']['v']).', support terdekat menurut hitungan '.$a($d['level']['S1']['v']).'.');

        return [$s.($d['catatan'] ? ' '.$d['catatan'] : ''), $d];
    }

    /** Net tiga pelaku di sesi terakhir dari semua pasar, sama dengan hitungan Flow Terminal. Bacaan Smart Money-nya dihitung di layar, jadi tidak diulang di sini. */
    private function arus(string $kode): array
    {
        $d = $this->asli->flow($kode);
        if ($d['kosong']) {
            return [$d['kosong'], $d];
        }
        $s = $d['sesi'];

        return ["Flow $kode ".DataAvenir::tanggal($d['tanggal']).", semua pasar termasuk nego: big money {$this->bersih($s['n'])}".($s['broker'] ? " ({$s['broker']} broker)" : '')
            .", broker asing {$this->bersih($s['as'])}, broker ritel {$this->bersih($s['ri'])}. Bacaan Smart Money dan daftar brokernya ada di bagian Flow.", $d];
    }

    /** Judul dan tanggalnya saja. Isi tulisannya tidak diringkas di sini, supaya hak aksesnya tetap diperiksa di halamannya. */
    private function tulisan(RuangKerja $r, string $kode, bool $berita): array
    {
        $d = $this->riset->untuk($r->user, $kode);
        $ekor = $berita ? ' Berita dari luar Avenir belum tersambung ke sini.' : '';
        if ($d['kosong']) {
            return [$d['kosong'].$ekor, $d];
        }
        $n = array_count_values(array_column($d['isi'], 'jenis'));
        $x = $d['isi'][0];

        return ['Avenir sudah menerbitkan '.implode(' dan ', array_map(fn ($j) => ($n[$j] >= DataRiset::MAKS ? 'sedikitnya ' : '').$n[$j].' '.mb_strtolower($j), array_keys($n)))." soal $kode. Yang terbaru \"{$x['judul']}\"".($x['tanggal'] ? " ({$x['tanggal']})" : '').', dari '.$x['penulis'].'. Daftarnya ada di bagian Riset.'.$ekor, $d];
    }

    public static function bersih(?float $x): string
    {
        if ($x === null) {
            return 'tidak ada transaksi';
        }
        if ($x == 0) {
            return 'seimbang';
        }
        [$b, $h] = collect([[1e12, 'T'], [1e9, 'B'], [1e6, 'M'], [1e3, 'K']])->first(fn ($t) => abs($x) >= $t[0]) ?? [1, ''];

        return ($x > 0 ? 'beli' : 'jual').' bersih Rp'.trim(DataContoh::angka(abs($x) / $b, 2)." $h");
    }

    /** Rupiah penuh jadi Rp12,5 B atau Rp1,2 T */
    public static function rupiah(float $x): string
    {
        [$b, $h] = collect([[1e12, ' T'], [1e9, ' B'], [1e6, ' M'], [1e3, ' K']])->first(fn ($t) => abs($x) >= $t[0]) ?? [1, ''];

        return ($x < 0 ? '-' : '').'Rp'.DataContoh::angka(abs($x) / $b, abs($x) / $b >= 100 ? 0 : 2).$h;
    }

    private function pemegang(string $kode): array
    {
        $d = $this->asli->kepemilikan($kode);
        if ($d['kosong']) {
            return [$d['kosong'], $d];
        }

        return ["Pemegang saham $kode yang tercatat {$d['per']}, dari yang terbesar: ".implode(', ', array_map(fn ($x) => $x['nama'].' '.DataContoh::angka($x['persen'], 2).'%', array_slice($d['pemegang'], 0, 3))).'. Sisanya yang tidak tercatat di daftar itu '.DataContoh::angka($d['sisa'], 2).'%, dan itu bukan angka free float.'.($d['catatan'] ? " {$d['catatan']}" : ''), $d];
    }

    private function kirim(RuangKerja $r, string $awal, array $x, string $panel): void
    {
        $r->pesan('agen', $awal.($x[1]['kosong'] ? "{$x[1]['kode']}. " : '').$x[0], $x[1]['kosong'] ? null : $this->sumber($x[1], $panel));
    }

    /** Rp B dan US$ M jadi singkatan yang pas: Rp1,03 T, US$250 M */
    public static function uang(?float $x, string $satuan): ?string
    {
        if ($x === null) {
            return null;
        }
        [$mata, $kecil, $besar] = $satuan === 'US$ M' ? ['US$', 'M', 'B'] : ['Rp', 'B', 'T'];

        return ($x < 0 ? '-' : '').$mata.(abs($x) >= 1000 ? DataContoh::angka(abs($x) / 1000, 2)." $besar" : DataContoh::angka(abs($x))." $kecil");
    }
}
