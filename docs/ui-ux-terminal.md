# Analisis UI/UX Avenir Terminal

Dokumen ini memetakan perilaku UI/UX Terminal berdasarkan implementasi saat ini. Ini adalah deskripsi *as-is*, bukan spesifikasi perubahan atau hasil pengujian visual di browser.

## Pembaruan 24 Desember 2026: lapisan tata letak

Bagian 1 dan seterusnya menggambarkan tampilan sebelum pembaruan ini. Yang berubah:

- **Berkas baru** `public/css/avenir-terminal-rapi.css`, dimuat setelah `avenir-terminal.css` oleh `AvenirTerminal/Index.vue` dan dilepas saat pindah halaman. Warna tetap memakai token yang sama. Untuk kembali ke tampilan lama, cabut seluruh perubahan cabang ini, karena susunan kartu di berkas Vue ikut berubah.
- **Kisi 12 kolom** menggantikan masonry JavaScript. Lebar kartu diatur kelas `tg-3` sampai `tg-12`; `tg-ganjil` dan `tg-lebar` mengatur kartu yang melebar penuh pada 860 sampai 1279 px. Judul bagian memakai `h2.tg-sec`.
- **Kepala emiten**: logo bulat 80 px di desktop dan 54 px di HP, tanpa kotak, harga beserta tanggal penutupan, dan rentang 52 minggu.
- **Navigasi** punya satu daftar (`NAV_GROUPS` di `TerminalHeader.vue`) untuk sidebar, bilah bawah, dan panel menu. Ambangnya satu, 860 px, jadi celah navigasi 768 sampai 859 px hilang. Pada 860 sampai 1279 px sidebar menjadi deretan ikon.
- **Grafik Chart.js** disetel plugin `terminalRapi` di engine. Mode indeks hanya dipakai kalau semua deret sama panjang.
- **Angka** ditulis dengan format Indonesia dan kuartal ditulis 4Q25. Nilai datanya tidak diubah.

## 1. Ringkasan halaman

Avenir Terminal adalah workspace analisis emiten yang menggabungkan sembilan panel dalam satu halaman: Fundamental, Finansial, Technical & Risk, Transaksi, Flow, Profile, Pola, Algo, dan Quant. Alur utamanya:

1. Pengguna membuka `/avenir-terminal`, dengan opsi simbol melalui query seperti `?symbol=BBCA`. Route meminta autentikasi, verifikasi akun, dan akses premium.
2. Shell publik menampilkan navigasi situs; konten Terminal memuat library grafik, engine, serta dataset emiten. Setelah siap, ticker aktif ditampilkan.
3. Pengguna memilih emiten melalui selector pada header, lalu berpindah panel analisis. Panel menampilkan kartu grafik, tabel, metrik, dan kontrol yang sesuai.
4. Pengguna mengubah parameter yang tersedia—misalnya periode, mata uang, metrik, model, atau lapisan grafik—dan membaca ringkasan/tooltip pada konteks panel.

Route menggunakan [web.php](../routes/web.php), [DeskBriefController.php](../app/Http/Controllers/DeskBriefController.php), [Terminal.vue](../resources/js/Pages/V2/Terminal.vue), dan [PublicLayout.vue](../resources/js/Layouts/PublicLayout.vue). Halaman publik juga menyediakan skip link “Lewati ke konten utama”, navbar, dan footer.

## 2. Desain desktop

### Struktur dan hierarki

