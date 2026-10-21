# Spesifikasi & Strategi Email Blast (Brevo SMTP)

Dokumen ini berisi panduan untuk mengoptimalkan pengiriman **Email Blast** (Broadcast) menggunakan **Brevo SMTP** di platform Avenir Research. 

## 1. Menghindari Tab "Promotions" (Masuk Primary Inbox)
Algoritma Gmail dan provider email modern secara otomatis mengkategorikan email ke tab **Promotions / Promosi** jika terdeteksi sebagai newsletter.
- **Dilarang keras** menggunakan struktur HTML email yang berat (banyak `<div>` berlapis, *background gradient*, atau warna-warni yang mencolok).
- **Dilarang** menggunakan tombol *Call-to-Action* (CTA) yang berukuran besar bergaya *button*. Gunakan format tautan teks (text link) biasa.
- **Harus** menggunakan desain yang seolah diketik oleh manusia (Personal Plain Text look). Struktur HTML harus dibatasi maksimal 600px, font standar (Arial/sans-serif), dan *background* putih polos.

## 2. Pengelolaan Kuota Harian (Brevo Free Limit: 300 / day)
Jika target pengguna/klien yang akan di-*blast* berada di angka ratusan (namun masih mendekati atau di atas batas harian 300), maka:
- **Gunakan Laravel Jobs (`SendEmailBlastJob`)**: Dilarang melakukan *looping* pengiriman email secara sinkron (`Mail::send`) langsung di dalam Controller. Hal ini akan menyebabkan server RTO (Request Timeout).
- **Teknik Drip-Feeding (Delay)**: Di dalam Controller, distribusikan *Job* dengan memberikan `delay()` secara bertahap (misal selang 2-3 detik per email).
  ```php
  // Contoh Drip-Feeding
  $delaySeconds = 0;
  foreach ($emails as $email) {
      \App\Jobs\SendEmailBlastJob::dispatch($email)->delay(now()->addSeconds($delaySeconds));
      $delaySeconds += 2; 
  }
  ```

## 3. Strategi Skalabilitas (Lebih dari 300 / 1.000+ Email)
Jika di masa depan target email melampaui 300 email/hari (misal target 1.000 atau 10.000+ email), **wajib** melakukan salah satu langkah operasional berikut:
1. **Upgrade Plan Brevo**: Beralih dari *Free Tier* (300/hari) ke paket *Starter* atau *Pro* (minimal 20k email/bulan tanpa limit harian).
2. **Migrasi ke AWS SES (Amazon Simple Email Service)**: Solusi paling hemat biaya untuk skala masif (~$0.10 per 1.000 email). Sangat direkomendasikan jika jumlah *subscriber* sudah di atas 10.000.
3. **Queue Rate Limiting (Throttle)**: Jika tetap menggunakan *Free Tier* dan ingin mengirim ke 1.000 orang, pengiriman harus dibagi ke beberapa hari menggunakan `Redis::throttle` (maksimal 300 per 24 jam). 

## 4. Requirement Eksekusi Jobs
Pastikan server produksi menjalankan **Laravel Queue Worker** agar Job yang tertunda dapat dikirim di latar belakang tanpa mengganggu *user experience*.
- Command: `php artisan queue:work --queue=default --daemon` atau dikonfigurasi melalui *Supervisor*.
