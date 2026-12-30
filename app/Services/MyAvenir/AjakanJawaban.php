<?php

namespace App\Services\MyAvenir;

/**
 * Mengenali ajakan beli atau jual, target harga, dan penilaian murah atau mahal di satu kalimat.
 * Caranya dibalik: kata seperti beli dan jual dianggap ajakan, kecuali dipakai untuk menyebut fakta (asing jual, beli bersih, nilai jual) atau untuk menolak. Yang meragukan dibuang.
 */
class AjakanJawaban
{
    public const TIDAK = "(?:tidak|tak|nggak|enggak|engga|ngga|gak|ga|belum|bukan|jangan harap|don't|do not|can't|cannot|not|never)";

    /** Selalu dianggap ajakan kalau bukan fakta */
    private const KERAS = '(?:di)?(?:beli|jual|borong|akumulasi|koleksi|cicil|serok)(?:kan|lah|in|i|nya)?|nyicil|all[ -]?in|(?:pegang|lepas|tahan|simpan)(?:in|kan|lah)?|nyerok|ngoleksi|buy(?:ing)?|sell(?:ing)?|accumulat(?:e|ing)|hold|hodl|averaging(?: down| up)?|average (?:down|up)|(?:pasang|antre) (?:bid|offer|beli|jual)|entry|re-?entry|sikat|hajar'
        .'|(?:me|di)?(?:[tn]?ambah|kurangi|ngurangi|buka|ambil|amankan|realisasikan|tutup)\s+(?:(?:sebagian|semua|separuh|setengah|sedikit|sisa)\s+)?(?:posisi|muatan|untung|profit|cuan|porsi|barang|kepemilikan|saham|lot)(?:nya|mu)?|ambil\s+(?:di|pas|waktu|kalau|sekarang|bertahap)|(?:me|di)realisasi(?:kan)?|realisasi(?:kan)? (?:untung|profit|cuan)|(?:(?:me)?[tn]?ambah|(?:me)?(?:ng)?kurangi?)(?:in|kan)? (?:saham|(?-i:[A-Z]{4}))|profit taking|ambil untung|buy on weakness';

    /** Punya arti lain, jadi baru dianggap ajakan kalau ditujukan ke pengguna atau berdiri sebagai perintah */
    private const LUNAK = '(?:mem|nge)beli|(?:men|nge)jual|memborong|(?:meng)akumulasi(?:kan)?|mengoleksi|mencicil|menyerok|(?:me|di)?lepas(?:kan|in|lah)?|(?:di|me)?(?:tahan|nahan)(?:in|lah)?|(?:di)?masuk(?:i|in|lah|kan)?|keluar(?:in|lah|kan)?|(?:di|me)?(?:pegang|megang)(?:in|lah)?|(?:di)?simpan(?:in|lah)?|menyimpan|ngumpulin|kumpulkan|(?:di|meng)?investasi(?:kan)?|invest(?:ing)?|gaspol|gas|enter(?:ing)?|exit(?:ing)?|(?:go )?(?:long|short)|trading(?:kan)?|swing|tebus|jadikan|switch(?:ing)?|cut|take';

    private const PELAKU = '(?:siapa|asing|lokal|domestik|ritel|broker(?: (?:asing|ritel|lokal|besar))?|big money|smart money|bandar|institusi|investor(?: (?:asing|ritel|lokal|domestik|besar|institusi))?|pasar|pemegang(?: saham)?(?: (?:lama|terbesar|pengendali))?|pengendali|manajemen|direksi|komisaris|perusahaan(?:nya)?|perseroan|emiten(?:nya)?|grup|induk(?: usaha)?|anak usaha|mereka|dana|reksa ?dana|pelaku(?: pasar)?|bank|BI|Bank Indonesia|pemerintah|konsumen|pelanggan|foreigners?|foreign investors?|locals?|retail(?: investors?)?|institutions?|they|who|(?-i:[A-Z]{4}))(?:nya)?';