- Navbar situs berada di bagian atas. Konten Terminal menggunakan latar penuh dan shell internal; ketika lebar layar mencapai **860 px**, navigasi analisis menjadi sidebar tetap di kiri.
- Sidebar memiliki lebar **186 px**, mulai di bawah topbar (offset **68 px**), dengan grup **Emiten** dan **Riset**. Enam panel emiten dan tiga panel riset ditampilkan sebagai tombol berikon. Panel aktif dibedakan oleh warna aksen hijau, latar permukaan, dan border.
- Header emiten membentang di atas area analisis: kode dan nama emiten, logo/fallback inisial, harga, perubahan harga, metadata, serta selector emiten.
- Isi panel berupa kartu yang menggabungkan judul, keterangan singkat, indikator, grafik, tabel, dan kontrol. Shell desktop memakai grid dengan jarak sekitar **10 px** dan masonry dinamis berdasarkan tinggi kartu.
- Pada rentang **860–1379 px**, beberapa aturan tablet membuat kartu isi mengambil lebar penuh. Mulai **1380 px**, grid dibatasi menjadi tiga kolom; kartu tertentu tetap melebar penuh atau mengambil beberapa kolom sesuai kelasnya.
- Halaman dan kartu mengikuti gulir vertikal. Tabel/grafik lebar memiliki area gulir horizontal; tombol panah “Geser Kiri/Kanan” tersedia pada sejumlah tabel.

### Tipografi, warna, dan tampilan data

- Dasar visual Terminal adalah hijau gelap: latar `#070e0b`, panel `#0e1714`, permukaan alternatif `#13201b`, teks utama `#e6efe9`, teks redup `#8da79a`, dan hijau aksen `#35d68f`. Nilai positif/negatif memakai hijau/merah, dengan amber dan biru untuk aksen data lain.
- Tipografi menggunakan keluarga sans; angka dan ticker memakai tampilan numerik/tabular pada sejumlah elemen. Pada desktop, ukuran dasar shell sekitar 14 px; heading utama diatur sekitar 31 px pada lebar minimal 1025 px.
- CSS memiliki aturan khusus `data-theme="light"` selain token tema utama. Tema navbar dapat diubah dari kontrol situs; tampilan panel Terminal tetap mengikuti token/override di stylesheet Terminal.
- Kartu lebih padat daripada halaman konten editorial: label kecil, angka dan status menonjol, garis batas tipis, dan aksen warna dipakai untuk membedakan nilai serta state.

### Interaksi desktop

- Klik tombol sidebar mengubah panel aktif tanpa berpindah route. Engine menampilkan hanya panel yang dipilih, memperbarui kelas aktif, lalu menjalankan renderer panel.
- Selector emiten di header menyediakan alur pencarian/pemilihan ticker; pergantian emiten memperbarui header dan memicu pemuatan/penyegaran data panel.
- Kontrol periode, mode tabel/grafik, mata uang, ekspansi bagian, filter/model, dan info kontekstual tersedia sesuai panel. Tombol panah pada tabel menggeser tabel secara halus.
- Pada layout sidebar, navigasi tab memiliki gulir vertikal sendiri; halaman analisis tetap menjadi area kerja utama.

## 3. Adaptasi tablet dan mobile

### Breakpoint yang ditemukan

| Rentang | Perilaku dari implementasi |
|---|---|
| Di bawah 768 px | Header ticker ringkas dan selector mobile tampil. Navigasi bawah dan bottom sheet tersedia. Tipografi Terminal memakai ukuran mobile (shell 13 px; h1/h2/h3 sekitar 25/20/16 px). |
| 768–859 px | Ada celah navigasi: kelas Tailwind `md` menampilkan header desktop dan menyembunyikan bottom nav/sheet (`md:hidden`), sementara stylesheet Terminal menyembunyikan tab horizontal. Tipografi sudah masuk aturan tablet. |
| 860–1024 px | Sidebar desktop aktif. Area analisis memakai aturan grid tablet; kartu isi tertentu melebar penuh. Tipografi heading tablet (h1/h2/h3 sekitar 28/22/18 px). |
| 1025–1379 px | Sidebar desktop tetap aktif; heading mengikuti ukuran desktop, sementara aturan grid tablet masih membuat kartu isi melebar penuh. |
| 1380 px ke atas | Sidebar desktop dan grid tiga kolom untuk kartu, dengan pengecualian kartu full-width/span. |
| Maksimum 360 px | Grid pilihan di bottom sheet berubah dari dua kolom menjadi satu; label navigasi bawah sedikit diperkecil. |

