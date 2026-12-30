<?php

namespace App\Services\MyAvenir;

use App\Models\User;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Alat yang boleh dipilih AI. Semuanya cuma membaca, lewat pembaca data yang sama dengan panel di halaman, dan hak akunnya diperiksa lagi tiap dipanggil.
 * Angkanya sudah ditulis dengan satuan dan tanggal, jadi model tinggal menyalin. Yang tidak ada dikatakan tidak ada.
 */
class AlatBaca
{
    private const PERIODE = 'Hari atau rentang apa adanya dari pengguna, misalnya Senin kemarin, minggu lalu, 3 bulan, sejak awal tahun, atau 2026-12-28. Kosongkan untuk sesi terakhir';

    /** nama => [keterangan untuk model, isian, tulisan selagi menunggu]. Isian yang diawali tanda tanya boleh dikosongkan. */
    private const ALAT = [
        'cari_emiten' => ['Mencari kode emiten dari nama perusahaan atau kode yang kurang jelas.', ['kata' => 'Nama atau kode yang dicari'], 'Mencari emiten'],
        'ringkasan_emiten' => ['Harga penutupan, laporan kuartal terakhir, RSI, dan pemegang terbesar satu emiten. Pakai ini untuk pertanyaan umum.', ['kode' => null], 'Membaca ringkasan'],
        'keuangan' => ['Pendapatan, laba, dan margin sampai 8 kuartal terakhir, dengan perubahan dibanding kuartal yang sama tahun lalu (yoy).', ['kode' => null], 'Membaca laporan keuangan'],
        'teknikal' => ['Harga penutupan, rata-rata bergerak, RSI, MACD, ATR, volume, support, dan resistance.', ['kode' => null], 'Membaca teknikal'],
        'pemegang_saham' => ['Daftar pemegang saham terbesar.', ['kode' => null], 'Membaca pemegang saham'],
        'flow' => ['Beli atau jual bersih big money, broker asing, dan broker ritel di sesi terakhir, dan big money lima sesi terakhir.', ['kode' => null], 'Membaca flow'],
        'riset' => ['Judul riset dan artikel Avenir yang sudah terbit untuk satu emiten.', ['kode' => null], 'Membaca daftar riset'],
        'makro' => ['Angka makro Indonesia dan global terakhir, dengan angka sebelumnya.', [], 'Membaca angka makro'],
        'screening' => ['Menyaring dan mengurutkan seluruh pasar. Pakai untuk saham menarik, top gainer atau loser, asing atau broker borong apa, breakout, RSI rendah, PER kecil, dan sejenisnya. Kosongkan yang tidak diminta; tanpa isian apa pun kriteria bawaannya dipakai.', [
            '?gaya' => 'Salah satu: menarik, naik, turun, teraktif, volume, asing_beli, asing_jual, broker_beli, broker_jual, breakout, tren_naik, oversold, overbought, rasio_rendah, tumbuh, roe_tinggi, terbesar',
            '?saringan' => 'Kriteria sendiri dipisah titik koma. Kolom: ubah, harga, nilai, volume (kali rata-rata), asing, broker, rsi, macd, ma20, ma50, ma200, breakout, per, pbv, roe, laba_yoy, pendapatan_yoy, kapitalisasi. Contoh: per < 15; roe > 15; harga > ma20; nilai > 10 B',
            '?urut' => 'Kolom untuk mengurutkan, misalnya roe terbesar', '?sektor' => 'Nama sektor, misalnya perbankan', '?indeks' => 'LQ45, IDX30, atau syariah', '?periode' => self::PERIODE, '?jumlah' => 'Banyaknya emiten, paling banyak 15'], 'Menyaring seluruh pasar'],
        'pasar' => ['Keadaan pasar satu hari atau satu rentang: IHSG, jumlah emiten naik dan turun, nilai transaksi, net asing, dan emiten dengan kenaikan, penurunan, dan aliran asing terbesar.', ['?periode' => self::PERIODE], 'Membaca keadaan pasar'],
        'sektor' => ['Perubahan harga semua sektor, atau emiten terbesar di satu sektor.', ['?sektor' => 'Nama sektor. Kosongkan untuk semua sektor', '?periode' => self::PERIODE], 'Membaca sektor'],
        'broker' => ['Broker pembeli dan penjual bersih terbesar. Isi kode untuk satu emiten, isi broker untuk melihat emiten yang dibeli dan dijual broker itu, atau kosongkan keduanya untuk seluruh pasar.', ['?kode' => null, '?broker' => 'Kode dua huruf atau nama broker, misalnya YP atau Mandiri', '?periode' => self::PERIODE], 'Membaca broker'],
        'bandingkan' => ['Membandingkan 2 sampai 6 emiten: harga, perubahan sehari, sebulan, dan sejak awal tahun, PER, PBV, ROE, pertumbuhan laba, RSI, dan net asing.', ['kode_emiten' => 'Kode dipisah koma, misalnya BBCA, BBRI, BMRI'], 'Membandingkan emiten'],
        'kinerja_harga' => ['Perubahan harga, tertinggi, terendah, dan net asing satu emiten di hari atau rentang tertentu.', ['kode' => null, '?periode' => self::PERIODE], 'Membaca riwayat harga'],
        'rasio' => ['PER, PBV, ROE, kapitalisasi pasar, dan nilai tengah sektornya.', ['kode' => null], 'Menghitung rasio'],
        'berita' => ['Judul berita terbaru di Avenir, untuk satu emiten atau semuanya, ditambah riset dan artikel Avenir terbaru.', ['?kode' => null], 'Membaca berita'],
        'kalender' => ['Jadwal rilis makro tiga hari ke belakang sampai tiga minggu ke depan.', [], 'Membaca kalender'],
        'profil' => ['Bidang usaha, sektor, papan, tanggal tercatat, direksi, dan komisaris satu emiten.', ['kode' => null], 'Membaca profil'],
        'watchlist' => ['Watchlist pengguna ini, dengan harga penutupan terakhirnya.', [], 'Membaca watchlist'],
        'hitung' => ['Menghitung selisih, perubahan persen, atau perbandingan dua angka dari hasil alat lain. Tulis angkanya persis seperti di hasil alat, lengkap dengan satuannya.', ['dari' => 'Angka pertama, misalnya Rp1,03 T', 'ke' => 'Angka kedua', 'cara' => 'selisih, persen, atau kali'], 'Menghitung'],
    ];