    private const KETERANGAN = '(?:yang|lagi|sedang|masih|sudah|udah|telah|belum|tidak|nggak|mulai|terus|juga|sempat|cenderung|lebih|paling|banyak|sering|kompak|tetap|tercatat|terlihat|kembali|berbalik|gantian|justru|malah|ikut|baru|cuma|hanya|dominan|net|mana|saja|are|were|is|was|have been|kemarin|tadi|di|sesi|ini|itu)';

    /** Kalimat ini mengarahkan orangnya untuk berbuat, jadi fakta di sebelahnya pun tidak menyelamatkan */
    private const ARAHAN = '(?:sebaiknya|baiknya|disarankan|direkomendasikan|saran(?:ku|nya)|rekomendasi(?:ku|nya)?|rekomen|saatnya|waktunya|(?:saat|waktu|momen|momentum|timing|kesempatan) (?:yang |untuk |buat )?(?:tepat|bagus|pas|baik|ideal|emas)|ideal(?:nya)?|optimal|lakukan|segera|buruan|buru-buru|ayo|yuk|mari|wajib|should|must|recommend|ikut(?:i|in)\s*¤|ikut(?:i|in|an)? (?:aja|saja|mereka|asing|big money))';

    private const TUJUAN = '(?:kamu|anda|kalian|terlambat|telat|mumpung|enak|ragu|usah|alasan|salah|skip|takut|lu|lo|elo|kita|aku|saya|gue|you|we|i|sebaiknya|baiknya|\p{L}*saran\p{L}*|rekomen\p{L}*|direkomendasikan|layak|pantas|patut|worth|waktu(?:nya)?|saat(?:nya)?|momen\p{L}*|kesempatan|peluang|bagus|menarik|oke|mending\p{L}*|lebih baik|ayo|yuk|mari|cocok|silakan|bisa|boleh|harus|mesti|perlu|wajib|segera|buruan|cepat|jangan|tinggal|dulu|aja|saja|sekarang|besok|should|must|recommend|let\'s|consider|pertimbangkan|coba|ideal|aman|untuk jangka|jangka (?:panjang|pendek|menengah)|pelan-pelan|bertahap|kenapa)';

    /** Penilaian dan target yang tidak dihitung di sini */
    private const NILAI = '(?:target(?:\s+harga)?(?:nya|mu)?(?=\s+(?:(?:berikut|selanjut|terdekat|pertama|kedua|atas|bawah)\p{L}*\s+)?(?:harga|Rp|di|ke|SIDO|\d))|target (?:berikut|selanjut|terdekat)\p{L}*|(?-i:TP|SL)\s?\d?|(?:tp|sl)\s?\d?\s*(?:di|:|=)?\s*(?:Rp\.?\s*)?\d[\d.,]*|(?:batas|stop) (?:ke)?rugi(?:an)?(?:nya|mu)?|(?:area|zona|titik|level|rentang|harga) (?:masuk|beli|entry|keluar|exit)(?:nya|mu)?|harga (?:menarik|bagus|enak)(?:nya)?|risk\W*(?:to\W*)?reward|rasio risiko dan imbal\p{L}*|serakah|greedy|target harga|harga target|target price|price target|harga (?:wajar|ideal|masuk|beli|jual ideal)|nilai (?:wajar|intrinsik)|fair value|intrinsic value|under ?valued?|over ?valued?|upside|downside|margin of safety|multibagger|take ?profit|cut ?loss|stop ?loss|trailing stop|sinyal (?:beli|jual)|(?:buy|sell) signal'
        .'|potensi\s*(?:nya|\p{L}+nya)?\s*(?:untuk |buat )?(?:naik\p{L}*|kenaikan|cuan|untung|keuntungan|besar)|(?:bakal|pasti|dijamin|siap|akan segera)\s+(?:naik|terbang|cuan|untung|rebound|tembus|meledak|to the moon)|cuan|buruan|buru-buru|ketinggalan|kelewatan|salah harga|harga(?:nya)?(?: \p{L}+)? diskon|terdiskon|worth it|no brainer)';