Breakpoint 768 px berasal dari penggunaan kelas Tailwind `md`; perubahan shell/sidebar dan navigasi Terminal menggunakan ambang 860 px. Karena itu rentang 768–859 px merupakan celah navigasi panel pada implementasi saat ini: header desktop tampil, tetapi navigasi desktop maupun mobile disembunyikan.

### Header dan navigasi mobile

- Header mobile menyederhanakan identitas emiten menjadi kode, nama, badge, logo, harga, perubahan harga, dan metadata berbentuk chip. Baris metadata dapat digulir horizontal; selector emiten mengambil lebar penuh.
- Tab horizontal desktop disembunyikan pada lebar sampai 859 px. Sebagai gantinya, navigasi tetap di bawah layar menyediakan **Fundamental**, **Tech & Risk**, **Flow**, dan **Menu**.
- **Menu** membuka bottom sheet “Panel Analisis” dengan overlay. Sheet selebar layar (maksimum 480 px), tinggi maksimum 85vh, dan konten yang dapat digulir. Pilihan dibagi menjadi grup Emiten dan Riset; tombol X atau ketukan di luar sheet menutupnya. Memilih panel menutup sheet dan mengubah panel aktif.
- Ada ketidaksamaan cakupan navigasi: sidebar desktop memuat sembilan panel, sedangkan bottom sheet menampilkan delapan pilihan dan tidak mencantumkan **Finansial**. Ini adalah catatan pada implementasi saat ini, bukan perubahan yang dilakukan.
- Saat bottom sheet dibuka, gulir body dikunci. Navigasi bawah tetap melekat di viewport dan shell menyediakan ruang bawah agar konten tidak tertutup.

### Konten, gulir, dan penggunaan sentuh

- Panel ditumpuk menjadi satu kolom; kartu dibuat lebar penuh dengan tinggi mengikuti isi. Halaman utama bergulir vertikal.
- Tabel lebar menyediakan gulir horizontal dan beberapa tabel memiliki tombol geser kiri/kanan. Panel Finansial menggunakan tabel dengan header/nama baris sticky pada layar lebih lebar, lalu menonaktifkan posisi sticky di bawah 768 px.
- Pada panel Technical & Risk, template menyediakan toolbar chart khusus mobile: rentang waktu yang dapat digulir horizontal, pilihan candle/line, dan tombol chart fullscreen. Toolbar desktop terkait pada template Vue saat ini berupa markup yang dikomentari.
- Bottom nav memiliki ikon 22 px dan label kecil; item sheet memiliki padding 12 × 14 px serta feedback tekan. Area navigasi bawah tidak menetapkan inset `safe-area` secara eksplisit pada CSS yang ditinjau.
- Handle di atas bottom sheet berfungsi sebagai penanda visual; perilaku drag-to-dismiss tidak terlihat pada implementasi yang ditinjau.

## 4. Komponen, panel, dan state UI/UX

### Panel analisis

| Panel | Isi dan kontrol utama |
|---|---|
| **Fundamental** | Kartu laporan laba rugi, neraca, arus kas, perbandingan kinerja, sektor/peer, rasio, dan ringkasan. Termasuk tombol informasi serta kontrol geser untuk sebagian grafik/kartu. |
| **Finansial** | Laba Rugi, Neraca, dan Arus Kas; periode Annual/Quarterly; pilihan USD/IDR; nominal/persentase; tabel/grafik; buka/tutup semua bagian laporan. |
| **Technical & Risk** | Grafik harga utama, rentang data, drawdown, distribusi return, volatilitas, Sharpe, perbandingan return, indikator teknikal, tabel statistik, dan ringkasan. |
| **Transaksi** | Turnover, rasio volume, OBV, Accumulation/Distribution, rentang/gap harian, statistik likuiditas/perilaku, dan aktivitas broker. |
| **Flow** | Avenir Smart Money, lapisan/legenda, intensitas dan distribusi broker, aktivitas harian, broker flow, posisi/P&L, serta analisis otomatis. |
| **Profile** | Identitas/klasifikasi, neraca ringkas, rasio, skor faktor, tren fundamental, profil perusahaan, UBO bila tersedia, struktur pemegang saham, peer, dan posisi di universe. |
| **Pola** | Uji daya prediksi agregat, pola pada emiten aktif, tabel yang dapat digeser, dan ringkasan. |
| **Algo** | Validasi strategi, kurva ekuitas vs buy & hold, ringkasan backtest, status aturan, papan skor, dan rincian emiten aktif. |
| **Quant** | Proyeksi Monte Carlo (GARCH-t/bootstrap dan input target), sebaran harga, volatilitas, tail risk, autokorelasi/random walk, pola musiman, parameter dan validasi model. |

