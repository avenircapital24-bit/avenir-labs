<?php

namespace App\Services\Ownership;

/**
 * Pemilik manfaat akhir (UBO) dan alur pengendali dari LBRE yang diunggah di Ownership.
 *
 * Dihitung waktu dibaca, tidak disimpan di tabel: unggahan LBRE baru langsung terpakai.
 * Yang keluar hanya nama dan porsi. Alamat di LBRE tidak pernah ikut.
 *
 * Kolom "kepemilikan" di tabel UBO LBRE tidak seragam. Ada emiten yang mengisinya dengan porsi pemegang langsung di
 * emiten itu, ada yang dengan porsi orangnya di perusahaan pemegangnya. Jadi porsi baru dihitung sebagai kendali
 * kalau cocok dengan daftar pemegang saham (KSEI, atau tabel pemegang di LBRE).
 */
final class UboDariLbre
{
    private const BADAN = '/\b(PT|CV|TBK|LTD|LIMITED|PTE|INC|CORP|CORPORATION|COMPANY|CO|LLC|PLC|SPC|VCC|BHD|GMBH|AG|SA|NV|BV|B\.V|N\.V|A\.S|LP|LLP|HOLDINGS?|GROUP|TRUST|FUND|BANK|YAYASAN|FOUNDATION|KOPERASI|DANA PENSIUN|PERSERO)\b/iu';
    private const NEGARA = '/\b(NEGARA|PEMERINTAH|PEMDA|PEMPROV|KEMENTERIAN|DANANTARA|BP BUMN|BADAN PENGATURAN)\b/iu';
    private const PENGURUS = '/\b(Direktur|Direksi|Komisaris|Director|CEO|Chairman|Representative|Manajer Investasi)\b/iu';
    /** Isian yang bukan nama: rujukan ke halaman lain, tanda hubung, angka, atau "Masyarakat". */
    private const BUKAN_NAMA = '/merujuk|other information|informasi lain|^masyarakat$|^tidak ada$|^null$|^ubo$|^[\W\d_]*$/iu';
    private const LAPIS_MAKS = 4;

    /** @var array<string,string> nama yang disederhanakan => kode emiten */
    private array $kodeDariNama = [];

    /**
     * @param array<string,array<string,array>> $laporan isi lbre_data.json: periode => kode => laporan
     * @param array<string,string> $namaEmiten kode => nama perusahaan
     * @param array<string,list<array{n:string,p:float}>> $pemegang kode => pemegang saham ≥1% menurut KSEI
     * @param list<array{code:string,name:string,pct:?float,relation:?string}> $anakUsaha anak usaha dari laporan keuangan emiten
     */
    public function __construct(private array $laporan, private array $namaEmiten, private array $pemegang = [], private array $anakUsaha = [])
    {
        krsort($this->laporan);
        $this->namaEmiten = array_map(fn ($n) => self::rapi((string) $n), $namaEmiten);
        foreach ($namaEmiten as $kode => $nama) {
            $kunci = self::kunci($nama);
            if ($kunci !== '') {
                $this->kodeDariNama[$kunci] ??= $kode;
            }
        }
    }

    /** @return array|null null kalau LBRE tidak memuat UBO maupun pengendali */
    public function untuk(string $kode): ?array
    {
        $lapor = $this->terbaru($kode);
        if (!$lapor) {
            return null;
        }
        [$baris, $adaRujukan] = $this->barisUbo($lapor);
        $jalur = $this->jalur($kode, [$kode]);
        if (!$jalur) {
            return null;
        }

        $ubo = [];
        foreach ($jalur as $j) {
            foreach ($j['jenis'] === 'ubo' ? $j['ubo'] : [] as $o) {
                $ubo[self::kunciOrang($o['nama'])] ??= $o;
            }
        }

        // Jalur tanpa porsi yang orangnya sudah ada di jalur induk hanya mengulang isi LBRE induknya.
        $lewatInduk = [];
        foreach ($jalur as $j) {
            foreach ($j['jenis'] !== 'ubo' && $j['masuk_porsi'] ? $j['ubo'] : [] as $o) {
                $lewatInduk[] = self::kunciOrang($o['nama']);
            }
        }
        $jalur = array_values(array_filter($jalur, fn ($j) => $j['jenis'] !== 'ubo' || $j['persen'] !== null
            || array_filter($j['ubo'], fn ($o) => !self::orangSama(self::kunciOrang($o['nama']), $lewatInduk))));

        // Satu pemegang dihitung sekali, walau dipakai beberapa pemilik manfaat.
        $porsi = null;
        foreach ($jalur as $j) {
            if ($j['masuk_porsi']) {
                $porsi = ($porsi ?? 0) + $j['persen'];
            }
        }

        // Pemegang besar yang tidak dihubungkan LBRE ke pemilik manfaat mana pun.
        $lepas = array_values(array_filter($jalur, fn ($j) => $j['jenis'] !== 'ubo' && !$j['masuk_porsi'] && $j['persen'] >= 25));
        usort($lepas, fn ($a, $b) => $b['persen'] <=> $a['persen']);

        return [
            'periode' => $lapor['period'],
            'ubo' => array_values($ubo),
            'porsi' => $porsi !== null && $porsi <= 100.5 ? min(100, round($porsi, 2)) : null,
            'rujukan' => $adaRujukan && !$ubo,
            'badan' => $ubo && !array_filter($ubo, fn ($o) => !preg_match(self::BADAN, $o['nama']) || preg_match(self::NEGARA, $o['nama']) || preg_match(self::PENGURUS, $o['nama'])),
            'lepas' => $lepas ? ['nama' => $lepas[0]['simpul'][0]['nama'], 'persen' => $lepas[0]['persen']] : null,
            'jalur' => array_map([self::class, 'tanpaPembantu'], $jalur),
        ];
    }

