<?php

namespace App\Services\MyAvenir;

use App\Models\MyAvenir\Tesis;

/**
 * Agent untuk akun yang boleh membaca data Avenir. Jawabannya tetap aturan di file ini, bukan AI, dan angkanya cuma dari DataAvenir.
 * Emiten contoh DEMO dan cara kerja misinya diteruskan ke AgenContoh.
 */
class AgenAvenir extends AgenContoh
{
    protected const BATAS_LAIN = ' Bisa juga batas angka makro, misalnya "USD/IDR di atas 18.500".';

    public function __construct(DataContoh $contoh, private DataAvenir $asli, private DataMakro $makro)
    {
        parent::__construct($contoh);
    }

    /** @param  ?string  $layar  emiten yang sedang dibuka, dipakai kalau pesannya tidak menyebut kode */
    public function jawab(RuangKerja $r, string $isi, ?string $layar = null): void
    {
        [$kode, $asing, $lain] = $this->kode($isi);
        if ($asing) {
            $r->pesan('pengguna', $isi);
            $r->pesan('agen', "Aku tidak menemukan emiten $asing di daftar Avenir. Coba cek lagi kodenya.");

            return;
        }
        $kecil = mb_strtolower($isi);
        if (! preg_match('/\bDEMO\b/', $isi) && ! preg_match('/\b(pantau|kabari|awasi|ingatkan|beri tahu|simulasi|bagaimana kalau|gimana kalau|kalau bahan|(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b)/u', $kecil) && $this->soalMakro($r, $isi, $kecil, $kode)) {
            return;
        }
        $kode ??= $layar;
        if ($kode === null || $kode === DataContoh::KODE || preg_match('/\bDEMO\b/', $isi)) {
            parent::jawab($r, $isi);

            return;
        }

        $r->pesan('pengguna', $isi);
        // Kodenya dibuang dulu, supaya emiten LABA atau DATA tidak terbaca sebagai pertanyaan
        $t = trim(mb_strtolower(preg_replace("/\b$kode\b/", '', $isi)));
        $ada = fn (string $pola) => preg_match("/\b($pola)/u", $t) === 1;
        $satu = $lain ? "Aku baru bisa satu emiten sekali jawab, jadi ini $kode dulu. " : '';

        if ($ada('(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b') && ! $ada('harga jual|penjualan')) {
            $r->pesan('agen', 'Aku tidak memberi ajakan beli atau jual. Yang bisa kubantu: menunjukkan data dan sumbernya, dan memantau hal yang bisa membatalkan tesismu.');
        } elseif ($ada('pantau|kabari|awasi|ingatkan|beri tahu')) {
            $this->usulkanMisi($r, $isi, $t, $kode);
        } elseif ($ada('simulasi|bagaimana kalau|gimana kalau|kalau bahan|valas|eksposur')) {
            $r->pesan('agen', "Rincian bahan baku dan eksposur mata uang $kode belum ada di data yang tersambung, jadi dampaknya belum bisa kuhitung.");
        } elseif ($ada('flow|arus asing|smart money|broker|bandar|riset|artikel|berita')) {
            $r->pesan('agen', 'Flow dan riset belum disambungkan ke sini. Yang sudah: harga, laporan keuangan, teknikal, kepemilikan, dan angka makro.');
        } elseif ($ada('pemegang|kepemilikan|ownership|pemilik|pengendali|free float')) {
            $this->kirim($r, $satu, $this->pemegang($kode), 'kepemilikan');
        } elseif ($ada('teknikal|harga|rsi|macd|support|resistance|grafik')) {
            $this->kirim($r, $satu, $this->harga($kode), 'teknikal');
        } elseif ($ada('margin|laba|keuangan|fundamental|pendapatan|laporan')) {
            $this->kirim($r, $satu, $this->laporan($kode), 'fundamental');
        } elseif ($ada('tesis')) {
            $x = Tesis::milik($r->user)->with('riwayat')->where('kode', $kode)->first();
            $r->pesan('agen', $x ? "Tesis $kode ada di versi {$x->versi}: ".$x->riwayat->first()->isi['ringkas'] : "Kamu belum punya tesis $kode. Mulai dari satu misi, nanti tesisnya ikut dibuat dan bisa kamu tulis ulang.");
        } elseif ($ada('ringkas|rangkum|cek|lihat|bagaimana|gimana|kartu|kondisi|info|data') || preg_match('/^\W*('.strtolower($kode).')?\W*$/u', $t)) {
            $r->pesan('agen', $satu."Ini $kode menurut data terakhir yang ada.", $this->kartu($kode));
        } else {
            $r->pesan('agen', 'Aku masih menjawab dari aturan tetap, jadi baru mengerti beberapa hal: meringkas satu emiten, membaca laporan keuangan, teknikal, atau pemegang sahamnya, membaca angka makro, dan memantau margin, harga, atau angka makro.', ['jenis' => 'saran', 'isi' => $this->asli->saran($kode)]);
        }
    }

