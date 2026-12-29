<?php

namespace App\Services\MyAvenir;

/**
 * Mencari kode emiten di satu pesan, tanpa melihat huruf besar atau kecil. Kode yang juga kata sehari-hari (NAIK, DATA, EMAS) cuma dibaca sebagai
 * emiten kalau ditulis dengan huruf besar. Kalau pesannya menyebut emiten yang tidak dikenal, itu dikatakan, supaya tidak dijawab dengan emiten lain.
 */
class KodeEmiten
{
    /** Empat huruf besar yang bukan kode emiten */
    private const BUKAN = ['DEMO', 'MACD', 'EBIT', 'IHSG', 'HTML', 'RUPS', 'LQ45', 'BUMN'];

    /** Kode emiten yang juga kata benda sehari-hari. "harga emas" ditanyakan dulu maksudnya. */
    private const BENDA = 'agro apex asia atap auto awan ayam baby bach baja bali bank bapa bata baut bayu beef beer bell bike bima bina bird blog blue boat boba bola bolt boss buah budi bull bumi camp cars cash chip cita city clay coal coin crab dada depo dewa dewi '
        .'diva duck east edge emas euro film fire firm fish folk food gama gems gold golf gula hajj heal hero hill home idea ikan indo jawa jaya jeli kayu keju king kios koin kopi kota land life link lion luck maha maxi mega meja merk meta mice midi mina mine nano nasa nasi nato '
        .'nest nusa obat oils oman pack padi palm pani pipa pool port pura puri raja ratu roti ship sofa soho soul star tama tamu taxi tech thai tool toto toys trio truk uang wifi wine wood zinc zone hoki elit hope hits labs mark mang supa vast trim tops cent fore sage safe runs rise pure pray wins plas nine nice lead andi andy anto army edie eddy joni lucy maya mira rita rony rudy ryan tony yule';

    /** Kode emiten yang juga kata kerja, kata sambung, atau istilah yang biasa dipakai bertanya. Huruf kecilnya tidak pernah dibaca sebagai emiten. */
    private const BIASA = 'agar aksi aman amar amin area arti baca baik beli best born buka care cuan data deal enak exit fast good guna halo laba laju live main many mari mutu naik pada part plan pola pras '
        .'real same satu sell siap sing sini sure true unit visi ';

    /** Kata sesudah ini hampir pasti nama atau kode emiten, kecuali katanya ada di KENAL */
    private const PENANDA = 'saham emiten kode ticker perusahaan pt harga ringkas ringkasan rangkum pantau awasi cek teknikal grafik pemegang kepemilikan pemilik pengendali laba rugi pendapatan penjualan laporan keuangan margin kotor bersih usaha fundamental kinerja penutupan '
        .'tesis info kondisi lihat bagaimana gimana bandingkan rsi macd support resistance tentang';

    /** Kata yang bukan nama emiten walau berdiri sesudah penanda */
    private const KENAL = 'a ada adalah agak agent akan akhir aku akun aja alert alur anda angka antara apa apakah arah artikel arus asing asumsi atas atau atur avenir awal bagian bagus bahan baku bahas baiknya bakal bandar banding bagaimana baru baris batas batal bawah bagi begini begitu '
        .'belum benar berapa berikut beritahu beri berita berjalan berubah besar besok betul bi biar biasa biaya bisa boleh broker bukan bulan bulanan buruk bursa bahaya cadangan cara catatan cepat coba contoh cuma cukup cek dan dalam dapat dari dampak dampaknya demo dengan depan detail '
        .'devisa di dia dibanding dibandingkan dihitung dijual dibeli dijalankan dividen dolar dong dua dulu dunia ebitda ekonomi eksposur emiten eps fed flow free float grafik gross hai halo harga hari harian hasil hati hentikan hitung hingga hutang ide ihsg indikator inflasi info '
        .'informasi ingat ingatkan ini investor istilah itu iya jadi jalan jam jangan jatuh jelas jelek jeda jelaskan jika jk jual juga jumlah juta kabar kabari kah kalau kalo kami kamu kapan kartu kata ke kecil keluar kemarin kenapa kepada kerja ketika kita kinerja kira kok koreksi kotor '
        .'kuartal kuartalan kurang kurs lagi lain lalu lama lanjut lanjutkan layak lebih lengkap level lewat lihat makasih makro maksud malam mana masa masih masuk mau membaik memburuk memang menarik mendatang mengapa meningkat menurun menurut merah merugi mereka milik miliar mingguan minggu '
        .'minta mirip misi mohon modal momentum mulai mungkin murah mahal negatif nego net nih nilai nol nah nya nanti oke ok oleh operasional orang padahal pagi paling panjang para pasar pbv pdb per perhari perlu pernah persen perubahan pertumbuhan perkembangan penting penutupan pemilik pendek '
        .'periode porsi positif posisi prediksi profil proyeksi pt publik punya rapi rasio rata rate rekap rekomendasi rendah riil rinci rincian ringkas risiko riset roa roe rp rugi rupiah saat saja saya sama sampai sangat sampaikan sbn seberapa sebelum sebelumnya sebulan sebutkan sedang '
        .'sehat sejak sekarang sekali selama selesai selisih sekitar semua semester seminggu sendiri seperti sepi seri sesi sesuai sesudah setahun setelah setiap setuju siang siapa simulasi singkat smart money sore sudah suku bunga sumber stabil stochastic tadi tahun tahunan tahan tampilkan '
        .'tanggal tapi target tebal teknis teknikal teman tembus tengah tentang terakhir terbaru terbesar terendah terhadap terima tertinggi terjadi terkini terlalu ternyata tersebut terus tesis tetap tiap tidak tiga tinggi tipis tolong total transaksi tren triliun tua tuh tunjukkan turun '
        .'tutup udah untuk untung usaha utama utang valas valuasi versi volatilitas volume wajar waktu ya yaitu yang yg yoy qoq ytd '
        .'anak induk grup sektor industri bisnis jangka investasi rights issue split stock ipo korporasi jadwal rilis pengumuman kapan pesaing kompetitor peer sejenis catat simpan hapus ulang stop hold cut loss buyback jauh dekat naikkan turunkan cari carikan bantu tolonglah menurutmu pendapat pendapatmu alasan alasannya sebabnya sebab karena soal soalnya seputar mengenai antar antarkuartal tersedia lengkapnya singkatnya ada kosong hilang salah keliru bener emang banget sih deh lho loh kan mas mbak bro sis gan min admin pak bu kak hi hey pagi test tes terdekat prospek kenaikan penurunan peluang kesimpulan pembanding penjelasan maksudnya saran masukan ulasan analisis analisa tren jual penjual pembeli sentimen katalis kelebihan kekurangan keunggulan struktur modal kas arus likuiditas solvabilitas '
        .'indonesia domestik nasional inti pangan bergejolak euro eur yen jpy yuan cny sgd singapura australia eropa jepang indeks minyak wti brent cds pmi ikk cadev ust treasury obligasi tenor cpi pce payroll dxy vix index kredit perbankan eceran neraca perdagangan dagang konsumen keyakinan manufaktur pengangguran amerika funds global dashboard beredar negara pemerintah acuan';

