<?php

namespace App\Services\MyAvenir;

use App\Models\MyAvenir\Kejadian;
use App\Models\MyAvenir\Misi;
use App\Models\MyAvenir\Tesis;
use Illuminate\Support\Facades\DB;

/**
 * Agent tahap kerangka: jawabannya aturan tetap di file ini, bukan AI, dan tidak ada panggilan keluar.
 * Semua angka di jawabannya diambil dari DataContoh dan membawa sumber serta tanggalnya.
 */
class AgenContoh
{
    /** Dicatat di setiap hasil uji. Naikkan kalau aturan jawabannya berubah. */
    public const VERSI = 'aturan-1';

    /** Kata empat huruf besar yang bukan kode emiten */
    protected const BUKAN_KODE = ['DEMO', 'MACD', 'EBIT', 'IHSG', 'HTML'];

    protected const BATAS_LAIN = '';

    public function __construct(private DataContoh $data) {}

    public static function kalimatPemicu(array $p): string
    {
        return match ($p['jenis']) {
            'margin_turun' => 'Margin kotor turun dibanding kuartal yang sama tahun lalu',
            'harga_bawah' => 'Harga penutupan di bawah '.DataContoh::angka($p['nilai'], 0),
            'harga_atas' => 'Harga penutupan di atas '.DataContoh::angka($p['nilai'], 0),
            'makro_bawah', 'makro_atas' => DataMakro::kalimatBatas($p),
            'riset_baru' => 'Ada riset atau artikel Avenir yang baru',
            'flow_beli', 'flow_jual' => DataAvenir::PELAKU[$p['seri']].' '.substr($p['jenis'], 5).' bersih di sesi terakhir, semua pasar',
        };
    }

    /** @param  ?string  $layar  emiten yang sedang dibuka. Di sini tidak dipakai, karena emitennya cuma DEMO. */
    public function jawab(RuangKerja $r, string $isi, ?string $layar = null): void
    {
        $r->pesan('pengguna', $isi);
        $x = $this->bacaan($isi);
        if (is_array($x)) {
            if (($x[1]['jenis'] ?? null) === 'simulasi') {
                $r->catat('simulasi', 'Simulasi DEMO: '.$x[1]['judul']);
            }
            $r->pesan('agen', ...$x);
        } elseif ($x === 'misi') {
            $this->usulkanMisi($r, $isi, mb_strtolower($isi));
        } elseif ($x === 'tesis') {
            $t = $r->tesisTerlihat()->with('riwayat')->where('kode', DataContoh::KODE)->first();
            $r->pesan('agen', $t ? "Tesis {$t->kode} ada di versi {$t->versi}: ".$t->riwayat->first()->isi['ringkas'] : 'Kamu belum punya tesis. Mulai dari satu misi, nanti tesisnya ikut dibuat dan bisa kamu tulis ulang.');
        } else {
            $r->pesan('agen', 'Aku masih versi contoh dan baru mengerti beberapa hal: memantau DEMO, membaca laporan keuangan atau teknikalnya, dan menghitung simulasi bahan baku.', ['jenis' => 'saran', 'isi' => self::SARAN]);
        }
    }