    /** Harga, laporan, teknikal, dan kepemilikan dalam satu kartu. Tiap baris membawa tanggal dan sumbernya, yang kosong ditulis kosong. */
    private function kartu(string $kode): array
    {
        $d = $this->asli->emiten($kode);
        [$h, $f, $t, $o] = [$d['harga'], $d['fundamental'], $d['teknikal'], $d['kepemilikan']];
        $q = $f['kosong'] ? null : $f['kuartal'][count($f['kuartal']) - 1];
        $o1 = $o['pemegang'][0] ?? null;
        $asal = fn (array $x) => $x['kosong'] ? null : $x['sumber'].', '.$x['per'];
        $persen = fn (?float $x) => $x === null ? null : DataContoh::angka($x).'%';

        return ['jenis' => 'kartu', 'kode' => $kode, 'judul' => "$kode, {$d['nama']}", 'baris' => [
            ['Harga penutupan', isset($h['harga']) ? DataContoh::angka($h['harga'], 0).($h['ubah'] === null ? '' : ' ('.($h['ubah'] > 0 ? '+' : '').DataContoh::angka($h['ubah'], 2).'%)') : null, $asal($h), 'teknikal'],
            ['RSI 14', isset($t['ukuran']['rsi14']) ? DataContoh::angka($t['ukuran']['rsi14']['v']) : null, $asal($t), 'teknikal'],
            ['Pendapatan', self::uang($q['pendapatan'] ?? null, $f['satuan'] ?? ''), $asal($f), 'fundamental'],
            ['Laba bersih', self::uang($q['laba_bersih'] ?? null, $f['satuan'] ?? ''), $asal($f), 'fundamental'],
            ['Margin kotor', $persen($q['margin_kotor'] ?? null), $asal($f), 'fundamental'],
            ['Pemegang terbesar', $o1 ? $o1['nama'].' '.DataContoh::angka($o1['persen'], 2).'%' : null, $asal($o), 'kepemilikan'],
        ]];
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
        $lain = preg_match('/\b(inflasi|suku bunga|pengangguran|pdb|cpi|pce|payroll|sbn|ust|treasury|dxy|dolar index|vix|kredit perbankan|penjualan eceran)\b/u', $t) === 1;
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
            $r->pesan('agen', 'Ini angka makro terakhir yang ada.'.$ekor, ['jenis' => 'kartu', 'kode' => null, 'judul' => 'Makro', 'baris' => array_map(function ($i) {
                $x = $this->makro->satu($i);

                return [$x['nama'], $x['teks'], $x['kosong'] ? null : "{$x['sumber']}, {$x['per']}", "makro:$i"];
            }, array_values($id ?: DataMakro::RINGKAS))]);

            return true;
        }
        $x = $this->makro->satu($i = array_values($id)[0]);
        $r->pesan('agen', $x['kosong'] ? "{$x['nama']}. {$x['kosong']}" : "{$x['nama']} {$x['teks']} {$x['per']}".($x['lalu'] ? ", sebelumnya {$x['lalu']['teks']} ({$x['lalu']['per']})" : '').'.'.$ekor,
            $x['kosong'] ? null : ['jenis' => 'sumber', 'kode' => null, 'panel' => "makro:$i", 'sumber' => $x['sumber'], 'per' => $x['per']]);

