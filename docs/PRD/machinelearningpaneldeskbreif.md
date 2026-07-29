# Walkthrough: Otomatisasi Panel 4 (Python Machine Learning)

Berita baik! Setelah menganalisa arsitektur kode aplikasi Anda, ternyata saya menemukan bahwa Laravel sudah menyiapkan "jalur khusus" untuk mengeksekusi skrip Python secara otomatis saat Anda melakukan *upload* data. 

Namun, skrip Python yang selama ini tereksekusi di *background* masih menggunakan algoritma lama (bukan Machine Learning). Oleh karena itu, langkah yang saya lakukan jauh lebih bersih dan efisien daripada rencana awal, yaitu **langsung mencangkokkan kode Machine Learning Klien Anda ke dalam sistem yang sudah ada.**

## Apa yang Telah Berubah?

1. **[NEW] `requirements.txt`**
   - Saya telah membuat file ini di folder utama (root) proyek Anda. File ini berisi daftar *library* yang wajib di-install di VPS Anda agar `scikit-learn` (Machine Learning) bisa berjalan.

2. **[MODIFIED] `scripts/python/run_calculations.py`**
   - **Skrip inilah otak utamanya.** Saya telah menimpa fungsi perhitungan yang lama (menggunakan *sigmoid score*) dengan **Logika Regresi Logistik (Machine Learning)** milik Klien.
   - Skrip ini kini memproses data harian, melatih (*training*) model regresi logistik di memori, dan menghasilkan CSV berisi skor `flow_momentum_v2_score`, `flow_exhaustion_score`, dan `reversal_probability`.
   - Skrip ini juga tetap mempertahankan fungsi `market_stress_composite` (karena fitur ini dibutuhkan oleh *dashboard* namun tidak ada di skrip ML Klien).

3. **Otomatisasi Tanpa Sentuh PHP Tambahan**
   - Saat Anda menekan tombol *Upload Ringkasan Saham / EOD* di Panel Admin, Laravel (`DeskBriefController`) secara otomatis akan memanggil perintah `python3 scripts/python/run_calculations.py`.
   - Setelah Python selesai menghitung dan merilis CSV, perintah Artisan Laravel (`deskbrief:import-scores`) akan membaca CSV tersebut dan memindahkannya ke tabel `market_stance_daily`.
   - **Hasilnya: Angka di Panel 4 Anda akan berubah 100% otomatis setiap kali ada upload!**

## Langkah Selanjutnya (Untuk VPS Anda)

> [!IMPORTANT]
> Karena kita tidak dapat menginstal *library* Python di server *live* melalui IDE lokal ini, Anda harus menginstalnya sendiri di VPS Anda menggunakan langkah berikut:
>
> 1. Login ke VPS Anda (melalui SSH / Putty).
> 2. Masuk ke folder instalasi aplikasi:
>    `cd /path/ke/folder/avenir/default-avenir`
> 3. Instal dependensinya:
>    `pip3 install -r requirements.txt` (atau `pip install -r requirements.txt`)
>
> *(Catatan: Pastikan VPS Anda memiliki sisa RAM yang cukup (idealnya >1.5GB) karena `scikit-learn` dan `scipy` lumayan berat saat tahap instalasi).*

Setelah dependensi terpasang, cukup lakukan *upload* file Ringkasan Saham seperti biasa di Panel Admin, dan sistem akan langsung menampilkan perhitungan *Machine Learning* secara otomatis di *Dashboard*!