    private const PASAR = ['screening', 'pasar', 'sektor', 'broker', 'bandingkan', 'kinerja_harga', 'rasio', 'berita', 'kalender', 'profil'];

    private const PANEL = ['ringkasan_emiten' => 'fundamental', 'keuangan' => 'fundamental', 'teknikal' => 'teknikal', 'pemegang_saham' => 'kepemilikan', 'flow' => 'flow', 'riset' => 'riset'];

    public function __construct(private DataAvenir $data, private DataMakro $makro, private DataRiset $riset, private AlatPasar $pasar) {}

    /** Daftar emiten dari alat yang terakhir dipakai, untuk kartu di bawah jawabannya. Sesudah diambil dikosongkan. */
    public function kartu(): ?array
    {
        [$k, $this->pasar->kartu] = [$this->pasar->kartu, null];

        return $k;
    }

    public static function daftar(): array
    {
        return array_map(fn ($n, $x) => ['type' => 'function', 'function' => ['name' => $n, 'description' => $x[0], 'parameters' => [
            'type' => 'object', 'properties' => (object) collect($x[1])->mapWithKeys(fn ($v, $k) => [ltrim($k, '?') => ['type' => 'string', 'description' => $v ?? 'Kode saham empat huruf, misalnya SIDO']])->all(), 'required' => array_values(array_filter(array_keys($x[1]), fn ($k) => $k[0] !== '?')), 'additionalProperties' => false,
        ]]], array_keys(self::ALAT), self::ALAT);
    }

    public static function tahap(string $nama, array $x): string
    {
        return (self::ALAT[$nama][2] ?? 'Membaca data').rtrim(array_key_exists('kode', self::ALAT[$nama][1] ?? []) || array_key_exists('?kode', self::ALAT[$nama][1] ?? []) ? ' '.substr(preg_replace('/[^A-Z]/', '', strtoupper((string) ($x['kode'] ?? ''))), 0, 4) : '');
    }