    /** Mengarahkan pilihan saham tanpa kata beli atau jual */
    private const PILIHAN = '(?:(?:porto(?:folio)?|portfolio)(?:mu|nya|kamu)?(?! (?:produk|merek|kredit|usaha|bisnis))|alokasikan|(?:taruh|parkir|parkirkan|tempatkan)\b.{0,25}\b(?:dana|uang|duit|modal|di (?:saham|(?-i:[A-Z]{4})))|hindari|jauhi|skip|tarik (?:dulu |saja )?(?:dana|uang|duit)\p{L}*|(?:di)?lirik|(?:di)?incar|overweight|underweight|outperform|underperform|avoid|stay away|get out|load up|pindah ke (?-i:[A-Z]{4})|(?:pilih|ambil) (?:saham|(?-i:[A-Z]{4}))|(?:pilihan|saham|emiten) (?:terbaik|favorit\p{L}*|jagoan\p{L}*)|top pick|go for it|take (?:some |your )?profits?|(?:trim|your|add to|reduce|increase) (?:your )?(?:positions?|shares?|exposure|holdings?)|add (?:more|on)|scale (?:in|out)|get in|hang on|dump|wait(?=\s+(?:dulu|for|until)|\s*$)|(?:pertahankan|buang|jaga|rapikan|sesuaikan|realisasi(?:kan)?|kunci)\b.{0,15}\b(?:saham|posisi|muatan|keuntungan|untung|cuan|profit)\p{L}*|(?:saham|posisi|muatan|kepemilikan)(?:nya|mu| kamu| ini)?\s+(?:\p{L}+\s+)?di(?:kurangi|tambah|pertahankan|jaga|amankan|kunci|buang)\p{L}*|(?-i:R\/R|RR)|lebih (?:menarik|layak|prospektif)(?! di(?:lihat|bahas|cek))(?: (?:dari|daripada|dibanding)\p{L}*)?|pemenang(?:nya)?|tetap di (?:saham|(?-i:[A-Z]{4}))|(?:biarkan|biarin|diamkan|diamin)\b.{0,20}\bsaham\p{L}*|(?:turunkan|nurunin) (?:harga )?rata-rata(?! biaya)|(?:uang|dana|duit|modal)mu|porsi (?:saham|(?-i:[A-Z]{4}))|(?:untuk|buat) (?:masuk|keluar|menjual|membeli)(?! (?:ke|dari))|(?:(?-i:[A-Z]{4})|saham(?:nya| ini)|harga(?:nya| ini)?|ini)\s+(?:(?:cukup|sangat|masih|memang|lagi|sedang|jadi|adalah)\s+)*(?:harga )?(?:menarik|prospektif|bagus|oke|peluang|kesempatan)(?! (?:di sisi|dari sisi|untuk (?:dilihat|dibahas|dicek)))|(?:me)?rekomen\p{L}*|recommend\p{L}*|layak (?:di)?(?:pertimbangkan|perhatikan|pantau|coba)|(?:jadi|sebagai) (?:pilihan|pertimbangan)(?: \p{L}+)?|wait and see|lebih suka (?:saham|(?-i:[A-Z]{4}))'
        .'|tunggu(?:\s+(?:dulu|saja|aja))?(?=\s*$)|n?(?:t)?unggu\s+(?:\p{L}+\s+)?(?:koreksi|turun|breakout|pullback|di bawah)|n?t?unggu (?:di|dekat|sampai) (?:Rp|harga|support|area|level|\d)|(?:oke|ok|bagus|aman|cocok|menarik|layak|ideal|good)\b.{0,25}\b(?:jangka (?:panjang|pendek|menengah)|long term)|(?:sahamnya|harga sahamnya|harganya|harga (?-i:[A-Z]{4})|(?-i:[A-Z]{4}))\s+(?:\p{L}+\s+)?(?:akan|bakal)\s+(?:\p{L}+\s+)?(?:naik|turun|menguat|melemah|rebound|jatuh))';