    /**
     * Jawaban yang cukup dari datanya, tanpa membaca atau menulis ruang kerja siapa pun. Training Studio menguji bagian ini.
     *
     * @return array{string, ?array}|string isi dan lampiran, atau nama pekerjaan yang butuh ruang kerja: misi, tesis, lain
     */
    public function bacaan(string $isi): array|string
    {
        $t = mb_strtolower($isi);
        $ada = fn (string $pola) => preg_match("/\b($pola)/u", $t) === 1;

        if ($kode = $this->kodeLain($isi)) {
            return ["Data $kode belum disambungkan, jadi aku belum bisa mengerjakannya. Sekarang yang ada baru emiten contoh DEMO, dengan angka karangan.", null];
        }
        if ($ada('(beli|jual|rekomendasi|rekomendasikan|cuan|akumulasi)\b') && ! $ada('harga jual|penjualan')) {
            return ['Aku tidak memberi ajakan beli atau jual. Yang bisa kubantu: menunjukkan data dan sumbernya, menguji asumsimu, dan memantau hal yang bisa membatalkan tesismu.', null];
        }
        if ($ada('rupiah|kurs|valas|dolar|usd')) {
            return ['Eksposur mata uang DEMO tidak ada di datanya, jadi aku tidak menghitung dampaknya. Aku bisa menghitung perubahan harga bahan baku, karena angkanya ada.', null];
        }
        if ($ada('simulasi|bagaimana kalau|gimana kalau|kalau bahan')) {
            return $this->simulasi($t);
        }
        if ($ada('pantau|kabari|awasi|ingatkan|beri tahu')) {
            return 'misi';
        }
        if ($ada('teknikal|harga|rsi|macd|support|resistance|grafik')) {
            $d = $this->data->teknikal();

            return ['Harga penutupan DEMO '.DataContoh::angka($d['harga'], 0).', di bawah rata-rata 20 sesi ('.DataContoh::angka($d['ukuran']['ma20']['v'], 0).'). RSI 14 di '.DataContoh::angka($d['ukuran']['rsi14']['v']).', support terdekat '.DataContoh::angka($d['level']['S1']['v'], 0).'.', $this->sumber($d, 'teknikal')];
        }
        if ($ada('margin|laba|keuangan|fundamental|pendapatan|laporan')) {
            [$d, $kini, $lalu] = $this->margin();

            return ["Margin kotor DEMO {$kini['periode']} ".DataContoh::angka($kini['margin_kotor']).'%, turun dari '.DataContoh::angka($lalu['margin_kotor'])."% di {$lalu['periode']}. Pendapatannya naik, tapi bahan baku naik lebih cepat, dari Rp{$lalu['bahan_baku']} B ke Rp{$kini['bahan_baku']} B.", $this->sumber($d, 'fundamental')];
        }

        return $ada('tesis') ? 'tesis' : 'lain';
    }

    public const SARAN = ['Pantau DEMO, kabari kalau margin kotor turun atau harga di bawah 1.200', 'Simulasi bahan baku naik 10%', 'Bagaimana laporan keuangan DEMO?', 'Bagaimana teknikal DEMO?'];

    protected function usulkanMisi(RuangKerja $r, string $isi, string $t, string $kode = DataContoh::KODE, string $awal = ''): void
    {
        $p = $this->batasLain($t, $kode, $r);
        if ($belum = $this->belumTerbaca($t)) {
            $r->pesan('agen', $awal.$belum);

            return;
        }
        if (str_contains($t, 'margin')) {
            $p[] = ['jenis' => 'margin_turun', 'nilai' => null];
        }
        foreach (['harga_bawah' => 'di\s?bawah|kurang dari', 'harga_atas' => 'di\s?atas|lebih dari'] as $jenis => $kata) {
            if (preg_match("/(?:$kata)\s*(?:rp\.?\s*)?(\d{1,3}(?:[.,]\d{3})+|\d+)/u", $t, $m)) {
                $nilai = (int) str_replace(['.', ','], '', $m[1]);
                if ($nilai > 0 && $nilai <= 1_000_000) {
                    $p[] = ['jenis' => $jenis, 'nilai' => $nilai];
                }
            }
        }
        if (! $p) {
            $r->pesan('agen', $awal."Apa yang perlu kupantau dari $kode? Sebutkan margin kotor, atau batas harganya, misalnya \"kabari kalau harga di bawah 1.200\".".static::BATAS_LAIN);

            return;
        }
        $agen = $r->agen()->id; // dibaca di luar, supaya kuncinya menjadi perintah pertama transaksi
        $misi = DB::transaction(function () use ($r, $isi, $p, $kode, $agen) {
            // Baris agent dikunci supaya batas jumlah misi tidak terlewati oleh dua permintaan bersamaan
            DB::table('agen')->where('id', $agen)->lockForUpdate()->first();
            if ($r->misiTerlihat()->where('status', '!=', 'dihentikan')->count() >= config('my_avenir.maks_misi')) {
                return null;
            }

            return Misi::buatUntuk($r->user, ['kode' => $kode, 'tujuan' => mb_substr($isi, 0, 300), 'pemicu' => $p]);
        });
        if (! $misi) {
            $r->pesan('agen', 'Misimu sudah '.config('my_avenir.maks_misi').', batas untuk satu akun. Hentikan salah satu dulu.');

            return;
        }
        $r->pesan('agen', $awal.'Ini rencanaku. Belum kujalankan sebelum kamu setujui.', ['jenis' => 'misi', 'misi_id' => $misi->id, 'kode' => $misi->kode, 'pemicu' => array_map(self::kalimatPemicu(...), $p)], $misi);
    }