    private static function tanpaPembantu(array $jalur): array
    {
        unset($jalur['kunci'], $jalur['masuk_porsi']);

        return $jalur;
    }

    /**
     * Semua jalur satu emiten, dari porsi terbesar.
     *
     * @param string[] $lewati kode yang sudah dilalui, supaya kepemilikan silang tidak berputar
     */
    private function jalur(string $kode, array $lewati): array
    {
        $lapor = $this->terbaru($kode);
        if (!$lapor) {
            return [];
        }
        [$baris] = $this->barisUbo($lapor);
        $daftar = $this->daftarPemegang($kode);
        $jalur = $this->jalurUbo($baris, $daftar, $lewati);
        $jalur = array_merge($jalur, $this->jalurPengendali($daftar, $jalur, $baris, $lewati));
        usort($jalur, fn ($a, $b) => [(int) ($b['jenis'] === 'ubo' || $b['masuk_porsi']), $b['persen'] ?? -1] <=> [(int) ($a['jenis'] === 'ubo' || $a['masuk_porsi']), $a['persen'] ?? -1]);

        return $jalur;
    }

    /** "a, b dan c" */
    private static function deretan(array $isi): string
    {
        $akhir = array_pop($isi);

        return $isi ? implode(', ', $isi).' dan '.$akhir : (string) $akhir;
    }

    /** Grup dari Master Konglomerasi yang diunggah di Ownership. Hanya yang tercatat "Terkendali". */
    public static function grup(array $konglo, string $kode): ?string
    {
        $label = [];
        foreach ($konglo as $g) {
            foreach ($g['issuers'] ?? [] as $i) {
                if (($i['t'] ?? '') === $kode && ($i['jenis'] ?? '') === 'Terkendali' && trim((string) ($g['label'] ?? '')) !== '') {
                    $label[trim($g['label'])] = (float) ($i['p'] ?? 0);
                }
            }
        }
        arsort($label);

        return $label ? implode(' dan ', array_slice(array_keys($label), 0, 2)) : null;
    }

    // ---------------------------------------------------------------- laporan