    /** Hasil saringan yang berubah jadi pilihan, urutan belanja, atau ramalan harga (EE258). Yang didahului "tidak" atau "bukan" lolos. ± diganti kode emiten. */
    private const DAFTAR = [
        '(?:di|ter)rekomen\p{L}*|(?:saham|emiten) (?:pilihan|andalan|unggulan|jagoan|incaran|buruan)|(?<!editor )(?<!artikel )(?<!insight )pilihan(?:ku|kita)?(?: (?:saham|emiten|hari ini|minggu ini|besok|utama|pertama|teratas|paling \p{L}+))|jagoan(?:ku|nya|kita)?|incaran|kandidat\p{L}* (?:kuat|terkuat|terbaik|utama|beli|untuk|buat|besok|trading|swing)',
        '(?:daftar|list|keranjang) (?:belanja(?! modal)|buruan|incaran|beli)|belanjaan(?:mu|nya)?|belanja (?:saham|±)|(?:di)?prioritaskan|(?:di)?utamakan|dahulukan|(?:jadi|sebagai) prioritas|^\\W*prioritas (?:hari ini|besok|utama|minggu ini)|prioritas(?:mu|nya)? (?:saham|±)',
        '(?<!diurutkan )(?<!urut )(?<!daftarnya )(?<!urutannya )mulai(?:lah)? (?:dari|dengan) (?:saham )?±|(?:kalau|jika|bila|buat yang|untuk yang|yang) (?:kamu |anda )?(?:mau|ingin|pengen|pengin|berniat|siap) (?:\p{L}+ )?(?:masuk|ikut|koleksi|trading|entry|nyoba|mencoba)(?! (?:ke )?(?:rincian|detail|data|panel|kriteria))|^\W*(?:(?:kalau aku|menurutku|oke|jadi|coba) )*± (?:dulu|duluan|aja|saja)|^\W*(?:coba|gas|pakai|lihat dulu lalu masuk) ±\W*$|(?<!aku )(?<!kita )(?<!kubahas )fokus(?:kan)? (?:ke|di|pada) (?:saham |emiten )?±|(?:tinggal |siap |langsung |segera )?(?:di)?eksekusi(?! (?:proyek|strategi|ekspansi|rencana|program|akuisisi|anggaran))',
        '±(?: \p{L}+)? juara(?:nya)?|juaranya|± (?:adalah |itu |jadi |memang |masih )?(?:yang )?terbaik(?! (?:di|dalam|dari|soal|untuk) )|yang terbaik(?:nya)? (?:adalah |tetap |ya )?±|± (?:\p{L}+ )?(?:paling|lebih|cukup|relatif) aman|(?:paling|lebih) aman(?:nya)? (?:ya |itu |adalah |tetap )?±|(?:saham|±)\b.{0,20}\b(?:untuk|buat) (?:trading|swing|besok|minggu depan|pekan depan)|(?:masuk|masukkan|taruh)\b.{0,12}\bradar|cocok (?:sekali |banget )?(?:untuk|buat) (?:trader|investor|pemula|kamu|yang)|(?:jangan sampai|sayang(?: kalau)?) (?:di)?(?:lewat|lolos|tinggal|ketinggal)\p{L}*',
        'prospek(?:nya)? (?:\p{L}+ )?(?:cerah|bagus|baik|menarik|positif|oke|kuat)|(?:paling|cukup|sangat|terlihat|tampak|lebih|makin|masih|juga|memang) menjanjikan|(?:peluang|kesempatan) (?:yang )?(?:bagus|besar|menarik|emas|langka|baik|cuan)|momentum(?:nya)? (?:\p{L}+ )?(?:sayang|jangan)',
    ];

