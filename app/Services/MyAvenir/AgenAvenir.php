<?php

namespace App\Services\MyAvenir;

use App\Models\MyAvenir\Tesis;

/**
 * Agent untuk akun yang boleh membaca data Avenir. Jawabannya tetap aturan di file ini, bukan AI, dan angkanya cuma dari DataAvenir.
 * Emiten contoh DEMO dan cara kerja misinya diteruskan ke AgenContoh.
 */
class AgenAvenir extends AgenContoh
{
    public function __construct(DataContoh $contoh, private DataAvenir $asli, private KodeEmiten $pembaca)
    {
        parent::__construct($contoh);
    }

    /** @param  ?string  $layar  emiten yang sedang dibuka, dipakai kalau pesannya tidak menyebut kode */
    public function jawab(RuangKerja $r, string $isi, ?string $layar = null): void
    {
        ['kode' => $kode, 'lain' => $lain, 'asing' => $asing, 'biasa' => $biasa, 'sisa' => $t] = $this->pembaca->baca($isi);
        if (! $kode && ($asing || $biasa)) {
            $this->tanyaEmiten($r, $isi, $asing, $biasa);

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

        if ($ada('(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b') && ! $ada('harga jual|penjualan')) {
            $r->pesan('agen', 'Aku tidak memberi ajakan beli atau jual. Yang bisa kubantu: menunjukkan data dan sumbernya, dan memantau hal yang bisa membatalkan tesismu.');
        } elseif ($ada('pantau|kabari|awasi|ingatkan|beri tahu')) {
            $this->usulkanMisi($r, $isi, $t, $kode, $satu);
        } elseif ($ada('simulasi|bagaimana kalau|gimana kalau|kalau bahan|kurs|valas|eksposur')) {
            $r->pesan('agen', "Rincian bahan baku dan eksposur mata uang $kode belum ada di data yang tersambung, jadi dampaknya belum bisa kuhitung.");
        } elseif ($ada('makro|inflasi|suku bunga|bi rate|flow|smart money|broker|bandar|riset|artikel|berita')) {
            $r->pesan('agen', 'Dashboard Makro, Flow, dan riset belum disambungkan ke sini. Yang sudah: harga, laporan keuangan, teknikal, dan kepemilikan.');
        } elseif ($ada('pemegang|kepemilikan|ownership|pemilik|pengendali|free float')) {
            $this->kirim($r, $satu, $this->pemegang($kode), 'kepemilikan');
        } elseif ($ada('teknikal|harga|rsi|macd|support|resistance|grafik')) {
            $this->kirim($r, $satu, $this->harga($kode), 'teknikal');
        } elseif ($ada('margin|laba|keuangan|fundamental|pendapatan|laporan')) {
            $this->kirim($r, $satu, $this->laporan($kode), 'fundamental');
        } elseif ($ada('tesis')) {
            $x = Tesis::milik($r->user)->with('riwayat')->where('kode', $kode)->first();
            $r->pesan('agen', $x ? "Tesis $kode ada di versi {$x->versi}: ".$x->riwayat->first()->isi['ringkas'] : "Kamu belum punya tesis $kode. Mulai dari satu misi, nanti tesisnya ikut dibuat dan bisa kamu tulis ulang.");
        } elseif ($ada('ringkas|rangkum|cek|lihat|bagaimana|gimana|kartu|kondisi|info|data') || preg_match('/^\W*$/u', $t)) {
            $r->pesan('agen', $satu."Ini $kode menurut data terakhir yang ada.", $this->kartu($kode));
        } else {
            $r->pesan('agen', 'Aku masih menjawab dari aturan tetap, jadi baru mengerti beberapa hal: meringkas satu emiten, membaca laporan keuangan, teknikal, atau pemegang sahamnya, dan memantau margin atau harganya.', ['jenis' => 'saran', 'isi' => $this->asli->saran($kode)]);
        }
    }

    /** Emitennya tidak jelas atau tidak ada di daftar. Dikatakan apa adanya, tidak diganti dengan emiten yang sedang terbuka. */
    private function tanyaEmiten(RuangKerja $r, string $isi, ?string $asing, ?string $biasa): void
    {
        $r->pesan('pengguna', $isi);
        if ($biasa) {
            $r->pesan('agen', "Maksudmu emiten $biasa? Tulis kodenya dengan huruf besar, supaya tidak kubaca sebagai kata biasa.");

            return;
        }
        $mirip = array_slice($this->asli->cari($asing), 0, 4);
        $r->pesan('agen', (mb_strlen($asing) === 4 ? 'Aku tidak menemukan emiten '.mb_strtoupper($asing).' di daftar Avenir. Coba cek lagi kodenya.' : "Aku tidak yakin emiten mana maksud \"$asing\". Tulis kode empat hurufnya, misalnya SIDO.")
            .($mirip ? ' Yang mirip: '.implode(', ', array_map(fn ($x) => "{$x['kode']} ({$x['nama']})", $mirip)).'.' : ''),
            $mirip ? ['jenis' => 'saran', 'isi' => array_map(fn ($x) => preg_replace('/\b'.preg_quote($asing, '/').'\b/iu', $x['kode'], $isi), $mirip)] : null);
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

    protected function cocok(array $p, string $kode): array|string|null
    {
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
        $r->pesan('agen', $awal.($x[1]['kosong'] ? "{$x[1]['kode']}. " : '').$x[0], $x[1]['kosong'] ? null : $this->sumber($x[1], $panel));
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
}
