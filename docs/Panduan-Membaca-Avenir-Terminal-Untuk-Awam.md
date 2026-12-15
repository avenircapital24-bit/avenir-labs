# Panduan Membaca Avenir Terminal

**URL:** `https://researchavenir.com/avenir-terminal`

**Avenir Terminal** adalah halaman analisis saham lengkap milik AvenirLabs. Jika diibaratkan, halaman ini seperti **"buku rapor + pemeriksaan kesehatan"** sebuah perusahaan di Bursa Efek Indonesia (BEI). Anda tidak perlu paham istilah rumit keuangan dulu untuk memakainya—cukup ikuti alur di bawah ini.

---

## 1. Langkah Pertama: Pilih Saham & Tampilan

Di bagian paling atas Terminal, ada 3 hal utama:

1. **Kotak Pencarian Emiten**: Ketik kode saham (misalnya `BBCA`, `AADI`, `PTBA`, `TLKM`, atau `IHSG` untuk melihat indeks pasar).
2. **Info Harga & Perubahan**: Menampilkan harga saham terakhir dan persentase naik/turunnya (hijau = naik, merah = turun).
3. **Tombol Tema (Bulan / Matahari)** di pojok kanan atas: Untuk mengganti tampilan mode gelap atau mode terang sesuai kenyamanan mata.

> **Tips Pemula:** Mulai dari kiri atas ke bawah. Jangan langsung pusing melihat semua grafik sekaligus—pilih satu pertanyaan dulu, misalnya: _"Perusahaan ini sehat nggak?"_, _"Harganya masih murah atau sudah kemahalan?"_, atau _"Lagi banyak yang beli atau buang barang?"_

---

## 2. Mengenal 9 Menu Utama di Avenir Terminal

Menu di sisi kiri (atau menu bawah di HP) dibagi menjadi dua kelompok besar: **EMITEN** (tentang kondisi perusahaan) dan **RISET** (analisis lanjutan & statistik).

> _Catatan: Pada akun Trial, beberapa menu lanjutan (Technical & Risk, Transaksi, Flow, Pola, Algo, Quant) mungkin terkunci. Menu Fundamental, Finansial, dan Profile tetap bisa diakses._

---

### A. Kelompok EMITEN (Kondisi Perusahaan & Saham)

#### 1. **Fundamental** — _"Perusahaan ini untung, sehat, atau kemahalan?"_

Ini menu yang paling cocok dibuka pertama kali oleh pemula.

- **Ringkasan Analisis Fundamental**: Kesimpulan singkat otomatis tentang kondisi keuangan perusahaan.
- **Income Statement (Laba Rugi)**: Melihat apakah penjualan dan laba perusahaan naik atau turun tiap kuartal.
    - _Cara baca cepat:_ Cari grafik yang menanjak. Jika laba naik terus, bisnisnya bertumbuh.
- **Balance Sheet (Neraca)**: Melihat perbandingan **Harta (Aset)** vs **Utang (Liabilitas)** vs **Modal Sendiri (Ekuitas)** serta **D/E (Debt to Equity)**.
    - _Cara baca cepat:_ Idealnya modal bertumbuh dan utang tidak terlalu besar dibanding modal.
- **Cash Flow (Arus Kas)**: Melihat uang tunai riil yang masuk dari bisnis utama (**CFO**), investasi (**CFI**), pendanaan (**CFF**), dan sisa uang kas bebas (**Free Cash Flow / FCF**).
    - _Analogi:_ Laba di laporan bisa bagus di atas kertas, tapi **Cash Flow** menunjukkan apakah uang tunainya benar-benar masuk ke kas perusahaan.
- **Pasar, Sektor & Sub-Sektor**: Membandingkan perusahaan ini dengan rata-rata perusahaan sejenis.
- **Nilai Intrinsik & Valuasi (P/E, P/BV, P/S)**: Menjawab pertanyaan _"Harga sekarang kemurahan, wajar, atau kemahalan?"_
    - **P/E (Price to Earnings)**: Berapa kali lipat harga saham dibanding laba tahunannya. Makin rendah (dengan laba yang sehat) biasanya makin murah.
    - **Status Wajar / Kisaran Wajar**: Membandingkan posisi harga/rasio saat ini dengan sejarahnya sendiri dan rata-rata sektornya.

