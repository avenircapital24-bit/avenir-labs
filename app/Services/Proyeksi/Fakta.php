<?php

namespace App\Services\Proyeksi;

/**
 * Semua kalimat di kartu proyeksi ditulis di sini. Model AI cuma memilih kodenya, jadi tidak ada kalimat, harga, atau ajakan buatan model yang bisa tampil.
 * Kode teknikal yang ditawarkan cuma yang benar menurut angkanya.
 */
class Fakta
{
    /** Sisi yang bisa dipilih model waktu membaca tulisan Avenir */
    public const TEMA = [
        'permintaan' => 'permintaan dan penjualan', 'harga_jual' => 'harga jual', 'margin' => 'margin dan biaya', 'valuasi' => 'valuasi', 'ekspansi' => 'ekspansi', 'utang' => 'utang dan arus kas', 'dividen' => 'dividen',
        'komoditas' => 'harga komoditas', 'kurs_bunga' => 'kurs dan suku bunga', 'kebijakan' => 'kebijakan pemerintah', 'aksi_korporasi' => 'aksi korporasi', 'persaingan' => 'persaingan', 'tata_kelola' => 'tata kelola dan pemegang saham',
    ];

    /** @return array<string, array{teks: string, arah: int, acuan: list<string>}> yang paling kuat lebih dulu */
    public static function teknikal(array $t): array
    {
        $v = fn (string $k) => $t['ukuran'][$k]['v'] ?? null;
        [$harga, $m20, $m50, $m200, $r5, $r20, $rsi, $vol] = array_map($v, ['harga', 'ma20', 'ma50', 'ma200', 'ret5', 'ret20', 'rsi14', 'volume']);
        $s = $t['sigma'] * 100;
        // Cuma titik balik yang pernah terjadi, bukan rata-rata atau jarak hitungan
        $dekat = fn (string $k) => in_array($t['level'][$k]['l'], ['Puncak', 'Lembah'], true) && abs($t['level'][$k]['v'] - $harga) <= 1.2 * $t['atr'];
        $o = [];
        $f = function (bool $benar, string $id, string $teks, int $arah, array $acuan) use (&$o) {
            if ($benar) {
                $o[$id] = ['teks' => $teks, 'arah' => $arah, 'acuan' => $acuan];
            }
        };
        $f($m20 !== null && $m50 !== null && $harga > $m20 && $m20 > $m50, 'tren_naik', 'Harga di atas rata-rata 20 sesi, dan rata-rata itu di atas rata-rata 50 sesi. Tren menengahnya naik.', 1, ['ma20', 'ma50']);
        $f($m20 !== null && $m50 !== null && $harga < $m20 && $m20 < $m50, 'tren_turun', 'Harga di bawah rata-rata 20 sesi, dan rata-rata itu di bawah rata-rata 50 sesi. Tren menengahnya turun.', -1, ['ma20', 'ma50']);
        $f($m20 !== null && $harga > $m20 && ! isset($o['tren_naik']), 'atas_ma20', 'Harga di atas rata-rata 20 sesi.', 1, ['ma20']);
        $f($m20 !== null && $harga < $m20 && ! isset($o['tren_turun']), 'bawah_ma20', 'Harga di bawah rata-rata 20 sesi.', -1, ['ma20']);
        $f($r20 !== null && $r20 > 1.9 * $s, 'sebulan_naik', 'Dalam 20 sesi terakhir harganya naik lebih dari gerak biasanya.', 1, ['ret20']);
        $f($r20 !== null && $r20 < -1.9 * $s, 'sebulan_turun', 'Dalam 20 sesi terakhir harganya turun lebih dari gerak biasanya.', -1, ['ret20']);
        $f($v('macd') > 0, 'momentum_naik', 'Momentumnya sedang menguat.', 1, ['macd']);
        $f($v('macd') < 0, 'momentum_turun', 'Momentumnya sedang melemah.', -1, ['macd']);
        $f($vol >= 1.3 && $r5 > 0, 'volume_naik', 'Volume membesar saat harganya naik.', 1, ['volume', 'ret5']);
        $f($vol >= 1.3 && $r5 < 0, 'volume_turun', 'Volume membesar saat harganya turun.', -1, ['volume', 'ret5']);
        $asing = $v('asing20');
        $f($asing !== null && $asing > 0.01 * 20 * $t['nilai'], 'asing_beli', 'Investor asing lebih banyak membeli daripada menjual dalam 20 sesi terakhir.', 1, ['asing20']);
        $f($asing !== null && $asing < -0.01 * 20 * $t['nilai'], 'asing_jual', 'Investor asing lebih banyak menjual daripada membeli dalam 20 sesi terakhir.', -1, ['asing20']);
        $f($m200 !== null && $harga > $m200, 'atas_ma200', 'Harga di atas rata-rata 200 sesi. Tren panjangnya masih naik.', 1, ['ma200']);
        $f($m200 !== null && $harga < $m200, 'bawah_ma200', 'Harga di bawah rata-rata 200 sesi. Tren panjangnya masih turun.', -1, ['ma200']);
        $f($rsi >= 70, 'rsi_tinggi', 'RSI sudah tinggi, jadi kenaikannya rawan tertahan.', -1, ['rsi14']);
        $f($rsi <= 30, 'rsi_rendah', 'RSI sudah rendah, jadi penurunannya bisa mulai mereda.', 1, ['rsi14']);
        $f($dekat('S1'), 'dekat_bawah', 'Harga dekat titik balik sebelumnya di bawah, yang bisa menahan penurunan.', 1, ['S1']);
        $f($dekat('R1'), 'dekat_atas', 'Harga dekat titik balik sebelumnya di atas, yang bisa menahan kenaikan.', -1, ['R1']);
        $f($v('posisi') >= 85, 'dekat_puncak', 'Harga dekat puncak setahun terakhir.', 0, ['posisi']);
        $f($v('posisi') !== null && $v('posisi') <= 15, 'dekat_dasar', 'Harga dekat dasar setahun terakhir.', 0, ['posisi']);
        $f($vol !== null && $vol <= 0.7, 'volume_sepi', 'Volume mengecil, jadi geraknya belum didukung banyak transaksi.', 0, ['volume']);
        $f($s >= 3, 'gerak_lebar', 'Gerak hariannya lebar, jadi hasilnya bisa jauh dari titik tengah.', 0, ['volatilitas']);

        return $o;
    }

