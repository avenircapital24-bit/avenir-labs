# Relative Rotation Graph (RRG) - Ringkasan Lengkap

## Pendahuluan

Relative Rotation Graph (RRG) adalah metode visualisasi untuk menganalisis **kekuatan relatif (Relative Strength)** beberapa saham atau sektor terhadap sebuah benchmark (misalnya IHSG, LQ45, atau S&P 500).

RRG dikembangkan oleh **Julius de Kempenaer** sekitar tahun 2004-2005 untuk membantu investor institusi:

- Mengetahui saham mana yang layak di-overweight.
- Mengetahui saham mana yang mulai melemah.
- Mempermudah analisis rotasi sektor.
- Mengurangi overload informasi.

---

# Tujuan RRG

RRG digunakan untuk:

- Membandingkan kekuatan relatif banyak saham sekaligus.
- Melihat rotasi sektor.
- Menentukan saham terkuat dan terlemah.
- Membantu screening saham.
- Bukan sebagai sistem trading otomatis.

---

# Konsep Dasar

RRG dibangun dari dua indikator utama:

## 1. JdK RS-Ratio

Mengukur **Trend Relative Strength**.

Interpretasi:

- RS-Ratio > 100 → Trend relatif naik.
- RS-Ratio < 100 → Trend relatif turun.

Semakin jauh dari angka 100 maka trend semakin kuat.

RS-Ratio bersifat **trend following**, sehingga memiliki lag seperti Moving Average.

---

## 2. JdK RS-Momentum

Mengukur perubahan momentum dari RS-Ratio.

Sifatnya:

- Leading indicator.
- Bergerak lebih dulu sebelum RS-Ratio berubah.

Biasanya:

- Momentum naik terlebih dahulu.
- Baru RS-Ratio mengikuti.

---

# Hubungan RS-Ratio dan RS-Momentum

Urutan perubahan:

Harga Relatif
↓

RS Momentum
↓

RS Ratio

Artinya momentum selalu berubah terlebih dahulu.

---

# Empat Kuadran RRG

## 1. Leading (Hijau)

Kondisi:

- RS-Ratio >100
- RS-Momentum >100

Karakteristik:

- Trend naik.
- Momentum naik.
- Saham paling kuat.

Aksi:

Masuk watchlist utama atau kandidat beli.

---

## 2. Weakening (Kuning)

Kondisi:

- RS-Ratio >100
- RS-Momentum <100

Karakteristik:

- Trend masih kuat.
- Momentum mulai melemah.

Aksi:

Pantau.
Pertimbangkan taking profit.

---

## 3. Lagging (Merah)

Kondisi:

- RS-Ratio <100
- RS-Momentum <100

Karakteristik:

- Trend turun.
- Momentum turun.

Aksi:

Hindari.

---

## 4. Improving (Biru)

Kondisi:

- RS-Ratio <100
- RS-Momentum >100

Karakteristik:

- Trend masih turun.
- Momentum mulai membaik.

Aksi:

Masuk watchlist.
Berpotensi menjadi Leading.

---

# Siklus Rotasi Ideal

Rotasi normal bergerak searah jarum jam:

Leading
↓

Weakening
↓

Lagging
↓

Improving
↓

Leading

Tidak selalu sempurna tetapi pola ini paling sering terjadi.

---

# Interpretasi RS-Ratio

RS-Ratio digunakan untuk:

- Mengukur trend relatif.
- Ranking saham.
- Menentukan kekuatan saham.

Contoh:

| Saham | RS-Ratio |
|--------|----------|
| A | 103.6 |
| B | 102.4 |
| C | 101.4 |
| D | 100.2 |

Urutan kekuatan:

A → B → C → D

---

# Interpretasi RS-Momentum

Momentum digunakan untuk mendeteksi perubahan lebih awal.

Biasanya:

Momentum naik

↓

RS-Ratio naik

↓

Masuk Leading

Sebaliknya:

Momentum turun

↓

RS-Ratio turun

↓

Masuk Lagging

---