    /** Kata sesudah nama emiten di awal pesan, misalnya "klbb gimana?" */
    private const SESUDAH = 'gimana bagaimana berapa kenapa harga harganya labanya laba teknikal teknikalnya margin marginnya turun naik sekarang hari dong';

    private const MAKS_CARI = 12; // kata per pesan yang dicocokkan dengan nama perusahaan

    public function __construct(private DataAvenir $data) {}

    /**
     * @return array{kode: ?string, lain: bool, asing: ?string, biasa: ?string, sisa: string}
     *                                                                                        kode yang dipakai; ada kode kedua atau tidak; kata yang tidak dikenali; kata benda yang perlu ditulis besar; dan pesannya tanpa kode itu, huruf kecil semua
     */
    public function baca(string $isi): array
    {
        preg_match_all('/[\p{L}\d]+/u', $isi, $m);
        $kata = $m[0];
        $kecil = array_map(mb_strtolower(...), $kata);
        // Pesan yang semuanya huruf besar tidak menandakan apa-apa, jadi dibaca seperti huruf kecil
        $teriak = count($kata) > 1 && $isi === mb_strtoupper($isi);
        $empat = array_diff(array_filter(array_map(mb_strtoupper(...), $kata), fn ($k) => preg_match('/^[A-Z]{4}$/', $k)), self::BUKAN);
        $daftar = $this->data->yangAda(array_values(array_unique($empat)));

        $dikenal = $asing = [];
        foreach ($empat as $i => $k) {
            $besar = $kata[$i] === $k && ! $teriak;
            if (in_array($k, $daftar, true)) {
                $besar || ! self::sehariHari($kecil[$i]) ? $dikenal[] = $k : null;
            } elseif ($besar) {
                $asing[] = $k;
            }
        }
        $kode = $dikenal[0] ?? null;
        $biasa = null;
        if (! $kode && ! $asing) {
            [$x, $biasa] = $this->tidakJelas($kecil, $daftar);
            $asing = $x === null ? [] : [$kata[$x]];
        }
        // Kode yang juga kata biasa cuma dibuang yang huruf besar: "laba LABA berapa" tetap bertanya soal laba
        $sisa = $kode ? preg_replace("/\b$kode\b/".(self::sehariHari(mb_strtolower($kode)) ? '' : 'i'), '', $isi) : $isi;

        return ['kode' => $kode, 'lain' => count(array_unique($dikenal)) > 1, 'asing' => $asing[0] ?? null, 'biasa' => $biasa, 'sisa' => trim(mb_strtolower($sisa))];
    }

    /** @return array{?int, ?string} letak kata yang sepertinya emiten tapi tidak dikenal, atau kata benda yang juga kode emiten */
    private function tidakJelas(array $kata, array $daftar): array
    {
        $dicari = 0;
        foreach ($kata as $i => $k) {
            $sesudahPenanda = $i > 0 && self::ada(self::PENANDA, $kata[$i - 1]);
            if (self::ada(self::BENDA, $k)) {
                if (($sesudahPenanda || count($kata) === 1) && in_array(mb_strtoupper($k), $daftar, true)) {
                    return [null, mb_strtoupper($k)];
                }

                continue;
            }
            if (preg_match('/\d/', $k) || mb_strlen($k) < 3 || self::dikenal($k)) {
                continue;
            }
            $diAwal = $i === 0 && (count($kata) === 1 || self::ada(self::SESUDAH, $kata[1]));
            if ($sesudahPenanda || ($diAwal && mb_strlen($k) === 4) || (mb_strlen($k) > 3 && $dicari++ < self::MAKS_CARI && $this->data->cari($k))) {
                return [$i, null];
            }
        }

        return [null, null];
    }

    private static function sehariHari(string $k): bool
    {
        return self::ada(self::BIASA, $k) || self::ada(self::BENDA, $k);
    }

    private static function dikenal(string $k): bool
    {
        foreach ([$k, preg_replace('/(nya|kah|lah|pun|ku|mu)$/u', '', $k)] as $x) {
            if (self::ada(self::KENAL, $x) || self::ada(self::PENANDA, $x) || self::ada(self::BIASA, $x)) {
                return true;
            }
        }

        return false;
    }

    private static function ada(string $daftar, string $k): bool
    {
        return $k !== '' && str_contains(" $daftar ", " $k ");
    }
}