    /** Batas untuk ukuran yang belum bisa dipantau, misalnya "RSI di bawah 30". Ditanyakan balik, supaya tidak dibaca sebagai batas harga. */
    protected function belumTerbaca(string $t): ?string
    {
        preg_match_all('/(?:^|,|\batau\b|\bdan\b|\bkalau\b)(?<nama>(?:(?!,|\batau\b|\bdan\b|\bkalau\b).)*?)\b(?:di\s?atas|lebih dari|di\s?bawah|kurang dari)\s*(?:rp\.?\s*)?-?\d/u', $t, $m);
        foreach ($m['nama'] as $x) {
            if (! str_contains($x, 'harga') && preg_match('/\b(rsi|macd|atr|volume|nilai transaksi|laba|rugi|pendapatan|penjualan|margin|pbv|per|roe|roa|eps|dividen|utang)(nya)?\b/u', $x, $u)) {
                return "Batas angka untuk {$u[1]} belum bisa kupantau, jadi misinya belum kubuat. Yang bisa: margin kotor yang turun, dan harga penutupan di atas atau di bawah angka tertentu.".static::BATAS_LAIN;
            }
        }

        return null;
    }

    /** Batas selain margin dan harga. Yang sudah terbaca dibuang dari kalimatnya. */
    protected function batasLain(string &$t, string $kode, RuangKerja $r): array
    {
        return [];
    }

    /** @return array{string, ?array} */
    private function simulasi(string $t): array
    {
        $persen = preg_match('/(\d+(?:[.,]\d+)?)\s*(?:%|persen)/u', $t, $m) ? (float) str_replace(',', '.', $m[1]) : 10.0;
        if ($persen > 50) {
            return ['Aku menghitung perubahan bahan baku sampai 50%. Di atas itu anggapan yang lain tetap sudah tidak masuk akal.', null];
        }

        return ['Ini hitungan dari angka yang ada, bukan ramalan, dan tidak menyebut harga saham.', ['jenis' => 'simulasi'] + $this->data->simulasiBahanBaku(preg_match('/turun/u', $t) ? -$persen : $persen)];
    }

    /**
     * Mencocokkan pemicu satu misi dengan data yang ada. Aman diulang: kejadian yang sama cuma sekali jadi alert.
     *
     * @return int jumlah alert baru
     */
    public function periksa(RuangKerja $r, Misi $misi): int
    {
        if ($r->agen()->status !== 'aktif' || $misi->status !== 'berjalan') {
            throw new Ditolak('Agent atau misinya sedang tidak berjalan.');
        }

        return DB::transaction(function () use ($r, $misi) {
            $baru = 0;
            $belum = [];
            foreach ($misi->pemicu as $p) {
                $h = $this->cocok($p, $misi->kode, $r);
                if (is_string($h)) {
                    $belum[] = $h;
                }
                if (! is_array($h)) {
                    continue;
                }
                [$judul, $data, $panel] = $h;
                $k = $r->catat('pemicu', $judul, ['pemicu' => $p, 'sumber' => $data['sumber'], 'per' => $data['per']], $misi, true, implode('|', [$misi->id, $p['jenis'].(isset($p['seri']) ? ":{$p['seri']}" : ''), $p['nilai'], $data['per'], ...array_filter([$data['kunci'] ?? null])]));
                if ($k) {
                    $baru++;
                    $r->pesan('agen', $judul.'. Ini menyentuh hal yang kamu minta pantau.', ['jenis' => 'pemicu', 'kejadian_id' => $k->id, 'kode' => $misi->kode, 'panel' => $panel, 'sumber' => $data['sumber'], 'per' => $data['per']], $misi);
                }
            }
            // Yang tidak bisa dicek ditulis apa adanya, supaya tidak terbaca sebagai aman
            foreach ($belum as $x) {
                $r->catat('cek', 'Belum bisa dicek: '.$x, [], $misi);
            }
            if (! $baru && ! $belum) {
                $r->catat('cek', 'Dicek, tidak ada yang baru: '.$misi->tujuan, [], $misi);
            }

            return $baru;
        });
    }