# Grafik Scatter RRG

Sumbu X

RS-Ratio

Sumbu Y

RS-Momentum

Titik pusat berada pada:

(100,100)

Empat kuadran terbentuk dari titik tersebut.

---

# Tail (Jejak Historis)

Setiap saham memiliki jejak pergerakan.

Tail menunjukkan:

- arah rotasi
- kecepatan rotasi
- konsistensi trend

Semakin panjang tail:

- volatilitas lebih tinggi.

Semakin pendek tail:

- pergerakan lebih stabil.

---

# Ketebalan Tail

Semakin jauh dari titik (100,100):

Semakin kuat perubahan relative strength.

Semakin dekat:

Perubahannya kecil.

---

# Ranking Saham

Prioritas:

1. Leading
2. Improving
3. Weakening
4. Lagging

Dalam satu kuadran, semakin jauh dari titik pusat berarti semakin kuat.

---

# Timeframe

RRG dipengaruhi timeframe.

Misalnya:

Weekly:

Telekomunikasi masih Lagging.

Daily:

Sudah masuk Improving atau Leading.

Artinya:

Trend pendek belum tentu mengubah trend besar.

Weekly lebih kuat daripada Daily.

---

# Aturan Interpretasi

## Prioritaskan RS-Ratio

RS-Ratio lebih penting daripada Momentum.

Momentum hanya alat pendahulu.

---

## Perhatikan Rotasi

Ideal:

Leading

↓

Weakening

↓

Lagging

↓

Improving

↓

Leading

---

## Perhatikan Timeframe

Gunakan:

- Monthly
- Weekly
- Daily

Secara bersamaan.

---

## Jangan Trading Berdasarkan RRG Saja

Gunakan bersama:

- Price Action
- Support Resistance
- Trendline
- Volume
- Moving Average

---

# Watchlist

## Leading

- Kandidat beli
- Relative strength kuat

---

## Weakening

- Pantau
- Waspadai pelemahan

---

## Lagging

- Hindari

---

## Improving

- Kandidat masuk watchlist
- Potensi menjadi Leading

---

# Kelebihan RRG

- Mudah melihat rotasi sektor.
- Bisa membandingkan banyak saham sekaligus.
- Sangat baik untuk screening.
- Memudahkan ranking saham.

---

# Kekurangan

- Bukan sistem trading.
- Memiliki lag.
- Tidak memberi sinyal buy/sell pasti.
- Harus dikombinasikan dengan analisis teknikal lain.

---

# Implementasi untuk Laravel + Vue + Python

## Python

Tugas:

- Mengambil data harga saham.
- Menghitung Relative Strength.
- Menghitung RS-Ratio.
- Menghitung RS-Momentum.
- Menghasilkan koordinat RRG.

Library:

- pandas
- numpy
- scipy

---

## Laravel

Backend:

- Menyimpan data harga.
- Menyimpan hasil RS-Ratio.
- Menyimpan hasil RS-Momentum.
- REST API.
- Scheduler harian.

---

## Vue

Frontend:

- Scatter Plot RRG.
- Animasi Tail.
- Filter sektor.
- Filter timeframe.
- Ranking saham.
- Watchlist.

Library:

- Apache ECharts
- Plotly
- Chart.js (scatter)

---

# Flow Sistem

Data Harga
↓

Python

↓

Hitung Relative Strength

↓

Hitung RS-Ratio

↓

Hitung RS-Momentum

↓

Simpan Database

↓

Laravel API

↓

Vue Dashboard

↓

Visualisasi RRG

---

# Kesimpulan

RRG merupakan alat visualisasi untuk membandingkan kekuatan relatif saham terhadap benchmark menggunakan dua indikator utama, yaitu **JdK RS-Ratio** dan **JdK RS-Momentum**. Posisi saham dalam empat kuadran (Leading, Weakening, Lagging, Improving) membantu investor melakukan screening dan memantau rotasi sektor. Namun, RRG bukan sistem trading dan sebaiknya dikombinasikan dengan analisis teknikal lainnya.