    /** @param  list<array>  $rujukan  asal tiap data yang dibaca, ditulis di bawah jawabannya */
    public function jalankan(User $u, string $nama, array $x, array &$rujukan, PenjagaJawaban $penjaga): array
    {
        if (! DataAvenir::boleh($u) || ! isset(self::ALAT[$nama])) {
            return ['tidak_ada' => 'Alat ini tidak bisa dipakai.'];
        }
        $x = array_map(fn ($v) => trim((string) $v), $x);
        $kode = null;
        if (array_key_exists('kode', self::ALAT[$nama][1]) || ($x['kode'] ?? '') !== '') {
            $kode = strtoupper(preg_replace('/\.JK$/i', '', $x['kode'] ?? ''));
            if ($this->data->nama($kode) === null) {
                return ['tidak_ada' => 'Kode itu tidak ada di daftar Avenir. Kalau salah satu yang mirip jelas maksudnya, pakai itu dan sebutkan. Kalau tidak, coba cari_emiten.', 'mirip' => $this->data->mirip($kode)];
            }
        }

        if (in_array($nama, self::PASAR, true)) {
            try {
                [$o, $asal] = $this->pasar->jalankan($nama, $x, $kode);
            } catch (Throwable $e) {
                report($e);

                return ['tidak_ada' => 'Bagian ini gagal dibaca. Bilang gagal dibaca, bukan tidak ada, dan pakai alat lain yang masih bisa menjawab sebagian.'];
            }
            if ($asal && ! in_array($asal[0], array_column($rujukan, 'nama'), true)) {
                $rujukan[] = ['nama' => $asal[0], 'per' => $asal[1], 'panel' => $kode ? 'teknikal' : null, 'kode' => $kode];
            }

            return $o;
        }

        return match ($nama) {
            'cari_emiten' => ['hasil' => ($c = mb_substr($x['kata'] ?? '', 0, 40)) === '' ? [] : ($this->data->cari($c) ?: $this->data->mirip($c))],
            'ringkasan_emiten' => $this->ringkasan($kode, $rujukan),
            'keuangan' => $this->keuangan($this->tandai($rujukan, $kode, 'Keuangan', 'fundamental', $this->data->fundamental($kode))),
            'teknikal' => $this->teknikal($this->tandai($rujukan, $kode, 'Teknikal', 'teknikal', $this->data->teknikal($kode))),
            'pemegang_saham' => $this->pemegang($this->tandai($rujukan, $kode, 'Pemegang saham', 'kepemilikan', $this->data->kepemilikan($kode))),
            'flow' => $this->flow($this->tandai($rujukan, $kode, 'Flow', 'flow', $this->data->flow($kode))),
            'riset' => $this->tulisan($this->tandai($rujukan, $kode, 'Riset', 'riset', $this->riset->untuk($u, $kode))),
            'makro' => $this->makro($rujukan),
            'watchlist' => ($w = $this->data->pantauan($u)) ? ['emiten' => array_map(fn ($e) => ['kode' => $e['kode'], 'nama' => $e['nama']] + $this->harga($e['harga']), array_slice($w, 0, 25))] : ['tidak_ada' => 'Watchlist-nya masih kosong.'],
            'hitung' => $this->hitung($x, $penjaga),
        };
    }

    /** Mencatat asal datanya sekali saja, lalu meneruskan datanya */
    private function tandai(array &$rujukan, string $kode, string $nama, string $panel, array $d): array
    {
        if (! $d['kosong'] && ! in_array([$panel, $kode], array_map(fn ($r) => [$r['panel'], $r['kode']], $rujukan), true)) {
            $rujukan[] = ['nama' => "$nama $kode", 'per' => $d['per'] ?? null, 'panel' => $panel, 'kode' => $kode];
        }

        return $d;
    }

    private static function kosong(array $d): ?array
    {
        return $d['kosong'] ? ['kode' => $d['kode'], 'tidak_ada' => $d['kosong']] : null;
    }

    private static function persen(?float $x, int $d = 1, bool $tanda = false): ?string
    {
        return $x === null ? null : ($tanda && $x > 0 ? '+' : '').DataContoh::angka($x, $d).'%';
    }

    private function harga(array $h): array
    {
        return $h['kosong'] ? ['tidak_ada' => $h['kosong']] : array_filter(['harga_penutupan' => 'Rp'.DataContoh::angka($h['harga'], 0), 'perubahan_dari_sesi_sebelumnya' => self::persen($h['ubah'], 2, true), 'data' => $h['per'], 'catatan' => $h['catatan'] ?? null]);
    }