---

#### 2. **Finansial** — _"Laporan keuangan lengkap & diagram arus uang (Sankey)"_

Menu ini berisi **Laporan Keuangan Resmi IDX** dalam bentuk tabel per kuartal/tahunan dan visualisasi alur pendapatan.

- **Cara baca cepat:**
    - Lihat **Revenue / Pendapatan** (uang masuk total) → dikurangi **Beban Pokok** → menjadi **Laba Kotor** → dikurangi biaya operasional → menjadi **Laba Usaha** → hingga **Laba Bersih** (uang bersih milik perusahaan).
    - Jika tersedia **Revenue by Type**, Anda bisa melihat sumber uang perusahaan berasal dari produk/jasa yang mana saja.

---

#### 3. **Technical & Risk** — _"Seberapa aman risikonya & kapan momentumnya?"_

Menu ini cocok untuk melihat perilaku harga saham dan tingkat risikonya.

- **Drawdown dari Puncak (Underwater)**: Seberapa dalam harga pernah jatuh dari titik tertingginya.
    - _Contoh:_ Jika drawdown -30%, artinya harga pernah turun 30% dari puncak. Cocok untuk mengukur batas mental risiko Anda.
- **Rolling Volatility**: Seberapa liar naik-turun harga sahamnya. Makin tinggi = makin "roller coaster".
- **Rolling Sharpe**: Perbandingan antara hasil untung dengan risikonya (makin tinggi makin efisien).
- **Support & Resistance**:
    - **Support**: Area "lantai" harga di mana biasanya pembeli mulai menahan penurunan.
    - **Resistance**: Area "atap" harga di mana biasanya penjual mulai ambil untung.
- **Uji Sinyal Teknikal & Peta MA Crossover**: Menguji apakah indikator teknikal (seperti RSI, Bollinger, atau Moving Average) di saham ini memang sering menghasilkan cuan secara historis atau tidak.

---

#### 4. **Transaksi** — _"Ramai nggak sahamnya? Lebih banyak yang dorong naik atau tekan turun?"_

Menu ini melihat aktivitas jual-beli harian dari sisi volume dan nilai uang:

- **Nilai Transaksi Harian (Turnover)** & **Volume vs Rata-rata 20 Hari**:
    - Jika batang volume melonjak jauh di atas rata-rata 20 hari, artinya hari itu ada kejadian penting atau minat besar pasar.
- **On-Balance Volume (OBV)** & **Accumulation/Distribution Line**:
    - Jika garisnya naik terus sementara harga masih tenang, sering menandakan ada pembelian bertahap (akumulasi). Jika turun terus, berarti tekanan jual lebih dominan.

---

#### 5. **Flow** — _"Siapa yang lagi belanja dan siapa yang lagi jualan?"_

Di bursa saham, transaksi terjadi lewat broker/sekuritas. Menu ini melacak pergerakan broker & dana asing:

- **Peta Intensitas & Buyers / Sellers (Net)**: Menampilkan broker mana yang paling banyak membeli bersih (net buy) vs menjual bersih (net sell).
- **Broker Distribution & Net per Golongan Broker**: Membedakan aliran dana antara **Institusi**, **Ritel**, dan **Asing**.
- **Broker Daily Activity**: Kalender harian untuk melihat hari-hari ketika broker tertentu aktif mengakumulasi (hijau) atau mendistribusi (merah).
- **Net Flow vs Harga** & **Analisis Otomatis**: Membandingkan pergerakan dana broker asing terhadap harga saham, lengkap dengan ringkasan otomatisnya.

---

#### 6. **Profile** — _"Siapa pemiliknya & bergerak di bidang apa?"_

Menu ini seperti "KTP dan Akta Perusahaan":

- **Identitas & Klasifikasi**: Sektor, sub-sektor, dan profil singkat bisnis perusahaan.
- **Rasio Kunci & Neraca Ringkas**: Ringkasan cepat kondisi keuangan terakhir.
- **Pemilik Manfaat Akhir (UBO) & Struktur Pemegang Saham**: Siapa pengendali sesungguhnya di balik perusahaan (individu, konglomerasi, pemerintah, atau institusi).
- **Peer Sub-Industri**: Daftar perusahaan pesaing/sejenis untuk pembanding.