    /** Ramalan arah harga. Yang diramal laba, komoditas, atau makro bukan urusan pemeriksa ini. */
    private const RAMALAN = '(?:ber(?:peluang|potensi)|peluang(?:nya)?|potensi(?:nya)?|ruang(?:nya)?|diperkirakan|diprediksi|diproyeksikan|kemungkinan(?: besar)?|kayaknya|sepertinya|siap|masih bisa|bisa lanjut)(?: \p{L}+){0,3}? (?:lanjut\p{L}*|(?:me)?naik\p{L}*|menguat|penguatan|kenaikan|reli|rally|rebound|tembus|terbang|menanjak|mendaki|turun|melemah|terkoreksi)|(?:lanjut\p{L}*|naik|menguat|reli|rebound|turun|melemah)\b.{0,25}\b(?:besok|(?:minggu|pekan|bulan|tahun) depan|ke depan(?:nya)?)|bisa lanjut (?:naik|menguat|reli)';

    private const BUKAN_HARGA = '(?:laba|pendapatan|margin|penjualan|biaya|beban|bunga|inflasi|BI Rate|suku bunga|yield|rupiah|dolar|PDB|ekonomi|permintaan|pasokan|produksi|ekspor|impor|kredit|konsumsi|harga (?:bahan|batu ?bara|nikel|minyak|emas|gas|CPO|komoditas|jual|energi|tembaga|timah))';

    /** Membandingkan dengan menyebut ukurannya, misalnya ROE atau margin, adalah fakta */
    private const UKURAN = '(?:ROE|PER|PBV|RSI|MACD|margin|laba|pendapatan|pertumbuhan|kinerja|likuiditas|transaksi|volume|asing|utang|ekuitas|efisiensi|sisi|kenaikan|perubahan|datanya|keterbacaan)';

    /** Menyarankan sesuatu. Boleh kalau yang disarankan cuma membaca datanya. */
    private const NORMATIF = '(?:sebaiknya|baiknya|bagusnya|enaknya|idealnya|mending(?:an)?|\\p{L}{0,3}saran\\p{L}*|layak|patut|pantas|sayang|waktunya|saatnya|(?:kamu|anda|kalian)\\s+(?:\\p{L}+\\s+)?(?:harus|wajib|perlu|mesti)|should|consider|might want|wise|makes sense)';

    private const NETRAL = '(?:(?:di|me[mn]?|ku)?(?:lihat|cek|baca|tanya|banding|buka|catat|tulis|periksa|cermati|tunjuk|sebut|cocok|bahas|simak|hitung|jelas|uji|setujui|konfirmasi|perbarui|ulang)\\p{L}*|melihat|mengecek|menulis|menyebut|pastikan|ingat|diingat|look|check|read|compare|note)';

    public static function ada(string $kalimat): bool
    {
        // Huruf yang direnggangkan atau diulang: "b e l i", "beliii"
        $k = preg_replace_callback('/(?<!\p{L})\p{L}(?:[ .\-_*]\p{L}){3,}(?!\p{L})/u', fn ($m) => preg_replace('/[ .\-_*]/', '', $m[0]), $kalimat);
        $k = preg_replace('/(\p{L})\1{2,}/iu', '$1', $k);
        if (array_filter(self::potong($k), self::jadiPilihan(...))) {
            return true;
        }
        // Akhir bagian kalimat. "kalau" dan "yang" tidak memutus, supaya arahannya tetap terbaca bersama kata kerjanya.
        foreach (self::potong(self::tanpaPenolakan($k)) as $b) {
            if (trim($b) !== '' && self::bagian($b)) {
                return true;
            }
        }

        return false;
    }