    private function ringkasan(string $kode, array &$rujukan): array
    {
        $d = $this->data->emiten($kode);
        $k = $this->keuangan($this->tandai($rujukan, $kode, 'Keuangan', 'fundamental', $d['fundamental']));
        $t = $this->tandai($rujukan, $kode, 'Teknikal', 'teknikal', $d['teknikal']);
        $p = $this->pemegang($this->tandai($rujukan, $kode, 'Pemegang saham', 'kepemilikan', $d['kepemilikan']));

        return ['kode' => $kode, 'nama' => $d['nama'], 'harga' => $this->harga($d['harga']), 'rsi_14' => isset($t['ukuran']['rsi14']) ? DataContoh::angka($t['ukuran']['rsi14']['v']) : 'belum ada',
            'kuartal_terakhir' => isset($k['kuartal']) ? Arr::last($k['kuartal']) + ['sumber' => $k['sumber']] : $k, 'pemegang_terbesar' => isset($p['pemegang']) ? ['pemegang' => array_slice($p['pemegang'], 0, 2)] + Arr::only($p, ['data', 'catatan']) : $p];
    }

    private function keuangan(array $d): array
    {
        if ($x = self::kosong($d)) {
            return $x;
        }
        $q = collect($d['kuartal']);
        $uang = fn (?float $v) => AgenAvenir::uang($v, $d['satuan']);
        // Perubahan dari angka minus atau nol tidak punya arti
        $yoy = fn (?float $kini, ?float $lalu) => $kini === null || $lalu === null || $lalu <= 0 ? null : self::persen(($kini / $lalu - 1) * 100, 1, true);

        return ['kode' => $d['kode'], 'sumber' => $d['sumber'], 'data' => $d['per'], 'kuartal' => $q->map(function ($x) use ($q, $uang, $yoy) {
            $l = $q->first(fn ($y) => $y['q'] === $x['q'] && $y['tahun'] === $x['tahun'] - 1);

            return array_filter(['periode' => $x['periode'], 'pendapatan' => $uang($x['pendapatan']), 'pendapatan_yoy' => $yoy($x['pendapatan'], $l['pendapatan'] ?? null), 'laba_kotor' => $uang($x['laba_kotor']), 'laba_usaha' => $uang($x['laba_usaha']),
                'laba_bersih' => $uang($x['laba_bersih']), 'laba_bersih_yoy' => $yoy($x['laba_bersih'], $l['laba_bersih'] ?? null), 'margin_kotor' => self::persen($x['margin_kotor']), 'margin_bersih' => self::persen($x['margin_bersih'])], fn ($v) => $v !== null);
        })->all()] + array_filter(['catatan' => $d['catatan'] ?? null]);
    }

    private function teknikal(array $d): array
    {
        if ($x = self::kosong($d)) {
            return $x;
        }
        $tulis = fn (array $u) => match ($u['j'] ?? 'harga') {
            'harga' => 'Rp'.DataContoh::angka($u['v'], 0), 'persen', 'lebar', 'porsi' => self::persen($u['v'], 2), 'uang' => AgenAvenir::bersih($u['v']), default => DataContoh::angka($u['v'], 2)
        };
        $baris = fn (?array $x) => collect($x ?? [])->mapWithKeys(fn ($u) => [$u['l'] => $tulis($u)])->all();

        return array_filter(['kode' => $d['kode'], 'harga' => $this->harga($d), 'indikator' => $baris($d['ukuran']), 'level' => collect($d['level'] ?? [])->map(fn ($l, $k) => (str_starts_with($k, 'S') ? 'support' : 'resistance')." $k Rp".DataContoh::angka($l['v'], 0)." ({$l['l']})")->values()->all(),
            'tidak_ada' => $d['tanpa_indikator'] ? "Indikatornya tidak dihitung: {$d['tanpa_indikator']}." : null, 'sumber' => $d['sumber']]);
    }

    private function pemegang(array $d): array
    {
        return self::kosong($d) ?? array_filter(['kode' => $d['kode'], 'pemegang' => array_map(fn ($p) => ['nama' => $p['nama'], 'porsi' => self::persen($p['persen'], 2), 'asal' => $p['asing'] ? 'asing' : 'lokal'], $d['pemegang']),
            'tidak_tercatat_di_daftar' => self::persen($d['sisa'], 2), 'sumber' => $d['sumber'], 'data' => $d['per'], 'catatan' => $d['catatan'], 'batas' => 'Daftarnya tidak mencakup semua saham, jadi sisanya bukan ukuran berapa yang beredar bebas.']);
    }

