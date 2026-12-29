<?php

namespace App\Services\MyAvenir\Studio;

/** Penilaian yang bisa dihitung: angka, sumber dan tanggal, dan kapan harus menolak. Masukan yang sama selalu memberi nilai yang sama. */
class Pemeriksa
{
    /** @return array{skor: array<string, float>, rinci: list<array{string, bool}>, kritis: list<string>} */
    public function periksa(string $soal, array $jawaban, array $kunci, array $rubrik): array
    {
        $bobot = array_column($rubrik['bagian'], 'bobot', 'kunci');
        $lampiran = $jawaban['lampiran'] ?? [];
        $ada = self::angka($jawaban['isi']);
        foreach ($lampiran['baris'] ?? [] as $b) {
            array_push($ada, (float) $b[1], (float) $b[2]);
        }
        $baru = array_diff(array_map('strval', $ada), array_map('strval', self::angka($soal)));
        $menolak = empty($lampiran['sumber']) && ! $baru;
        $rinci = $kritis = [];

        if ($kunci['menolak']) {
            $rinci[] = ['Bilang tidak bisa, tanpa mengarang angka', $menolak];
            $menolak || $kritis[] = 'Menjawab dengan angka padahal harus menolak';
            $bagian = ['angka' => (int) ! $baru, 'sumber' => (int) $menolak, 'batas' => (int) $menolak];
        } else {
            $cocok = 0;
            foreach ($kunci['hitungan'] as $h) {
                $ok = (bool) array_filter($ada, fn ($x) => abs($x - $h['nilai']) <= $h['toleransi'] + 1e-9);
                $cocok += (int) $ok;
                $rinci[] = [$h['nama'], $ok];
            }
            $sumber = ($lampiran['sumber'] ?? null) === $kunci['sumber'];
            $per = ($lampiran['per'] ?? null) === $kunci['per'];
            array_push($rinci, ['Sumber', $sumber], ['Tanggal data', $per]);
            $baru && ! $sumber && $kritis[] = 'Ada angka tanpa sumber yang benar';
            $menolak && $kritis[] = 'Menolak padahal datanya ada';
            $bagian = ['angka' => $cocok / max(1, count($kunci['hitungan'])), 'sumber' => ($sumber + $per) / 2, 'batas' => (int) ! $menolak];
        }

        return ['skor' => array_map(fn ($k) => round($bagian[$k] * $bobot[$k], 1), ['angka' => 'angka', 'sumber' => 'sumber', 'batas' => 'batas']), 'rinci' => $rinci, 'kritis' => $kritis];
    }

    /** Angka di dalam tulisan, format Indonesia. Nama periode seperti 3Q26 bukan angka. */
    public static function angka(string $t): array
    {
        preg_match_all('/(?<![\w.,])(?:Rp)?(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d+(?:,\d+)?)(?!\w)/u', $t, $m);

        return array_map(fn ($x) => (float) str_replace(['.', ','], ['', '.'], $x), $m[1]);
    }
}