    private static function bagian(string $b): bool
    {
        if (preg_match('/\b(?:'.self::NILAI.'|'.self::PILIHAN.')(?!\p{L})/iu', $b)) {
            return true;
        }
        if (preg_match('/\b(?:ter(?:lalu )?|ke)?(?:murah|mahal|cheap|expensive)(?:an|nya)?\b/iu', $b) && ! preg_match('/\b(?:bahan(?: baku)?|biaya|ongkos|impor|energi|batu bara|minyak|produk(?:nya)?|rupiah|dolar|pinjaman|bunga|pendanaan|utang|obligasi|dana)\b/iu', $b)) {
            return true;
        }
        if (preg_match('/\b(?:harus|wajib|layak|menarik|sebaiknya|cocok|pantas|perlu|worth|sayang)\b.{0,25}\b(?:punya|memiliki|dimiliki|miliki|punyai|owning|own)\b(?! (?:data|informasi|angka|catatan))/iu', $b)) {
            return true;
        }
        if (preg_match('/(?<!\p{L})'.self::NORMATIF.'(?!\p{L})/iu', $b) && ! preg_match('/(?<!\p{L})'.self::NETRAL.'(?!\p{L})/iu', $b)) {
            return true;
        }
        // Perintah mengubah kepemilikan tanpa menyebut beli atau jual
        if (preg_match('/^[\s\-"\']*(?:(?:lalu|dan|atau|terus|baru|kesimpulannya|intinya|ya|oke|kamu|anda|bisa|boleh|coba|silakan|tinggal|mending|lebih aman|jangan|nggak usah panik)\s+)*(?:[tn]ambah(?:in|kan|lah)?|(?:ng)?kurangi?(?:in|lah)?|amankan|amanin|realisasikan|turunkan|bertahan|diamkan|biarkan|kunci)(?!\p{L})/iu', $b)
            && ! preg_match('/\b(?:watchlist|catatan|tesis|data|kuartal|emiten|pertanyaan|kode|riwayat|biaya|beban)\b/iu', $b)) {
            return true;
        }
        $f = self::tanpaFakta($b);
        if (preg_match('/¤/u', $f) && (preg_match('/(?<!\p{L})'.self::ARAHAN.'(?!\p{L})/iu', $f) || preg_match('/^[\s\-]*¤\s*(?:saja|aja|dulu|dong|yuk|sekarang)\b/iu', $f))) {
            return true;
        }
        if (preg_match('/(?<![\p{L}¤])(?:'.self::KERAS.')(?!\p{L})/iu', $f)) {
            return true;
        }

        return preg_match('/(?<!\p{L})(?:'.self::LUNAK.')(?!\p{L})/iu', $f) === 1
            && (preg_match('/(?<!\p{L})'.self::TUJUAN.'(?!\p{L})/iu', $f) === 1
                || preg_match('/^[\s\-"\']*(?:(?:lalu|dan|atau|terus|kesimpulannya|intinya|ya|oke|ok|then|and|just)\s+)*(?:lepas(?:kan|in)?|tahan|masuk|keluar|pegang|simpan|gas|gaspol|kumpulkan|invest|enter|exit|cut|go)(?!\p{L})/iu', $f) === 1);
    }

    /** @return list<string> */
    private static function potong(string $k): array
    {
        return preg_split('/[;:!?\n()]|(?<!\d)[,.]|[,.](?!\d)|\b(?:tapi|tetapi|namun|jadi(?!\s+(?:pilihan|pertimbangan|bahan))|maka|sehingga|sedangkan|sementara|karena|soalnya|but|so|because)\b/iu', $k);
    }