    private function flow(array $d): array
    {
        if ($x = self::kosong($d)) {
            return $x;
        }
        $s = $d['sesi'];

        return ['kode' => $d['kode'], 'sesi' => DataAvenir::tanggal($d['tanggal']), 'cakupan' => 'semua pasar termasuk nego', 'big_money' => AgenAvenir::bersih($s['n']), 'jumlah_broker_big_money' => $s['broker'], 'broker_asing' => AgenAvenir::bersih($s['as']), 'broker_ritel' => AgenAvenir::bersih($s['ri']),
            'big_money_lima_sesi' => array_map(fn ($g) => DataAvenir::tanggal($g['d']).': '.AgenAvenir::bersih($g['nb'] ? (float) $g['n'] : null), array_slice($d['isi']['grup'], -5)), 'sumber' => $d['sumber']];
    }

    /** Judul saja untuk tulisan premium. Nama penulis dan isi tulisannya tidak dikirim. */
    private function tulisan(array $d): array
    {
        return self::kosong($d) ?? ['kode' => $d['kode'], 'tulisan' => array_map(fn ($x) => array_filter(['jenis' => $x['jenis'], 'judul' => $x['judul'], 'terbit' => $x['tanggal'], 'ringkas' => $x['premium'] ? null : $x['ringkas'], 'isi' => $x['premium'] ? 'premium, dibuka di halamannya' : null]), array_slice($d['isi'], 0, 6)), 'jumlah' => count($d['isi'])];
    }

    private function makro(array &$rujukan): array
    {
        $isi = $this->makro->isi();
        $baris = fn (array $x) => $x['kosong'] ? "belum ada ({$x['kosong']})" : "{$x['teks']} ({$x['per']}, {$x['sumber']})".($x['lalu'] ? ", sebelumnya {$x['lalu']['teks']} ({$x['lalu']['per']})" : '');
        if (! in_array('makro:bi', array_column($rujukan, 'panel'), true)) {
            $rujukan[] = ['nama' => 'Makro', 'per' => null, 'panel' => 'makro:bi', 'kode' => null];
        }

        return array_map(fn ($b) => collect($b)->mapWithKeys(fn ($x) => [$x['nama'] => $baris($x)])->all(), $isi);
    }

    private function hitung(array $x, PenjagaJawaban $penjaga): array
    {
        [$a, $b] = [PenjagaJawaban::angka($x['dari'] ?? ''), PenjagaJawaban::angka($x['ke'] ?? '')];
        if (count($a) !== 1 || count($b) !== 1 || ! $penjaga->ada(...$a[0]) || ! $penjaga->ada(...$b[0])) {
            return ['tidak_ada' => 'Angkanya harus disalin persis dari hasil alat lain.'];
        }
        $tanda = fn (string $k) => preg_match('/^\D*-/', $x[$k]) ? -1 : 1;
        [$p, $q] = [$a[0][0] * $tanda('dari'), $b[0][0] * $tanda('ke')];
        if ($a[0][1] !== $b[0][1] && in_array('persen', [$a[0][1], $b[0][1]], true)) {
            return ['tidak_ada' => 'Satuannya beda, jadi tidak bisa dibandingkan.'];
        }
        $cara = mb_strtolower($x['cara'] ?? '');
        if ($cara !== 'selisih' && $p <= 0) {
            return ['tidak_ada' => 'Angka pertamanya nol atau minus, jadi perbandingannya tidak punya arti.'];
        }
        $mata = str_contains($x['dari'], 'US$') ? 'US$' : 'Rp';

        return ['hasil' => match ($cara) {
            'persen' => self::persen(($q / $p - 1) * 100, 1, true), 'kali' => DataContoh::angka($q / $p, 2).' kali',
            'selisih' => $a[0][1] === 'persen' ? DataContoh::angka($q - $p, 2).' poin persentase' : ($a[0][1] === 'uang' ? preg_replace('/^(beli|jual) bersih Rp/', ($q < $p ? '-' : '').$mata, AgenAvenir::bersih($q - $p)) : DataContoh::angka($q - $p, 2)),
            default => 'cara harus selisih, persen, atau kali',
        }];
    }
}