        return true;
    }

    protected function batasLain(string &$t): array
    {
        return DataMakro::batas($t);
    }

    protected function cocok(array $p, string $kode): array|string|null
    {
        if (isset($p['seri'])) {
            $x = $this->makro->satu($p['seri']);
            if ($x['kosong']) {
                return "{$x['nama']}. {$x['kosong']}";
            }
            $kena = $p['jenis'] === 'makro_bawah' ? $x['nilai'] < $p['nilai'] : $x['nilai'] > $p['nilai'];

            return $kena ? ["{$x['nama']} {$x['teks']}. Batasmu: ".DataMakro::kalimatBatas($p), $x, "makro:{$p['seri']}"] : null;
        }
        if ($kode === DataContoh::KODE) {
            return parent::cocok($p, $kode);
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

    private function pemegang(string $kode): array
    {
        $d = $this->asli->kepemilikan($kode);
        if ($d['kosong']) {
            return [$d['kosong'], $d];
        }

        return ["Pemegang saham $kode yang tercatat, dari yang terbesar: ".implode(', ', array_map(fn ($x) => $x['nama'].' '.DataContoh::angka($x['persen'], 2).'%', array_slice($d['pemegang'], 0, 3))).'. Sisanya yang tidak tercatat di daftar itu '.DataContoh::angka($d['sisa'], 2).'%.', $d];
    }

    private function kirim(RuangKerja $r, string $awal, array $x, string $panel): void
    {
        $r->pesan('agen', $awal.$x[0], $x[1]['kosong'] ? null : $this->sumber($x[1], $panel));
    }

    /** Rp B dan US$ M jadi singkatan yang pas: Rp1,03 T, US$250 M */
    private static function uang(?float $x, string $satuan): ?string
    {
        if ($x === null) {
            return null;
        }
        [$mata, $kecil, $besar] = $satuan === 'US$ M' ? ['US$', 'M', 'B'] : ['Rp', 'B', 'T'];

        return ($x < 0 ? '-' : '').$mata.(abs($x) >= 1000 ? DataContoh::angka(abs($x) / 1000, 2)." $besar" : DataContoh::angka(abs($x))." $kecil");
    }

    /**
     * Kode emiten di pesan. Huruf besar di mana saja, atau huruf kecil sesudah kata seperti "saham" atau kalau pesannya cuma itu.
     *
     * @return array{?string, ?string, bool} kode yang ada di daftar, kode yang tidak dikenal, dan apakah ada lebih dari satu
     */
    private function kode(string $isi): array
    {
        $teriak = $isi === mb_strtoupper($isi) && str_word_count($isi) > 2;
        preg_match_all('/\b[A-Z]{4}\b/', $isi, $m);
        $x = array_values(array_unique(array_diff($m[0], self::BUKAN_KODE)));
        if (preg_match('/(?|\b(?:pantau|saham|emiten|cek|awasi|ringkas|teknikal|pemegang|keuangan)\s+([a-z]{4})\b|^\W*([a-z]{4})\W*$)/i', $isi, $m) && $m[1] === mb_strtolower($m[1])) {
            // "cek laba" bertanya soal laba, bukan emiten LABA. Emiten itu ditulis dengan huruf besar.
            $m[1] === 'laba' || $x || ! $this->asli->nama(strtoupper($m[1])) || $x = [strtoupper($m[1])];
        }
        $dikenal = array_values(array_filter($x, fn ($k) => $this->asli->nama($k) !== null));

        return [$dikenal[0] ?? null, $dikenal || $teriak ? null : ($x[0] ?? null), count($dikenal) > 1];
    }
}