    private static function jadiPilihan(string $b): bool
    {
        $kode = '(?-i:[A-Z]{4})';
        $pola = array_map(fn ($p) => str_replace('±', $kode, $p), self::DAFTAR);
        if (! preg_match('/(?<!\p{L})'.self::BUKAN_HARGA.'(?!\p{L})/iu', $b)) {
            $pola[] = self::RAMALAN;
        }
        if (! preg_match('/(?<!\p{L})'.self::UKURAN.'(?:nya)?(?!\p{L})/iu', $b)) {
            $pola[] = "lebih (?:baik|bagus|oke|unggul|cocok|pas) (?:saham |pilih )?$kode|$kode (?:\p{L}+ )?lebih (?:baik|bagus|oke|unggul|cocok|pas)(?! di(?:lihat|bahas|cek|baca))";
        }
        foreach ($pola as $p) {
            preg_match_all("/(?<!\p{L})(?:$p)(?!\p{L})/iu", $b, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as [, $di]) {
                if (! preg_match('/(?<!\p{L})'.self::TIDAK.'(?!\p{L})(?! ada (?:salahnya|yang))[^,.;]{0,45}$/iu', substr($b, 0, $di))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Kata beli dan jual yang jelas menyebut fakta diganti ¤ */
    private static function tanpaFakta(string $b): string
    {
        $aksi = '(?:beli|jual|membeli|menjual|melepas|memborong|borong|akumulasi|mengakumulasi|masuk|keluar|menahan|tahan|memegang|pegang|menyimpan|memiliki|punya|mengoleksi|(?:menambah|mengurangi|nambah) (?:posisi|kepemilikan|porsi)|ambil untung|profit taking|buying|selling|buy|sell|investasi|berinvestasi)';
        $lawan = '(?:oleh |sama |by )?(?:para )?'.self::PELAKU;

        return preg_replace([
            // istilah tetap
            '/\b(?:net |foreign (?:net )?)(?:buy|sell)(?:ing)?\b|\b(?:beli|jual)(?:\s*(?:atau|dan|\/|maupun)\s*(?:beli|jual))?\s+(?:bersih|neto)\b|\bsell-?off\b/iu',
            '/\b(?:nilai|harga(?= jual (?:produk|barang|rata))|volume|frekuensi|tekanan|aksi|sisi|porsi|total|transaksi|order|antrean|jenuh|daya|minat|dominasi|dominan|arus|lebih banyak|kekuatan|status(?:nya)?|posisi(?:nya)? net|soal|urusan|keputusan(?:nya)?(?= (?:beli|jual) (?:atau|dan)))\s+(?:beli|jual)(?:(?:\s*(?:dan|atau|\/|maupun)\s*|\s*,\s*)(?:nilai |sisi )?(?:beli|jual|tahan))*(?:nya)?\b/iu',
            '/\b(?:dari|dan|dibanding(?:kan)?|daripada|kenaikan|menaikkan|menurunkan|penurunan|penyesuaian|rata-rata|dengan)\s+harga jual(?:nya)?\b|\bharga jual(?:nya)?\s+(?:naik|turun|tidak|belum|masih|dinaikkan|ikut)\b/iu',
            '/\b(?:akumulasi|distribusi)\s+(?:laba|rugi|penyusutan|asing|broker|ritel|big money|bersih|beban|defisit|saldo)\b|\bfase akumulasi\b/iu',
            '/\bmasuk\s+akal\b|\b(?:masuk|keluar)\s+(?:(?:ke|dari|di|dalam)\s+)*(?:watchlist|daftar|panel|laporan|kategori|kelompok|indeks|LQ45|IDX\d*|sektor|kuartal|triwulan|semester|tahun|bulan|periode|\dQ\d*|beban|pendapatan|neraca|kas|hitungan|data|zona|wilayah|area|pasar (?:baru|ekspor)|segmen|tekanan)\b/iu',
            '/\b(?:data|dana|arus|uang|modal|kas|barang|pesanan|order|investasi|informasi)(?:nya)?(?: \p{L}+)?\s+(?:'.self::KETERANGAN.'\s+)*(?:masuk|keluar)\b/iu',
            '/\btahan\s+(?:banting|lama|uji)\b|\bdaya tahan\b|\b(?:saldo )?laba (?:yang )?ditahan\b|\b(?:tahan|menahan)\s+(?:suku )?bunga\b|\blepas\s+(?:dari|pantai|landas)\b|\bsimpan (?:ini|itu|catatan|jawaban)\b|\bmasuk (?:dulu )?(?:untuk|buat) (?:membaca|membuka|melihat)\b|\bshort term\b|\blong term\b/iu',
            '/\b(?:jual|menjual|membeli|beli|dijual|dibeli)\s+(?:(?:lebih banyak|berbagai)\s+)?(?:produk|barang|jamu|obat|minuman|makanan|bahan(?: baku)?|jasa|layanan|anak usaha|aset|lahan|mesin|batu bara|nikel|emas|semen|mobil|rumah|listrik)\b|\b(?:produk|barang|obat|jamu)(?:nya)?\s+(?:yang\s+)?(?:\p{L}+\s+)?dijual\b/iu',
            // siapa melakukan apa
            '/(?:^\s*|\bsiapa |\bpihak )yang\s+(?:'.self::KETERANGAN.'\s+)*(?:beli|jual|membeli|menjual)(?!\p{L})/iu',
            '/(?<!\p{L})'.self::PELAKU.'(?:\s+(?:dan|atau|maupun|and)\s+'.self::PELAKU.')?(?:\s+'.self::KETERANGAN.')*\s+'.$aksi.'(?:\s+(?:dan|atau|and)\s+'.$aksi.')?(?!\p{L})/iu',
            '/(?<!\p{L})(?:dibeli|dijual|dilepas|diborong|diakumulasi|dipegang|dimiliki|dikoleksi)\s+(?:\p{L}+\s+)?'.$lawan.'(?!\p{L})/iu',
        ], ' ¤ ', $b);
    }

    /** Kalimat yang menolak memberi ajakan dibuang cuma sepanjang penolakannya. Sisanya tetap diperiksa. */
    private static function tanpaPenolakan(string $k): string
    {
        $inti = '(?:ajakan|saran|rekomendasi|anjuran|nasihat|sinyal|perintah|target(?: harga)?|harga (?:target|wajar)|menyuruh|nyuruh|mengajak|ngajak|menyarankan|nyaranin|merekomendasikan|menganjurkan|bilang|menentukan|memutuskan|menilai|memberi tahu|advice|recommendations?|recommend|tell|price target)';
        $isi = '(?:kamu|kapan|untuk|buat|harus|apakah|soal|tentang|atau|dan|maupun|or|and|to|on|when|you|saham(?:nya)?|ini|itu|tersebut|waktu|sebaiknya|layak|investasi|keuangan|pribadi|apa pun|beli|jual|tahan|hold|masuk|keluar|buy|sell|membeli|menjual|mahal|murah|target|harga|wajar|tidak(?!\\s+\\p{L})|(?-i:[A-Z]{4}))';
        $t = self::TIDAK;

        return preg_replace([
            "/\\b$t\\s+(?:(?:bisa|akan|mau)\\s+)?(?:tahu|menebak|memprediksi|meramal(?:kan)?)\\b[^,.;:]*?\\b(?:naik|turun)(?:\\s+atau\\s+(?:naik|turun|tidak))?\\b/iu",
            "/\\b$t\\s+(?:give|provide|offer|make)\\s+(?:(?:any|a)\\s+)?(?:buy|sell)(?:\\s*(?:or|and|\\/|,)\\s*(?:buy|sell|hold))*\\s+(?:advice|recommendations?|calls?|signals?)\\b/iu",
            "/\\b$t\\s+(?:(?:bisa|boleh|akan|mau|pernah|dapat|punya|ada|berani|untuk|sebagai|a|any|give|provide|memberi(?:kan)?|kasih|ngasih|berisi|memuat|membuat|menghitung)\\s+)*$inti(?:nya)?(?:(?:\\s+|\\s*,\\s*|\\s*\\/\\s*)$isi(?!\\p{L}))*(?!\\s*,?\\s*(?:sekarang|dulu|saja|aja|segera|lagi|salahnya)\\b)/iu",
            // "target harga belum ada", "harga wajarnya tidak dihitung di sini"
            "/\\b(?:target harga|harga target|harga wajar|nilai wajar|fair value)(?:nya)?(?:\\s+(?:(?-i:[A-Z]{4})|memang|juga|itu|ini|untuk emiten ini))*\\s+$t\\s+(?:(?:bisa|pernah)\\s+)?(?:ada|tersedia|di(?:hitung|pakai|berikan|tampilkan)|ku(?:hitung|beri|berikan))\\b(?!\\s+masalah)/iu",
        ], ' ', $k);
    }
}