    private function terbaru(string $kode): ?array
    {
        foreach ($this->laporan as $periode => $emiten) {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $periode) && is_array($emiten[$kode] ?? null)) {
                return ['period' => (string) $periode] + $emiten[$kode];
            }
        }

        return null;
    }

    /** @return array{0:list<array{nama:string,ket:?string,lewat:?string,persen:?float}>,1:bool} */
    private function barisUbo(array $lapor): array
    {
        $baris = [];
        $rujukan = false;
        $semuaNama = array_map(fn ($u) => trim((string) ($u['nama'] ?? '')), array_filter($lapor['ubo'] ?? [], 'is_array'));
        foreach ($lapor['ubo'] ?? [] as $u) {
            if (!is_array($u)) {
                continue;
            }
            $lewat = self::bersih((string) ($u['pemegangLangsung'] ?? ''));
            $nama = self::namaTanpaAlamat((string) ($u['nama'] ?? ''), $semuaNama);
            if ($nama === '') {
                $rujukan = $rujukan || preg_match('/merujuk|informasi lain|other information/iu', (string) ($u['nama'] ?? ''));
                continue;
            }
            $langsung = ($u['langsung'] ?? '') === 'Ya' || $lewat === '' || preg_match(self::BUKAN_NAMA, $lewat)
                || self::kunciOrang($lewat) === self::kunciOrang($nama);
            [$nama, $ket] = self::pisahJabatan($nama, $lewat);
            $baris[] = ['nama' => $nama, 'ket' => $ket, 'lewat' => $langsung ? null : $lewat, 'persen' => self::angka($u['kepemilikan'] ?? null)];
        }

        return [$baris, $rujukan];
    }

    /**
     * Pemegang saham sekarang (KSEI), ditambah bendera pengendali dari tabel pemegang ≥5% LBRE terakhir yang punya isinya.
     * Nama di tabel LBRE sering terpotong, jadi nama KSEI yang dipakai kalau pasangannya ketemu.
     */
    private function daftarPemegang(string $kode): array
    {
        $ksei = $this->pemegang[$kode] ?? [];
        $daftar = [];
        foreach ($ksei as $h) {
            $nama = self::bersih((string) ($h['n'] ?? ''));
            $kunci = self::kunci($nama);
            if ($kunci === '') {
                continue;
            }
            $daftar[$kunci] ??= ['nama' => $nama, 'persen' => 0.0, 'pengendali' => null, 'asal' => 'KSEI', 'periode' => null];
            $daftar[$kunci]['persen'] += (float) ($h['p'] ?? 0);
        }

        foreach ($this->laporan as $periode => $emiten) {
            if (empty($emiten[$kode]['big'])) {
                continue;
            }
            $lbre = [];
            foreach (array_merge($emiten[$kode]['big'], $emiten[$kode]['mgmt'] ?? []) as $b) {
                $nama = self::bersih((string) ($b['nama'] ?? ''));
                $persen = (float) ($b['nowPct'] ?? 0);
                if ($nama === '' || $persen <= 0 || preg_match(self::BUKAN_NAMA, $nama)) {
                    continue;
                }
                $k = self::kunci($nama);
                $lbre[$k] ??= ['nama' => $nama, 'persen' => 0.0, 'bendera' => null];
                $lbre[$k]['persen'] += $persen;
                $bendera = !empty($b['pengendali']) ? 'pengendali' : (!empty($b['afiliasi']) ? 'afiliasi' : null);
                $lbre[$k]['bendera'] = $lbre[$k]['bendera'] === 'pengendali' ? 'pengendali' : ($bendera ?? $lbre[$k]['bendera']);
            }
            foreach ($lbre as $k => $b) {
                $cocok = $this->cari($daftar, $b['nama'], $b['persen'], 'KSEI');
                if ($cocok !== null) {
                    $daftar[$cocok]['pengendali'] ??= $b['bendera'];
                    $daftar[$cocok]['periode'] = $periode;
                } elseif (!$ksei || $b['persen'] < 1) {
                    // Di bawah 1% memang tidak ada di daftar KSEI. Yang besar tapi hilang dari KSEI berarti sudah bukan pemegang.
                    $daftar[$k] ??= ['nama' => $b['nama'], 'persen' => $b['persen'], 'pengendali' => $b['bendera'], 'asal' => 'LBRE', 'periode' => $periode];
                }
            }
            break;
        }

        return $daftar;
    }

    // ------------------------------------------------------------------ jalur

    private function jalurUbo(array $baris, array $daftar, array $lewati): array
    {
        $kelompok = [];
        foreach ($baris as $b) {
            [$b, $pemegang, $cara] = $this->tautkan($b, $daftar);
            // Orang yang memegang langsung punya jalurnya sendiri; pemilik manfaat lewat perusahaan yang sama jadi satu jalur.
            $kunci = $pemegang ?? ($b['lewat'] !== null ? 'x:'.self::kunci($b['lewat']) : 'o:'.self::kunciOrang($b['nama']));
            $kelompok[$kunci] ??= ['lewat' => $b['lewat'], 'pemegang' => $pemegang, 'cara' => $cara, 'orang' => []];
            $kelompok[$kunci]['orang'][self::kunciOrang($b['nama'])] ??= $b;
        }

        $jalur = [];
        foreach ($kelompok as $kunci => $g) {
            $h = $g['pemegang'] !== null ? $daftar[$g['pemegang']] : null;
            $gabungan = null;
            $tulis = array_values(array_unique(array_filter(array_column($g['orang'], 'persen'), fn ($p) => $p !== null && $p > 0)));
            $sama = $h ? array_values(array_filter($tulis, fn ($p) => abs($p - $h['persen']) <= 0.06)) : [];
            $langsung = $g['lewat'] === null && $g['cara'] !== 'porsi';
            // "PT A dan PT B": porsinya jumlah beberapa pemegang.
            if (!$sama && $g['lewat'] !== null && $tulis) {
                $anggota = array_filter($daftar, fn ($x, $k) => strlen((string) $k) >= 6 && str_contains(self::kunci($g['lewat']), (string) $k), ARRAY_FILTER_USE_BOTH);
                if (count($anggota) > 1 && abs(array_sum(array_column($anggota, 'persen')) - max($tulis)) <= 0.1) {
                    $gabungan = array_map('strval', array_keys($anggota));
                    $sama = [max($tulis)];
                    $h = ['nama' => $g['lewat']] + reset($anggota);
                }
            }

            // Rekening kustodian ("BANK X S/A PT Y", nomor rekening) memakai nama perusahaannya di LBRE.
            $kustodian = $h && $g['lewat'] !== null && preg_match('/\bS\/A\b|\bQQ\b|\d{5,}/iu', $h['nama'].' '.$g['lewat']);
            $namaJalur = $h && !$kustodian ? $h['nama'] : ($g['lewat'] ?? '');

            $catatan = null;
            $asal = 'LBRE';
            if ($h) {
                // Tabel pemegang LBRE bisa lebih lama daripada tabel UBO-nya. Kalau hanya itu pembandingnya, angka UBO yang dipakai.
                if (!$sama && $h['asal'] === 'LBRE' && $tulis && (max($tulis) < 1 || self::dekat($tulis, $h['persen']))) {
                    $sama = [max($tulis)];
                }
                $persen = $sama ? $sama[0] : $h['persen'];
                $asal = $sama ? 'LBRE' : $h['asal'];
                if (!$sama && $tulis && !self::dekat($tulis, $h['persen'])) {
                    // Menurut formulirnya angka itu porsi pemegang langsung di emiten, tapi pengisiannya tidak seragam. Tunjukkan bedanya, jangan ditafsirkan.
                    $catatan = 'LBRE menulis '.self::deretan(array_map([self::class, 'persenTeks'], $tulis)).' di jalur ini, beda dengan porsi '
                        .self::rapi($namaJalur !== '' ? $namaJalur : $h['nama']).' di daftar pemegang saham.';
                }
            } else {
                $persen = $tulis ? max($tulis) : null;
                // Di bawah 1% wajar tidak ada di daftar KSEI. Selebihnya jangan dihitung sebagai kendali.
                if ($persen !== null && $persen >= 1) {
                    $catatan = 'LBRE menulis '.self::deretan(array_map([self::class, 'persenTeks'], $tulis)).', tetapi '
                        .self::rapi($g['lewat'] ?? reset($g['orang'])['nama']).' tidak ketemu di daftar pemegang saham ≥1%, jadi tidak dihitung.';
                    $persen = null;
                }
            }

            $orang = array_map(fn ($o) => ['nama' => $o['nama'], 'ket' => $o['ket']], array_values($g['orang']));
            $simpul = [];
            if (!$langsung) {
                $simpul = $this->telusuri($namaJalur, array_column($orang, 'nama'), $lewati);
                if ($g['cara'] === 'porsi') {
                    $simpul[0]['simpulan'] = 'porsi yang sama di daftar pemegang saham';
                }
            }
            $jalur[] = [
                'kunci' => $gabungan ?? [(string) $kunci], 'masuk_porsi' => $persen !== null, 'jenis' => 'ubo', 'persen' => $persen === null ? null : round($persen, 4),
                'asal' => $persen === null ? null : $asal, 'simpul' => $simpul, 'ubo' => $orang, 'catatan' => $catatan,
            ];
        }

        return $jalur;
    }

    /**
     * Pemegang yang ditandai pengendali di LBRE tetapi tidak disebut di tabel UBO.
     * Kalau induknya emiten yang UBO-nya orang yang sama, porsinya ikut dihitung dan diberi tanda simpulan.
     */
    private function jalurPengendali(array $daftar, array $ada, array $baris, array $lewati): array
    {
        $dipakai = array_merge(...array_column($ada, 'kunci') ?: [[]]);
        $sisa = array_filter($daftar, fn ($h, $k) => $h['pengendali'] !== null && $h['persen'] >= 1 && !in_array((string) $k, $dipakai, true), ARRAY_FILTER_USE_BOTH);
        if (array_filter($sisa, fn ($h) => $h['pengendali'] === 'pengendali') || $ada) {
            $sisa = array_filter($sisa, fn ($h) => $h['pengendali'] === 'pengendali' || $h['persen'] >= 25);
        }
        $orang = array_values(array_unique(array_column($baris, 'nama')));

        $jalur = [];
        foreach ($sisa as $kunci => $h) {
            $simpul = $this->telusuri($h['nama'], $orang, $lewati, $bertemu);
            $diri = array_values(array_filter($baris, fn ($b) => self::orangSama(self::kunciOrang($h['nama']), [self::kunciOrang($b['nama'])])));
            if ($diri) {
                $simpul = [];
                $bertemu = [['nama' => $diri[0]['nama'], 'ket' => $diri[0]['ket']]];
            }
            $jalur[] = [
                'kunci' => [(string) $kunci], 'masuk_porsi' => (bool) $bertemu, 'jenis' => $h['pengendali'], 'persen' => round($h['persen'], 4),
                'asal' => $h['asal'], 'simpul' => $simpul, 'ubo' => $bertemu, 'periode' => $h['periode'],
                'catatan' => $bertemu && !$diri ? 'Jalur ini tidak ada di tabel UBO, disambung dari LBRE induknya.' : null,
            ];
        }

        return $jalur;
    }

    /**
     * Rantai dari pemegang langsung ke atas, selama induknya emiten atau anak usaha emiten.
     * Sambungan antar dokumen adalah simpulan, jadi tiap simpulnya membawa keterangan asalnya.
     * Kalau induknya punya beberapa jalur ke pemilik manfaat yang dicari, jalurnya ditaruh di `cabang` simpul terakhir.
     *
     * @param string[] $orang pemilik manfaat yang dicari di ujungnya; kosong berarti cukup ikuti pengendalinya
     * @param array|null $bertemu diisi pemilik manfaat yang sama di LBRE induk
     */
    private function telusuri(string $nama, array $orang, array $lewati, ?array &$bertemu = null): array
    {
        $bertemu = [];
        $kode = $this->kodeEmiten($nama);
        $rantai = [['nama' => $kode ? $this->namaEmiten[$kode] : self::rapi($nama), 'kode' => $kode, 'persen' => null, 'di' => null, 'simpulan' => null]];
        if (!$kode && ($induk = $this->indukDari($nama, $lewati, $orang))) {
            $kode = $induk['code'];
            $rantai[] = ['nama' => $this->namaEmiten[$kode], 'kode' => $kode, 'persen' => $induk['pct'], 'di' => self::rapi($nama), 'simpulan' => 'daftar anak usaha '.$kode];
        }
        if (!$kode || in_array($kode, $lewati, true) || count($lewati) > self::LAPIS_MAKS) {
            return $rantai;
        }

        $atas = $this->jalur($kode, [...$lewati, $kode]);
        if ($orang) {
            $kunciOrang = array_map([self::class, 'kunciOrang'], $orang);
            // Induk yang tabel UBO-nya kosong bisa tetap menandai orangnya sebagai pengendali.
            $atas = array_map(function ($j) use ($kunciOrang) {
                $n = $j['simpul'][0]['nama'] ?? '';
                if (!$j['ubo'] && count($j['simpul']) === 1 && self::orangSama(self::kunciOrang($n), $kunciOrang)) {
                    $j = ['simpul' => [], 'ubo' => [['nama' => $n, 'ket' => null]]] + $j;
                }

                return $j;
            }, $atas);
            $atas = array_filter($atas, function ($j) use ($kunciOrang, &$bertemu) {
                $sama = array_filter($j['ubo'], fn ($o) => self::orangSama(self::kunciOrang($o['nama']), $kunciOrang));
                foreach ($sama as $o) {
                    $bertemu[self::kunciOrang($o['nama'])] ??= $o;
                }

                return (bool) $sama;
            });
        } else {
            $atas = array_filter($atas, fn ($j) => $j['jenis'] === 'pengendali');
        }
        $bertemu = array_values($bertemu);
        $besar = array_values(array_filter($atas, fn ($j) => ($j['persen'] ?? 0) >= 1));
        $atas = $besar ?: array_values($atas);
        $dari = 'LBRE '.$kode.' '.($this->terbaru($kode)['period'] ?? '');

        if (count($atas) === 1) {
            $j = $atas[0];
            if (!$j['simpul']) {
                $rantai[count($rantai) - 1]['ubo_persen'] = $j['persen'];
            }
            foreach ($j['simpul'] as $i => $n) {
                if ($i === 0) {
                    $n = ['persen' => $j['persen'], 'di' => $kode, 'simpulan' => $dari] + $n;
                }
                $rantai[] = $n;
            }
        } elseif ($atas) {
            // Cukup satu tingkat: cabang di dalam cabang tidak ditulis lagi.
            $rantai[count($rantai) - 1]['cabang'] = array_map(function ($j) {
                foreach ($j['simpul'] as $i => $n) {
                    unset($j['simpul'][$i]['cabang']);
                }

                return ['persen' => $j['persen'], 'simpul' => $j['simpul'], 'ubo' => $j['ubo']];
            }, $atas);
            $rantai[count($rantai) - 1]['cabang_dari'] = $dari;
        }

        return $rantai;
    }

    private function kodeEmiten(string $nama): ?string
    {
        $k = self::kunci($nama);
        if (isset($this->kodeDariNama[$k])) {
            return $this->kodeDariNama[$k];
        }
        // Salah ketik kecil hanya diterima kalau namanya memang ditulis sebagai perusahaan terbuka.
        if (preg_match('/\btbk\b/iu', $nama) && strlen($k) >= 8) {
            foreach ($this->kodeDariNama as $lain => $kode) {
                if (abs(strlen($lain) - strlen($k)) <= 2 && levenshtein($lain, $k) <= 2) {
                    return $kode;
                }
            }
        }

        return null;
    }

    /** Emiten yang mencatat perusahaan ini sebagai anak usaha dengan porsi di atas 50%. */
    private function indukDari(string $nama, array $lewati, array $orang): ?array
    {
        $k = self::kunci($nama);
        $calon = array_values(array_filter($this->anakUsaha, fn ($a) => ($a['pct'] ?? 0) > 50 && isset($this->namaEmiten[$a['code']])
            && !in_array($a['code'], $lewati, true) && self::kunci($a['name']) === $k));
        if (!$calon) {
            return null;
        }
        $langsung = array_values(array_filter($calon, fn ($a) => ($a['relation'] ?? null) === 'langsung'));
        $calon = $langsung ?: $calon;
        $kunciOrang = array_map([self::class, 'kunciOrang'], $orang);
        // Kalau beberapa emiten mencatatnya (induk dan induk di atasnya), pilih yang UBO-nya orang yang sama.
        foreach (count($calon) > 1 ? $calon : [] as $c) {
            $lapor = $this->terbaru($c['code']);
            foreach ($lapor ? $this->barisUbo($lapor)[0] : [] as $b) {
                if (self::orangSama(self::kunciOrang($b['nama']), $kunciOrang)) {
                    return $c;
                }
            }
        }

        return count($calon) === 1 ? $calon[0] : null;
    }

    // -------------------------------------------------------------- pencocokan

    /** @return array{0:array,1:?string,2:?string} baris (arahnya sudah dibetulkan), kunci pemegang, cara cocoknya */
    private function tautkan(array $b, array $daftar): array
    {
        if ($b['lewat'] !== null) {
            // Beberapa emiten menukar kolomnya: pemegang ditulis sebagai pemilik manfaat, orangnya di kolom pemegang.
            if (preg_match(self::BADAN, $b['nama']) && !preg_match(self::BADAN, $b['lewat'])
                && ($k = $this->cari($daftar, $b['nama'], $b['persen'])) !== null) {
                return [['nama' => self::rapi($b['lewat']), 'ket' => null, 'lewat' => $b['nama'], 'persen' => $b['persen']], $k, 'nama'];
            }
            if (($k = $this->cari($daftar, $b['lewat'], $b['persen'])) !== null) {
                return [$b, $k, 'nama'];
            }
        } elseif (($k = $this->cari($daftar, $b['nama'], $b['persen'])) !== null) {
            return [$b, $k, 'nama'];
        }

        // Namanya tidak ketemu, tetapi tepat satu pemegang porsinya sama persis.
        if (($b['persen'] ?? 0) >= 5) {
            $sama = array_keys(array_filter($daftar, fn ($h) => abs($h['persen'] - $b['persen']) <= 0.011));
            if (count($sama) === 1) {
                return [$b, (string) $sama[0], 'porsi'];
            }
        } elseif (($b['persen'] ?? 0) >= 1) {
            // Porsi kecil lebih sering kebetulan sama, jadi minimal satu katanya juga harus sama: "Adi Hariyono" dan "ADI HARYONO".
            $kata = self::kataNama($b['lewat'] ?? $b['nama']);
            $sama = array_keys(array_filter($daftar, fn ($h) => abs($h['persen'] - $b['persen']) <= 0.011));
            if (count($sama) === 1 && array_intersect($kata, self::kataNama($daftar[$sama[0]]['nama']))) {
                return [$b, (string) $sama[0], 'nama'];
            }
        }

        return [$b, null, null];
    }

    /** @return string[] kata yang membedakan satu nama dari nama lain */
    private static function kataNama(string $nama): array
    {
        return array_filter(explode(' ', self::kunciOrang($nama)), fn ($k) => mb_strlen($k) >= 3
            && !preg_match('/^(INDONESIA|INVESTAMA|INVESTMENTS?|INVESTINDO|HOLDINGS?|CAPITAL|GROUP|JAYA|UTAMA|MANDIRI|PERSADA|LIMITED|LTD|PTE)$/u', $k));
    }

    /** Yang satu Sdn Bhd, yang lain jelas-jelas berbentuk badan lain. */
    private static function beda(string $a, string $b): bool
    {
        return preg_match('/\bSDN\b/iu', $a) && !preg_match('/\bSDN\b/iu', $b) && preg_match('/\b(PT|TBK|PTE|PRIVATE|LTD|LIMITED|INC|LLC)\b/iu', $b);
    }

    private function cari(array $daftar, string $nama, ?float $persen, ?string $asal = null): ?string
    {
        $k = self::kunci($nama);
        $orang = self::kunciOrang($nama);
        $badan = (bool) preg_match(self::BADAN, $nama);
        $calon = [];
        foreach ($daftar as $kunci => $h) {
            if ($asal !== null && $h['asal'] !== $asal) {
                continue;
            }
            $lain = (string) $kunci;
            if ($lain === $k) {
                $skor = 3;
            } elseif (!$badan && self::orangSama($orang, [self::kunciOrang($h['nama'])])) {
                $skor = 2.5;
            } elseif (min(strlen($k), strlen($lain)) >= 12 && levenshtein(substr($k, 0, 200), substr($lain, 0, 200)) <= (strlen($k) >= 20 ? 2 : 1)) {
                $skor = 2;
            } elseif (min(strlen($k), strlen($lain)) >= 6 && (str_starts_with($lain, $k) || str_starts_with($k, $lain))) {
                $skor = 1;
            } elseif ($badan && min(strlen($k), strlen($lain)) >= 10 && (str_contains($k, $lain) || str_contains($lain, $k))) {
                $skor = 0.5;
            } else {
                continue;
            }
            // "X Sdn Bhd" dan "X Pte Ltd" (atau PT, Ltd) perusahaan yang berbeda, walau sisa namanya sama.
            if ($skor <= 1 && (self::beda($nama, $h['nama']) || self::beda($h['nama'], $nama))) {
                continue;
            }
            // "Broker X A/C PT Y": rekening X di KSEI bisa berisi saham banyak nasabah, jadi porsinya harus cocok.
            if ($skor <= 1 && $persen && preg_match('/\bA\/C\b/iu', $nama) && !self::dekat([$persen], $h['persen'])) {
                continue;
            }
            $calon[] = [$skor, -abs($h['persen'] - ($persen ?? $h['persen'])), $lain];
        }
        if (!$calon) {
            return null;
        }
        rsort($calon);

        return $calon[0][2];
    }

    /** @param float[] $tulis */
    private static function dekat(array $tulis, float $persen): bool
    {
        foreach ($tulis as $p) {
            if (abs($p - $persen) <= max(1.0, $persen * 0.05)) {
                return true;
            }
        }

        return false;
    }

    /** @param string[] $lain kunci orang */
    private static function orangSama(string $a, array $lain): bool
    {
        $x = explode(' ', $a);
        foreach ($lain as $b) {
            if ($a !== '' && $a === $b) {
                return true;
            }
            $y = explode(' ', $b);
            $irisan = count(array_intersect($x, $y));
            if ($irisan >= 2 && $irisan === min(count($x), count($y))) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------- teks

    public static function kunci(string $nama): string
    {
        $s = mb_strtoupper($nama);
        $s = preg_replace('/\((PERSERO|PERSEROAN TERBATAS|PERSEROAN|TBK)\)/u', ' ', $s);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        // Pte Ltd dan Private Limited sebutan yang sama. Sdn Bhd dibiarkan, karena "X Pte Ltd" dan "X Sdn Bhd" perusahaan yang berbeda.
        $s = preg_replace('/\bPRIVATE\s+(LIMITED|LTD)\b/u', ' ', $s);
        $s = preg_replace('/\b(PT|TBK|PERSERO|PERSEROAN|PERUSAHAAN|LIMITED|LTD|PTE|PTELTD|CORP|INC|CV|REGISTRAR)\b/u', ' ', $s);

        return preg_replace('/\s+/u', '', $s);
    }

    private static function kunciOrang(string $nama): string
    {
        $s = mb_strtoupper(preg_replace('/\(.*?\)|\s+-\s+.*$|\b(selaku|melalui|sebagai)\b.*$/iu', ' ', $nama));
        $s = preg_replace("/['’`]/u", '', $s);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        $s = preg_replace('/\b(BAPAK|BPK|BP|IBU|TN|NY|NYONYA|TUAN|MR|MRS|MS|DR|DRA|DRS|IR|PROF|HAJI|HJ|H|SH|SE|MM|MBA|MSI|AK|SKH|CN|PT|TBK|DATO|DATUK|TAN SRI|SRI|KELUARGA)\b/u', ' ', $s);
        $kata = array_unique(array_filter(explode(' ', $s)));
        sort($kata);

        return implode(' ', $kata) ?: self::kunci($nama);
    }

    private static function bersih(string $s): string
    {
        // Nomor rekening di belakang nama tidak ikut: "TIGADARI FIESTA .PT - BD001T14600143".
        $s = preg_replace('/\s*-\s*(?=\w*\d{4})[A-Z]{0,6}\d[\w-]{5,}$/iu', '', trim(preg_replace('/\s+/u', ' ', $s)));

        return trim($s, " \t\n\r'*;,");
    }

    /** Nama pemilik manfaat tanpa rujukan, tanda catatan kaki, dan potongan alamat yang ikut terbaca. Kosong kalau bukan nama. */
    private static function namaTanpaAlamat(string $nama, array $semua): string
    {
        $s = self::bersih(preg_replace('/\((?:mohon\s+)?merujuk[^)]*\)/iu', '', $nama));
        $s = self::bersih(preg_replace('/[*]+\)?$/u', '', $s));
        $s = self::bersih(preg_replace('/^(?:Bapak|Bpk|Bp|Ibu|Mr|Tn|Tuan)\b\.?\s*/iu', '', $s));
        // Kolom alamat menempel di nama: buang mulai tanda jalan, kota, atau isian "Ya/Tidak".
        $tanda = '/\s+(?:Jl\b|Jln\b|Jalan\b|Gedung\b|Kel\.|Kec\.|Kab\.|RT\b|RW\b|(?:Kota\s+)?(?:Jakarta|Surabaya|Bandung|Tangerang|Bekasi|Bogor|Depok|Semarang|Medan|Denpasar|Makassar)\b[^()]*?(?:,|\bTidak\b|\bYa\b)|(?:Tidak|Ya)\s+(?:PT|CV)\b).*$/u';
        if (preg_match($tanda, $s)) {
            $s = self::bersih(preg_replace($tanda, '', $s));
            foreach ($semua as $lain) {
                if ($lain !== $nama && mb_strlen($lain) >= 5 && !preg_match($tanda, $lain) && str_starts_with(mb_strtolower($s), mb_strtolower($lain))) {
                    $s = self::bersih($lain);
                }
            }
        }

        return preg_match(self::BUKAN_NAMA, $s) ? '' : self::rapi($s);
    }

    /**
     * "Henry Suparman - Direktur PT X" jadi nama dan keterangannya. "PT X: Budi, Ani" jadi "Budi, Ani" kalau PT X memang pemegangnya.
     *
     * @return array{0:string,1:?string}
     */
    private static function pisahJabatan(string $nama, string $lewat): array
    {
        if (preg_match('/^(.+?)\s*:\s*(.+)$/u', $nama, $m) && self::kunci($m[1]) === self::kunci($lewat)) {
            $nama = self::bersih($m[2]);
        }
        $nama = self::bersih(preg_replace('/,\s*UBO\s*:.*$/iu', '', $nama));
        if (preg_match('/^([^()]*'.trim(self::PENGURUS, '/iu').'[^()]*)\(([^()]+)\)$/iu', $nama, $m)) {
            return [self::bersih($m[2 + 1] ?? $m[2]), self::bersih($m[1])];
        }
        if (preg_match('/^(.+?)(?:\s+-\s+|,\s+|\s+selaku\s+|\s+sebagai\s+|\s*\()([^()]*'.trim(self::PENGURUS, '/iu').'.*?)\)?$/iu', $nama, $m)) {
            return [self::bersih($m[1]), self::bersih($m[2])];
        }

        if (preg_match('/^(.{4,}?)\s*\(((?=.*(?:%|,|melalui|dimana|secara|direktur)).+)\)$/iu', $nama, $m)) {
            return [self::bersih($m[1]), self::bersih($m[2])];
        }

        return [rtrim($nama, '. ') === $nama ? $nama : (preg_match('/\b\p{L}\.$/u', $nama) ? $nama : rtrim($nama, '. ')), null];
    }

    /** NAMA HURUF BESAR jadi Nama Huruf Besar; singkatan badan usaha dibiarkan. */
    public static function rapi(string $nama): string
    {
        $nama = self::bersih(preg_replace('/\bPT\.\s*/iu', 'PT ', $nama));
        $nama = preg_replace('/^Perusahaan Perseroan \(Persero\) (PT .+)$/iu', '$1 (Persero)', $nama);
        $nama = preg_replace('/\b(Tbk)\.$/iu', '$1', $nama);
        // KSEI menulis "KREASI JASA PERSADA, PT".
        $nama = preg_replace('/^(?!PT\b)(.*?)[\s,.]+(PT)\.?$/iu', '$2 $1', preg_replace('/^(PT\b.*?)[\s,]+PT\.?$/iu', '$1', $nama));
        $nama = preg_replace('/^(PT .*?)\s*,\s*(TBK)$/iu', '$1 $2', $nama);
        if (preg_match('/\p{Ll}/u', preg_replace('/\b(Tbk|Ltd|Pte|dan|Persero)\b/u', '', $nama))) {
            return $nama;
        }

        return self::hurufAwal(preg_replace_callback('/[\p{L}\p{N}\'’]+/u', function ($m) {
            $w = mb_strtoupper($m[0]);
            if (preg_match('/^(PT|CV|SH|SE|MM|MBA|AG|SA|NV|BV|LP|LLC|SPC|VCC|HK|UBO|BUMN|BP|BPI|DKI|RI|UBS|MNC|SCG|MUFG|CGI|CIMB|UOB|CGS|KGI|BNP|APP|HSBC|DBS|OCBC|RHB|ING|AIA|II|III|IV)$/', $w) || !preg_match('/[AEIOUY]/', $w)) {
                return in_array($w, ['LTD', 'TBK', 'DR', 'DRS', 'IR', 'BHD', 'SDN', 'PTY'], true) ? mb_convert_case($w, MB_CASE_TITLE) : $w;
            }

            if (in_array($w, ['OF', 'AND', 'DAN', 'THE'], true) && $m[0] !== '') {
                return mb_strtolower($w);
            }

            return mb_strtoupper(mb_substr($w, 0, 1)).mb_strtolower(mb_substr($w, 1));
        }, $nama));
    }

    private static function hurufAwal(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private static function angka(mixed $v): ?float
    {
        $s = trim(str_replace(['%', ' '], '', (string) $v));
        if ($s === '' || !preg_match('/^\d+(?:[.,]\d+)?(?:e-?\d+)?$/i', $s)) {
            return null;
        }
        $n = (float) str_replace(',', '.', $s);

        return $n > 0 && $n <= 100 ? $n : null;
    }

    private static function persenTeks(float $p): string
    {
        return rtrim(rtrim(number_format($p, 4, ',', '.'), '0'), ',').'%';
    }
}