### Loading, error, empty, active, dan disabled

- **Loading awal:** [Index.vue](../resources/js/Pages/AvenirTerminal/Index.vue) menampilkan [AppLoader.vue](../resources/js/Components/AppLoader.vue) sebagai overlay penuh dengan logo, judul/subjudul, indikator progres, dan persentase. Progres meningkat secara simulasi sampai boot selesai; bila dependensi gagal dimuat atau dataset terlalu lama, pesan kesalahan dan tombol coba ulang/muat ulang ditampilkan.
- **Dataset belum lengkap:** setelah loader ditutup, halaman dapat menampilkan banner amber dengan aksi “Muat Ulang Data”. Ini berbeda dari error pemuatan yang menghentikan proses di loader.
- **Pergantian tab/emiten:** overlay spinner semi-transparan tampil di area panel dengan label “Memuat Data Real …”. Nama panel atau ticker disesuaikan dengan event perpindahan; overlay ditutup setelah event selesai.
- **Finansial:** menampilkan spinner saat memuat laporan, lalu pesan eksplisit bila tidak ada kolom/data untuk ticker/periode tersebut. Bila API gagal, kode mencoba fallback dataset lokal terminal.
- **Empty/alert panel lain:** beberapa partial menyediakan elemen warning/empty yang diisi oleh engine, tetapi teks dan kondisi aktualnya ditentukan secara dinamis. Tidak semua panel memiliki state empty/error eksplisit di template Vue.
- **Active:** panel terpilih ditandai kelas aktif dan aksen hijau pada sidebar/bottom nav/bottom sheet. Tab pertama yang dipilih adalah Fundamental.
- **Disabled:** pada akun trial, Technical & Risk, Transaksi, Flow, Pola, Algo, dan Quant diberi state disabled serta ikon kunci. Fundamental, Finansial, dan Profile tidak diberi kondisi `isTrial` pada tombol navigasinya di header.
- **Focus/interaksi:** komponen memakai elemen button/select/input native, dan sebagian kontrol memberi `title`, `aria-label`, `aria-expanded`, `aria-controls`, `aria-pressed`, atau `aria-live`. Tooltip informasi dan modal chart memiliki kontrol buka/tutup.

### Aksesibilitas dan ergonomi

**Yang sudah tersedia**

- Skip link menuju konten utama pada layout publik.
- Navigasi mobile memakai elemen `<nav>` dan tombol dengan teks; tombol tutup sheet memiliki `aria-label`.
- Tombol geser tabel memiliki label aksesibel; beberapa popover menyatakan relasi `aria-controls`/state `aria-expanded`, dan hasil input target Quant memiliki `aria-live`.
- Status trial dinyatakan melalui atribut `disabled`, bukan hanya warna.
- Tabel dan strip chip dapat digulir pada layar kecil, dengan kontrol panah tambahan pada tabel yang dipilih.

**Batasan yang terlihat pada sumber**

