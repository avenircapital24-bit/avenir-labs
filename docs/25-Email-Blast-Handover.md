# Handover Modul Email Blast Brevo

Dokumen ini adalah titik awal untuk pengembang berikutnya yang melanjutkan modul Email Blast. Spesifikasi lengkap tetap berada di [`24-Brevo-Email-Blast-Integration-Specification.md`](./24-Brevo-Email-Blast-Integration-Specification.md).

## 1. Status Terakhir

Tanggal handover: **27 September 2026**. Branch aktif: **`staging`**.

| Commit | Perubahan |
| :--- | :--- |
| `db7bc98f` | Memperbaiki drag-and-drop Visual Block Builder, unggah gambar dari komputer, URL gambar server, dan kompatibilitas HTML email. |
| `eae26e1f` | Memblokir pengiriman ketika kuota email Brevo habis serta menampilkan status kuota pada UI. |

Kondisi saat handover:

- Visual Block Builder dapat menambah blok dari palet dan mengubah urutan blok pada canvas.
- File gambar dapat dijatuhkan ke canvas atau dipilih dari input file. File diunggah ke disk `public` dan HTML email memakai URL absolut dari server.
- Lampiran dokumen dikirim ke Brevo sebagai konten Base64 apabila file masih tersedia pada storage server.
- Kuota email diperoleh dari `GET /v3/account`. Sistem memilih kuota email dan mengabaikan kuota SMS/WhatsApp.
- Pengiriman langsung, kirim ulang dari daftar, email tes, dan job batch ditolak ketika kuota email bernilai `0`.
- Draft tetap dapat disimpan. Campaign tetap dapat dijadwalkan, tetapi kuota diperiksa kembali saat job benar-benar berjalan.
- Fitur subscribe/unsubscribe marketing belum diimplementasikan. Tautan footer saat ini hanya mengarah ke halaman profil dan belum menjadi mekanisme opt-out.

## 2. Arsitektur dan File Penting

| Area | File utama | Tanggung jawab |
| :--- | :--- | :--- |
| Controller | `app/Http/Controllers/Admin/EmailBlastController.php` | CRUD campaign, upload, test email, dispatch, dan status koneksi/kuota Brevo. |
| Brevo client | `app/Services/Brevo/BrevoEmailService.php` | Payload Brevo, batch 50 penerima, fallback individual, attachment, dan validasi kuota. |
| Resolusi audiens | `app/Services/Brevo/AudienceResolverService.php` | Mengubah target campaign menjadi daftar email unik. |
| Job pengiriman | `app/Jobs/ProcessEmailBlastJob.php` | Membuat recipient log, mengirim batch, dan memperbarui statistik campaign. |
| Scheduler | `app/Console/Commands/ProcessScheduledEmailBlastsCommand.php` | Mendispatch campaign berstatus `scheduled` yang sudah jatuh tempo. |
| Jadwal | `routes/console.php` | Menjalankan command email blast setiap menit. |
| Editor utama | `resources/js/Pages/Admin/EmailBlasts/Components/VisualBlockBuilder.vue` | Palet blok, drag-and-drop, editor properti, dan upload gambar. |
| Compiler HTML | `resources/js/Utils/emailTemplates/blockCompiler.js` | Menghasilkan HTML email dari blok visual. |
| Form | `Create.vue`, `Edit.vue`, `Step3ReviewSchedule.vue` | Guard kuota pada UI dan aksi simpan/jadwal/kirim. |
| Daftar campaign | `resources/js/Pages/Admin/EmailBlasts/Index.vue` | Status koneksi/kuota dan tombol dispatch. |

Alur pengiriman:

```mermaid
flowchart LR
    A[Admin membuat campaign] --> B{Aksi}
    B -->|Draft| C[(email_blasts)]
    B -->|Schedule| C
    B -->|Send now| D[Cek kuota Brevo]
    E[Laravel Scheduler] --> F[Process scheduled command]
    F --> G[ProcessEmailBlastJob]
    D --> G
    G --> H[Resolve audience]
    H --> I[Cek kuota lagi di service]
    I --> J[POST /v3/smtp/email]
    J --> K[(email_blast_recipients)]
```