    /** Risiko di luar angka teknikal */
    public static function risiko(array $tulisan, string $tanggal): array
    {
        $o = ['pasar' => 'Gejolak pasar secara umum bisa mengubah arahnya.', 'kabar' => 'Kabar baru tentang emiten ini belum ikut dihitung.'];
        if (! $tulisan) {
            $o['tanpa_tesis'] = 'Belum ada tulisan Avenir yang bisa menguji pandangan ini.';
        } elseif (max(array_column($tulisan, 'tanggal')) < date('Y-m-d', strtotime($tanggal.' -180 days'))) {
            $o['tesis_lama'] = 'Tulisan Avenir yang dipakai sudah lebih dari enam bulan, jadi keadaannya bisa sudah berubah.';
        }

        return $o;
    }

    public static function tesis(string $tema, int $arah): string
    {
        return 'Dibaca AI sebagai alasan '.($arah > 0 ? 'naik' : 'turun').', dari sisi '.self::TEMA[$tema].'.';
    }

    /** Alasan hitungan sendiri, dipakai kalau pilihan model tidak ada yang sah. Kosong kalau tidak ada satu pun angka yang searah. */
    public static function bawaan(array $fakta, int $arah): array
    {
        return array_slice(array_keys(array_filter($fakta, fn ($x) => $arah === 0 || $x['arah'] === $arah)), 0, 2);
    }
}