- Pola navigasi panel memakai tombol dan kelas aktif, tetapi tidak membentuk tab ARIA (`tablist`/`tab`/`tabpanel`) dan tidak mengekspos state aktif lewat `aria-selected`/`aria-current`.
- Overlay loader/progres visual tidak mendefinisikan role progress/status atau label aksesibel khusus.
- Pembukaan bottom sheet mengunci gulir, tetapi pengelolaan fokus, focus trap, dan penutupan dengan Escape tidak tampak pada handler sheet yang ditinjau.
- Beberapa tombol chart ikon hanya memiliki `title`; tidak semua aksi ikon menyediakan `aria-label`. Ukuran target sentuh juga tidak dinyatakan dengan satu standar minimum konsisten.
- Tema, animasi loader, dan animasi sheet belum menunjukkan pengaturan `prefers-reduced-motion` di bagian implementasi yang ditinjau.

Catatan aksesibilitas di atas adalah temuan dari inspeksi kode, bukan hasil audit screen reader atau pengujian perangkat.

## 5. Panduan replikasi ke halaman lain

Pola yang dapat dijadikan referensi konsistensi:

1. **Pisahkan shell dan konten fitur.** Gunakan layout halaman untuk navbar, skip link, serta area utama; pertahankan komponen fitur sebagai unit mandiri.
2. **Susun hierarki yang jelas.** Mulai dari identitas/konteks, lalu navigasi atau kontrol, kemudian kartu data dengan judul, keterangan, visualisasi, dan aksi yang relevan.
3. **Gunakan token tema bersama.** Ambil warna dari CSS custom properties, gunakan warna semantik untuk status, dan pastikan teks tetap terbaca pada permukaan panel.
4. **Rancang layout per breakpoint.** Tetapkan ambang yang konsisten untuk header, navigasi, grid, dan konten. Pada tablet/mobile, prioritaskan stacking, area sentuh, dan gulir lokal untuk data lebar daripada mengecilkan tabel sampai sulit dibaca.
5. **Sediakan jalur interaksi yang setara.** Bila desktop memakai sidebar dan mobile memakai bottom nav/sheet, pastikan semua panel dapat ditemukan dari kedua pola navigasi.
6. **Modelkan state sebagai bagian desain.** Sediakan loading, error dengan aksi pemulihan, empty state yang menjelaskan penyebab/aksi berikutnya, active/focus, dan disabled yang terlihat serta semantik.
7. **Lengkapi aksesibilitas.** Ekspos state navigasi dan progres secara programatik; beri nama aksesibel pada tombol ikon; kelola fokus/keyboard pada modal dan sheet; hormati preferensi reduced motion.
8. **Pertahankan ergonomi data.** Tabel/chart dapat digeser pada mobile, kontrol penting tidak bergantung hover, dan navigasi tetap menyisakan ruang agar tidak menutupi konten.

## 6. Peta sumber implementasi

- Route dan data simbol: [routes/web.php](../routes/web.php), [DeskBriefController.php](../app/Http/Controllers/DeskBriefController.php).
- Pembungkus halaman: [Terminal.vue](../resources/js/Pages/V2/Terminal.vue), [PublicLayout.vue](../resources/js/Layouts/PublicLayout.vue).
- Boot, state, dan loader halaman: [Index.vue](../resources/js/Pages/AvenirTerminal/Index.vue), [AppLoader.vue](../resources/js/Components/AppLoader.vue).
- Header, navigasi desktop/mobile, dan pemilihan emiten: [TerminalHeader.vue](../resources/js/Pages/AvenirTerminal/Partials/TerminalHeader.vue).
- Panel: [TabFundamental.vue](../resources/js/Pages/AvenirTerminal/Partials/TabFundamental.vue), [TabFs.vue](../resources/js/Pages/AvenirTerminal/Partials/TabFs.vue), [TabTechnicalRisk.vue](../resources/js/Pages/AvenirTerminal/Partials/TabTechnicalRisk.vue), [TabTransaksi.vue](../resources/js/Pages/AvenirTerminal/Partials/TabTransaksi.vue), [TabFlow.vue](../resources/js/Pages/AvenirTerminal/Partials/TabFlow.vue), [TabProfile.vue](../resources/js/Pages/AvenirTerminal/Partials/TabProfile.vue), [TabPola.vue](../resources/js/Pages/AvenirTerminal/Partials/TabPola.vue), [TabAlgo.vue](../resources/js/Pages/AvenirTerminal/Partials/TabAlgo.vue), [TabQuant.vue](../resources/js/Pages/AvenirTerminal/Partials/TabQuant.vue).
- Token, grid, breakpoint, dan state visual: [avenir-terminal.css](../public/css/avenir-terminal.css).
- Pergantian panel, renderer, dan masonry desktop: [avenir-terminal-engine.js](../public/js/avenir-terminal-engine.js).