## 3. Konfigurasi Produksi Wajib

Tambahkan konfigurasi berikut pada `.env` server:

```env
APP_URL=https://domain-produksi.example
BREVO_API_KEY=xkeysib-...
BREVO_SENDER_EMAIL=marketing@domain-produksi.example
BREVO_SENDER_NAME="Tim Avenir Research"
```

Sesudah mengubah environment:

```bash
php artisan config:clear
php artisan storage:link
```

Pastikan juga:

1. Domain dan sender sudah terverifikasi di Brevo.
2. `APP_URL` dan host request menggunakan HTTPS publik.
3. `/storage/email-images/...` dapat dibuka tanpa login dari internet.
4. Folder `storage/app/public/email-images` dan `email-attachments` persisten setelah deployment.
5. Cron menjalankan `php artisan schedule:run` setiap menit.
6. Queue worker aktif untuk campaign terjadwal karena command scheduler memakai `ProcessEmailBlastJob::dispatch()`.

Contoh cron:

```cron
* * * * * cd /path/to/avenir-new && php artisan schedule:run >> /dev/null 2>&1
```

Contoh worker:

```bash
php artisan queue:work --tries=3 --timeout=300
```

## 4. Catatan Gambar dan Lampiran

### Gambar di dalam isi email

Gambar **tidak dikirim sebagai attachment MIME/CID**. Alur yang dipakai saat ini:

1. Browser mengunggah gambar ke `POST /admin/email-blasts/upload-image`.
2. Server menyimpan file pada `storage/app/public/email-images`.
3. Server mengembalikan URL absolut berbentuk `https://host/storage/email-images/nama-file.ext`.
4. Compiler menyimpan URL tersebut pada atribut `src` dari `<img>`.
5. Mail client penerima mengambil gambar dari server ketika email dibuka.

Konsekuensinya, URL localhost, URL yang membutuhkan login, sertifikat HTTPS bermasalah, storage sementara, atau deployment yang menghapus file akan menghasilkan gambar rusak pada email.

### Lampiran dokumen

Lampiran yang memiliki `path` valid dibaca dari disk `public` lalu dikirim sebagai Base64 pada payload Brevo. Jika hanya memiliki `url`, URL diteruskan kepada Brevo. Jangan menghapus file lampiran sebelum campaign selesai diproses.

## 5. Perilaku Kuota Brevo

Method utama:

- `getEmailCredits()` membaca kuota email dari payload akun.
- `getEmailQuotaStatus()` mengubahnya menjadi `{credits, available}`.
- `assertEmailQuotaAvailable()` melemparkan `BrevoApiException` ketika kuota `0` atau nilai negatif selain `-1`.
- Nilai `-1` diperlakukan sebagai kuota tidak terbatas.
- Nilai `null` berarti format respons tidak dikenali; UI tidak menonaktifkan tombol secara proaktif.

Guard server tetap menjadi sumber kebenaran. UI hanya membantu admin mengetahui kondisi lebih awal.

Batasan saat ini: sistem hanya memblokir kuota kosong. Sistem belum membandingkan sisa kuota dengan jumlah seluruh penerima. Karena kuota juga dapat berubah selama proses, Brevo masih dapat menolak sebagian batch.

## 6. Cara Verifikasi Sebelum Produksi

Jalankan:

```bash
php artisan test tests/Unit/Services/BrevoEmailServiceTest.php
npm run build
php artisan route:list --name=email-blasts
php artisan schedule:list
```

Checklist manual:

1. Buka halaman create email blast dan pastikan status Brevo terhubung.
2. Jatuhkan satu blok teks dari palet ke canvas.
3. Ubah urutan dua blok dengan drag-and-drop.
4. Jatuhkan file PNG/JPG ke canvas dan buka URL hasil upload pada jendela incognito.
5. Kirim test email ke alamat internal dan periksa gambar pada Gmail serta Outlook.
6. Uji attachment PDF kecil.
7. Gunakan mock/test account dengan kuota `0` dan pastikan tombol kirim dinonaktifkan serta backend menolak request.
8. Buat campaign terjadwal beberapa menit ke depan dan pastikan scheduler serta worker memprosesnya.

Hasil verifikasi terakhir:

- `BrevoEmailServiceTest`: **9 test lulus, 22 assertion**.
- Build Vite produksi: **lulus**.
- PHP syntax check dan `git diff --check`: **lulus**.
- Feature test email blast belum dapat berjalan penuh pada SQLite karena migrasi lama memakai perintah MySQL `SHOW INDEXES FROM stock_prices`, terutama pada `2026_07_22_214500_update_stock_prices_table.php` dan `2026_07_29_000001_add_foreign_flow_to_stock_prices.php`. Ini adalah masalah infrastruktur test yang sudah ada, bukan kegagalan fitur email blast.

## 7. Risiko dan Backlog

Urutan prioritas yang disarankan:

1. **Subscribe/unsubscribe dan suppression list.** Saat ini `AudienceResolverService` belum mengecualikan user yang menolak email marketing. Jangan menggunakan `user_profiles.is_subscriber` sebagai consent marketing karena kolom tersebut menunjukkan akses paket berbayar.
2. **Webhook Brevo.** Sinkronkan unsubscribe, hard bounce, dan spam complaint ke suppression list lokal.
3. **One-click unsubscribe.** Tambahkan signed URL tanpa login beserta header `List-Unsubscribe` dan `List-Unsubscribe-Post`.
4. **Pengiriman asinkron untuk send-now.** Controller saat ini memakai `dispatchSync()`. Campaign besar dapat membuat request admin berjalan lama atau terkena timeout.
5. **Perbaikan migrasi SQLite.** Ganti pemeriksaan index berbasis `SHOW INDEXES` dengan implementasi yang kompatibel agar feature test dapat dijalankan pada CI.
6. **Lifecycle media.** Tentukan retensi file email dan pastikan cleanup tidak menghapus gambar yang masih direferensikan oleh email lama.
7. **Quota reservation.** Pertimbangkan validasi kuota terhadap estimasi jumlah penerima sebelum campaign dimulai.

Versi minimum unsubscribe yang dapat dibuat kemudian adalah tabel `email_suppressions` berisi email ternormalisasi, alasan, dan waktu; signed unsubscribe endpoint; serta filter global yang berlaku juga untuk target CSV/manual.

## 8. Runbook Masalah Umum

| Gejala | Pemeriksaan |
| :--- | :--- |
| Gambar tampil di editor tetapi rusak di inbox | Buka URL gambar tanpa login; periksa HTTPS, `storage:link`, host request, dan persistensi storage. |
| Tombol kirim tidak aktif | Periksa nilai kuota melalui endpoint `email-blasts.brevo-ping`. |
| Backend mengatakan kuota habis | Periksa paket email pada Brevo; jangan memakai nilai kuota SMS sebagai acuan. |
| Campaign terjadwal tidak jalan | Periksa cron, `php artisan schedule:list`, queue connection, dan queue worker. |
| Campaign berstatus `failed` | Periksa `storage/logs/laravel.log` dan `error_message` pada recipient. |
| Sebagian penerima gagal | Batch otomatis mencoba fallback individual; lihat halaman detail campaign untuk alamat dan pesan error. |
| Attachment hilang | Pastikan `attachments[].path` masih ada pada disk `public` ketika job berjalan. |

## 9. Dokumen Legacy

`app/website/baru/EMAIL_BLAST_SETUP.md` menjelaskan prototipe lama berbasis **Resend + Supabase Edge Function**. Implementasi Laravel aktif menggunakan **Brevo**. Dokumen legacy tidak boleh dijadikan panduan deployment modul admin saat ini.