    /** Menambahkan satu kejadian ke tesis sebagai risiko baru */
    public function revisi(RuangKerja $r, Kejadian $k): Tesis
    {
        $misi = $k->jenis === 'pemicu' && $k->misi_id ? $r->misi($k->misi_id) : throw new Ditolak('Kejadian ini tidak mengubah tesis.');
        $t = Tesis::milik($r->user)->with('riwayat')->where('kode', $misi->kode)->firstOrFail();
        if ($t->riwayat->contains('kejadian_id', $k->id)) {
            throw new Ditolak('Kejadian ini sudah masuk ke tesismu.');
        }
        $isi = $t->riwayat->first()->isi;
        $isi['risiko'][] = $k->judul.' ('.$k->rincian['per'].')';

        return $r->versiBaru($t, $t->versi, $isi, $k->judul, $k);
    }

    /** @return array{string, array, string}|string|null judul, data, dan panelnya kalau kena; kalimat kalau belum bisa dicek; null kalau tidak kena */
    protected function cocok(array $p, string $kode, RuangKerja $r): array|string|null
    {
        if ($kode !== DataContoh::KODE || ! in_array($p['jenis'], ['margin_turun', 'harga_bawah', 'harga_atas'], true)) {
            throw new Ditolak(($kode === DataContoh::KODE ? 'Batas ini' : "Data $kode").' cuma bisa dibaca akun admin.');
        }
        if ($p['jenis'] === 'margin_turun') {
            [$d, $kini, $lalu] = $this->margin();

            return $kini['margin_kotor'] < $lalu['margin_kotor'] ? ["Margin kotor DEMO {$kini['periode']} ".DataContoh::angka($kini['margin_kotor']).'%, turun dari '.DataContoh::angka($lalu['margin_kotor'])."% di {$lalu['periode']}", $d, 'fundamental'] : null;
        }
        $d = $this->data->teknikal();
        $kena = $p['jenis'] === 'harga_bawah' ? $d['harga'] < $p['nilai'] : $d['harga'] > $p['nilai'];

        return $kena ? ['Harga penutupan DEMO '.DataContoh::angka($d['harga'], 0).', '.($p['jenis'] === 'harga_bawah' ? 'di bawah' : 'di atas').' batasmu '.DataContoh::angka($p['nilai'], 0), $d, 'teknikal'] : null;
    }

    /** @return array{array, array, array} data, kuartal terakhir, kuartal yang sama tahun lalu */
    private function margin(): array
    {
        $d = $this->data->fundamental();
        $q = $d['kuartal'];

        return [$d, $q[count($q) - 1], $q[count($q) - 5]];
    }

    protected function sumber(array $d, string $panel): array
    {
        return ['jenis' => 'sumber', 'kode' => $d['kode'], 'panel' => $panel, 'sumber' => $d['sumber'], 'per' => $d['per']];
    }

    private function kodeLain(string $isi): ?string
    {
        if (preg_match_all('/\b[A-Z]{4}\b/u', $isi, $m) && $x = array_values(array_diff($m[0], self::BUKAN_KODE))) {
            return $x[0];
        }
        if (preg_match('/\b(?:pantau|saham|emiten|cek|awasi|teknikal|keuangan)\s+([a-z]{4})\b/iu', $isi, $m) && ($k = strtoupper($m[1])) !== DataContoh::KODE) {
            return DB::table('master_stocks')->where('code', $k)->exists() ? $k : null;
        }

        return null;
    }
}