### Revisi 24 Desember 2026: jarak dan tepi panel, Profile

- **Jarak sisi panel** kembali seperti aslinya: 11px dari tepi layar di HP (jarak pembungkus halaman 10px ditambah garis 1px) dan 21px di desktop. Isi panel 14px atas bawah dan 12px kiri kanan, kartu grafik harga di HP 8px.
- **Tepi panel** memakai `--tr-tepi`, campuran `--text-dim` dan `--border`, tanpa warna baru. Kontras terhadap latar naik dari 1,7 menjadi 3,1 di tema gelap dan dari 1,3 menjadi 2,4 di tema terang. Muka panel `--tr-muka` juga dibuat lebih beda dari latar. Sudut 4px.
- **Rentang grafik harga di HP** menampilkan 1W sampai ALL dalam satu baris tanpa digeser.
- **Grafik kuartal** menghitung ulang jumlah batang setelah layar diputar, kecuali pengguna sudah menggesernya. Sebelumnya grafik bisa tersangkut di dua sampai empat kuartal.
- **Tombol aktif di tema terang** (Kuartal, periode Valuasi, rentang grafik) tidak lagi hitam.
- **Tab Profile** memakai data `profileDetail` kalau server mengirimnya, dan tampilan lama kalau tidak. Bagian server ada di pekerjaan Profile yang terpisah.


### Revisi 24 Desember 2026 sore: Sankey, Profile, Algo

- **Sankey Arus Laba Rugi** kembali memakai kode aslinya: bentuk, susunan, label, warna, dan tombol tidak diubah. Yang disimpan hanya label kuartal 1Q26, koma desimal di keterangan, dan gulir halaman yang tidak tertahan diagram (perbesar lewat tombol atau Ctrl dan gulir).
- **Broker Distribution** di tab Flow memakai kode aslinya dan kembali selebar halaman.
- **Profile** membedakan "belum terbaca dari laporan" dan "laporan tidak mencantumkan" memakai `profileDetail.missing`.
- **Tab Algo** menguji ulang kalau saham yang dibuka datanya baru dimuat. Sebelumnya saham kedua dan seterusnya selalu tertulis tidak masuk pengujian.

### Revisi 24 Desember 2026 malam: warna grafik di tema terang

- **Simulasi harga di tab Quant**: benang lintasan, sebaran harga akhir, dan contoh warnanya di keterangan dulu ditulis putih tetap, jadi tidak terlihat di tema terang. Sekarang memakai `tintaGrafik()`, putih di tema gelap dan hitam di tema terang. Tema gelap tidak berubah.
- Warna putih tetap yang sama juga diganti di titik dan garis tepi Pola Musiman, rentang keyakinan harian, pita autokorelasi, area maks dan min Kerucut Volatilitas, arsir harga sideways dan garis silang Smart Money, garis silang Valuasi, garis bantu grafik Finansial, ikon indikator grafik harga, dan baris Harga terakhir.
- Tombol bulan aktif di Broker Daily Activity terbaca lagi di tema terang.
- **Profile**: "Belum terbaca" untuk data yang belum ada, kolom Kepemilikan, dan catatan tabel tidak terpotong.