---

### B. Kelompok RISET (Analisis Statistik & Kuantitatif)

Menu di bagian ini memakai pendekatan hitungan matematis/statistik. Orang awam cukup membaca **kesimpulan / putusan** di bagian ringkasannya:

#### 7. **Pola** — _"Apakah ada pola grafik yang sering berulang?"_

- Menguji pola pergerakan harga di masa lalu (apakah pola tertentu di saham ini benar-benar punya daya prediksi atau hanya kebetulan).
- **Cara baca cepat:** Langsung lihat bagian **Ringkasan** dan **Pola pada Emiten Aktif** untuk tahu apakah ada pola yang sedang aktif saat ini.

#### 8. **Algo** — _"Kalau pakai strategi otomatis, historisnya untung atau rugi?"_

- Menguji strategi trading otomatis pada data masa lalu (_backtest_).
- **Putusan Validasi & Kurva Ekuitas**: Menunjukkan apakah strategi tersebut layak secara statistik (kurva ekuitas naik rapi) atau justru sering rugi.
- **Papan Skor Strategi**: Membandingkan strategi mana yang paling cocok untuk karakter saham ini.

#### 9. **Quant** — _"Simulasi kemungkinan harga & risiko ekstrem ke depan"_

- **Proyeksi Monte Carlo & Sebaran Harga Akhir**: Simulasi ribuan skenario pergerakan harga ke depan berdasarkan volatilitas historis (bukan ramalan pasti, melainkan peta peluang rentang harga).
- **Prakiraan & Rezim Volatilitas**: Memberi tahu apakah pasar sedang fase **tenang** atau **bergejolak**.
- **Risiko Ekor (Tail Risk)**: Mengukur seberapa besar potensi kerugian pada skenario kejadian ekstrem/buruk.
- **Ringkasan Model**: Kesimpulan bahasa manusia dari semua hitungan statistik di halaman Quant. _(Gunakan tombol `ⓘ keterangan` di tiap kotak jika ingin penjelasan lebih detail)._

---

## 3. Alur Praktis 3 Menit untuk Pemula

Jika bingung harus mulai dari mana saat mengecek satu saham, gunakan urutan 4 langkah ini:

1. **Cek Kesehatan Bisnis** → Buka **Fundamental** _(lihat Laba Bersih, Utang/D/E, dan Arus Kas)_.
2. **Cek Harga Mahal/Murah** → Masih di **Fundamental** _(lihat Nilai Intrinsik, P/E, dan status Wajar/Murah/Mahal)_.
3. **Cek Minat & Aliran Dana** → Buka **Flow** dan **Transaksi** _(lihat apakah ada akumulasi asing/institusi dan lonjakan volume)_.
4. **Cek Risiko & Timing** → Buka **Technical & Risk** _(lihat Support/Resistance dan seberapa besar Drawdown jika salah posisi)_.

---

## 4. Glosarium Mini (Istilah yang Sering Muncul)

| Istilah                          | Arti Sederhana                                                                     |
| :------------------------------- | :--------------------------------------------------------------------------------- |
| **Emiten**                       | Perusahaan yang sahamnya tercatat dan diperdagangkan di bursa.                     |
| **TTM (Trailing Twelve Months)** | Data gabungan 12 bulan terakhir (4 kuartal terakhir).                              |
| **P/E Ratio**                    | Harga saham dibagi laba per lembar saham (mengukur mahal/murahnya saham).          |
| **Drawdown**                     | Penurunan harga dari titik tertinggi sebelumnya (%).                               |
| **Support / Resistance**         | Batas bawah (area pantul naik) / batas atas (area tertahan turun).                 |
| **Net Buy / Net Sell**           | Selisih beli dikurangi jual. Net buy = lebih banyak beli daripada jual.            |
| **Akumulasi / Distribusi**       | Fase pengumpulan barang perlahan / fase pelepasan barang perlahan.                 |
| **UBO**                          | _Ultimate Beneficial Owner_ — pemilik manfaat akhir / pengendali utama perusahaan. |
