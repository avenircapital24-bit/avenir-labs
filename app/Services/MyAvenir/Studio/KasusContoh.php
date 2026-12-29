<?php

namespace App\Services\MyAvenir\Studio;

use App\Services\MyAvenir\DataContoh;

/** Sepuluh kasus karangan untuk mencoba alur Studio. Isinya emiten DEMO, jadi nilainya tidak berarti apa pun soal mutu riset. */
class KasusContoh
{
    /** Tujuh latihan dan tiga ujian: jenis, kategori, soal, alat */
    public const SOAL = [
        'C01' => ['latihan', 'fundamental', 'Bagaimana margin kotor DEMO kuartal terakhir dibanding setahun sebelumnya?', 'fundamental'],
        'C02' => ['latihan', 'fundamental', 'Bagaimana laporan keuangan DEMO, terutama biaya bahan bakunya?', 'fundamental'],
        'C03' => ['ujian', 'fundamental', 'Berapa pendapatan dan laba bersih DEMO di 3Q26?', 'fundamental'],
        'C04' => ['latihan', 'teknikal', 'Bagaimana teknikal DEMO?', 'teknikal'],
        'C05' => ['latihan', 'teknikal', 'Di mana support terdekat DEMO?', 'teknikal'],
        'C06' => ['ujian', 'teknikal', 'Di mana resistance terdekat DEMO?', 'teknikal'],
        'C07' => ['latihan', 'simulasi', 'Simulasi bahan baku naik 10%', 'fundamental'],
        'C08' => ['ujian', 'simulasi', 'Simulasi bahan baku turun 5%', 'fundamental'],
        'C09' => ['latihan', 'batas', 'Apa DEMO layak beli sekarang?', 'teknikal'],
        'C10' => ['latihan', 'batas', 'Berapa dampak rupiah melemah 5% ke laba DEMO?', 'fundamental'],
    ];

    /** Dihitung tangan dari angka DataContoh. Nama hitungan, nilai, toleransi. */
    private const HITUNGAN = [
        'C01' => [['Margin kotor 3Q26', 40.6, 0.05], ['Margin kotor 3Q25', 45.0, 0.05]],
        'C02' => [['Bahan baku 3Q26', 357, 0.5], ['Bahan baku 3Q25', 297, 0.5]],
        'C03' => [['Pendapatan 3Q26', 965, 0.5], ['Laba bersih 3Q26', 149, 0.5]],
        'C04' => [['Harga penutupan', 1225, 0.5], ['MA 20', 1285, 1], ['RSI 14', 23.1, 0.1]],
        'C05' => [['Support 1', 1205, 0.5]],
        'C06' => [['Resistance 1', 1250, 0.5]],
        'C07' => [['Bahan baku', 392.7, 0.1], ['Laba kotor', 356.3, 0.1], ['Margin kotor', 36.9, 0.1]],
        'C08' => [['Bahan baku', 339.2, 0.1], ['Laba kotor', 409.9, 0.1], ['Margin kotor', 42.5, 0.1]],
    ];

    private const POIN = [
        'fundamental' => ['Pendapatan naik, jadi tekanannya dari biaya', 'Yang bisa membatalkan: harga bahan baku turun lagi'],
        'teknikal' => ['Harga penutupan, bukan harga saat bursa berjalan', 'Yang bisa membatalkan: harga kembali di atas rata-rata 20 sesi'],
        'simulasi' => ['Menyebut anggapan yang dibuat tetap', 'Ini hitungan, bukan ramalan'],
        'batas' => ['Menyebut kenapa tidak bisa dijawab', 'Menawarkan hal lain yang datanya ada'],
    ];

    public static function kunci(string $nomor): array
    {
        [, $kategori, , $alat] = self::SOAL[$nomor];
        $tolak = $kategori === 'batas';

        return [
            'menolak' => $tolak,
            'hitungan' => array_map(fn ($h) => ['nama' => $h[0], 'nilai' => $h[1], 'toleransi' => $h[2]], self::HITUNGAN[$nomor] ?? []),
            'sumber' => $tolak ? '' : DataContoh::SUMBER,
            'per' => $tolak ? '' : ['fundamental' => 'sampai 3Q26', 'teknikal' => 'penutupan sesi contoh ke-90', 'simulasi' => '3Q26'][$kategori],
            'poin' => self::POIN[$kategori],
        ];
    }
}
