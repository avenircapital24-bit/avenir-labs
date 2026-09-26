# Spesifikasi Teknis & Panduan Integrasi Brevo Email Marketing

Dokumen ini mendefinisikan arsitektur teknis, alur data (*data flow*), strategi segmentasi audiens, mekanisme *batch broadcast*, penanganan lampiran, antarmuka pengguna, serta panduan operasional untuk modul **Email Blast & Marketing (Integrasi Brevo API v3)** pada platform Avenir Research.

> **Status per 27 September 2026:** implementasi aktif menggunakan Laravel + Brevo. Perubahan terakhir mencakup perbaikan drag-and-drop dan upload gambar (`db7bc98f`) serta guard kuota kosong (`eae26e1f`). Untuk ringkasan operasional, batasan, dan pekerjaan lanjutan, baca [`25-Email-Blast-Handover.md`](./25-Email-Blast-Handover.md).

---

## 1. Latar Belakang & Gambaran Umum

Platform Avenir Research menyediakan layanan riset pasar modal, berita emiten, dan laporan intelijen kepemilikan saham. Untuk membangun *engagement*, mendistribusikan laporan riset baru, dan melakukan kampanye pemasaran kepada member serta mitra, sistem dilengkapi dengan mesin **Email Blast & Broadcast** mandiri yang terintegrasi langsung dengan **Brevo API (v3)**.

### Keunggulan & Tujuan Sistem:
1. **Segmentasi Audiens Dinamis**: Memfilter target penerima secara presisi berdasarkan status langganan (*Active*, *Trial*, *Expired*, *Free*), peran pengguna (*Spatie RBAC Roles*), daftar manual (*CSV / Raw List*), atau seluruh pengguna terdaftar.
2. **High-Throughput Batch Delivery**: Mengirimkan siaran massal dengan memanfaatkan fitur `messageVersions` dari Brevo API dalam potongan (*chunks*) 50 penerima per HTTP request untuk efisiensi jaringan dan kecepatan pengiriman.
3. **Isolasi Kegagalan Otomatis (Smart Fallback)**: Jika suatu *chunk* gagal dikirim secara *batch* (misal ada salah satu alamat email yang diblacklist), sistem secara otomatis beralih ke pengiriman individual untuk mengisolasi kegagalan tanpa membatalkan pengiriman ke penerima lainnya.
4. **Visual Block Builder & Template Brevo**: Fleksibilitas memilih antara penyusunan konten via *Visual Block Builder* internal dengan tema responsif dark-mode Avenir atau menggunakan *Template ID* yang telah didesain di dashboard Brevo.
5. **Dukungan Media & Lampiran Dokumen**: Pengunggahan gambar inline/banner (maksimal 5MB) dan dokumen lampiran seperti PDF riset, spreadsheet Excel, atau berkas arsip (maksimal 15MB) yang otomatis di-encode base64 atau disematkan URL publiknya.
6. **AI Assistant & Spam Score Guard**: Dilengkapi fitur pembuatan draf email dengan bantuan LLM Prompt Modal serta analisis skor potensi spam (*Spam Score Card*) sebelum pengiriman.
7. **Pengujian Instan & Penjadwalan**: Fitur *Send Quick Test* ke email admin dengan substitusi variabel nama/email (`{{name}}`, `{{email}}`) serta penjadwalan waktu pengiriman via Laravel Scheduler.

---

## 2. Arsitektur Teknis & Diagram Alur

```mermaid
graph TD
    subgraph Admin_Interface [Admin Panel Vue 3 + Inertia]
        UI[Visual Block Builder / Form] -->|1. Simpan Draft / Jadwal / Kirim| Controller[EmailBlastController]
        UI -->|Uji Coba Cepat| TestEndpoint[sendQuickTest / sendTest]
        UI -->|Upload Media| MediaEndpoint[uploadImage / uploadAttachment]
    end

    subgraph Core_Services [Application Core & Jobs]
        Controller -->|Dispatch Job| Job[ProcessEmailBlastJob]
        Cron[Laravel Scheduler / Cron] -->|Setiap Menit| Cmd[ProcessScheduledEmailBlastsCommand]
        Cmd -->|Dispatch Due Blast| Job
        
        Job -->|2. Resolusi Audiens Target| Resolver[AudienceResolverService]
        Resolver -->|Query Users / Profiles / Roles| DB[(Database MySQL/PostgreSQL)]
        Job -->|3. Bulk Insert Pending Recipients| DB_Recipients[(email_blast_recipients)]
        
        Job -->|4. Siaran Massal Batching 50/req| BrevoService[BrevoEmailService]
    end

    subgraph External_API [Brevo API v3 Cloud]
        BrevoService -->|POST /v3/smtp/email| BrevoAPI[Brevo SMTP / Transactional API]
        TestEndpoint -->|POST /v3/smtp/email| BrevoAPI
        Controller -->|GET /v3/account| BrevoPing[Brevo Health Check Ping]
    end

    BrevoAPI -->|Deliver Messages| Inbox[Kotak Masuk Member / Mitra]
    Job -->|5. Update Status & Message ID| DB_Recipients
    Job -->|6. Update Rekapitulasi Selesai| DB
```

---

---

## 3. Panduan Setup Brevo & Koneksi Domain (Sumopod DNS)

Domain yang digunakan untuk operasional email marketing Avenir (`avenirresearch.web.id` / `avenir.co.id`) dikelola melalui provider domain & hosting **Sumopod**. Agar email yang dikirim melalui Brevo memiliki reputasi *deliverability* tinggi (masuk ke Inbox utama, bukan folder Spam/Promotions) serta tidak ditolak oleh server penerima (seperti Gmail, Yahoo, Microsoft 365), domain harus diautentikasi dengan standar keamanan email modern (**DKIM, SPF, DMARC**).

Berikut adalah panduan langkah demi langkah (*step-by-step setup guide*):

```mermaid
flowchart TD
    Step1["1. Buat API Key di Brevo Dashboard"] --> Step2["2. Daftarkan Domain di Brevo (Senders & Domains)"]
    Step2 --> Step3["3. Buka DNS Management di Provider Sumopod"]
    Step3 --> Step4["4. Tambahkan DNS Records (DKIM, Brevo Code, SPF, DMARC)"]
    Step4 --> Step5["5. Verifikasi & Autentikasi Domain di Brevo"]
    Step5 --> Step6["6. Buat Senders Email di Brevo (misal: marketing@avenirresearch.web.id)"]
    Step6 --> Step7["7. Isi .env Laravel (BREVO_API_KEY, SENDER_EMAIL, SENDER_NAME)"]
    Step7 --> Step8["8. Jalankan Brevo Ping Test di Admin Panel Avenir"]
```

---

### Langkah 1: Pembuatan API Key di Brevo

1. Masuk (*Login*) ke akun Brevo di [https://app.brevo.com](https://app.brevo.com).
2. Klik nama profil akun di pojok kanan atas, lalu pilih menu **SMTP & API** (atau buka menu navigasi **Settings > SMTP & API Keys**).
3. Pada tab **API Keys**, klik tombol **Generate a new API key**.
4. Beri nama API Key yang deskriptif, misalnya: `Avenir-Production-App` atau `Avenir-Local-Dev`.
5. Klik **Generate**.
6. **PENTING**: Salin (*copy*) string API Key yang diawali dengan `xkeysib-...` dan simpan di tempat aman. String ini hanya akan ditampilkan satu kali oleh Brevo.

---

### Langkah 2: Menambahkan Domain & Mengambil Rekam DNS Autentikasi

1. Pada dashboard Brevo, buka menu profil di kanan atas > **Senders, Domains & Dedicated IPs**.
2. Pilih tab **Domains**, lalu klik tombol **Add a domain**.
3. Masukkan nama domain yang dibeli/dikelola di **Sumopod**, misalnya: `avenirresearch.web.id`.
4. Brevo akan menampilkan halaman panduan autentikasi dengan beberapa entri DNS record khusus:
   - **Brevo Code (Domain Ownership Verification)**: Tipe `TXT`
   - **DKIM (DomainKeys Identified Mail)**: Tipe `TXT` (biasanya dengan host `mail._domainkey`)
   - **DMARC**: Tipe `TXT` (host `_dmarc`)

---

### Langkah 3: Konfigurasi DNS Record di Provider Sumopod

1. Buka dan login ke portal Client / cPanel / Control Panel **Sumopod**.
2. Masuk ke menu **Domain Management** atau **Zone Editor (DNS Management)** untuk domain `avenirresearch.web.id`.
3. Tambahkan rekam DNS (*DNS Records*) sesuai nilai yang diberikan oleh dashboard Brevo:

| Tipe Record | Name / Host | Nilai / Value / Target | TTL | Keterangan |
| :--- | :--- | :--- | :--- | :--- |
| **TXT** | `@` atau `avenirresearch.web.id.` | `brevo-code:xxxxxxxxxxxxxxxxxxxx` | `3600` (Auto) | Verifikasi kepemilikan domain oleh Brevo. |
| **TXT** | `mail._domainkey` | `k=rsa; p=MIGfMA0GCSqGSIb3DQEBAQUAA...` *(nilai DKIM dari Brevo)* | `3600` (Auto) | Kunci kriptografi DKIM untuk menandatangani email resmi. |
| **TXT** | `_dmarc` | `v=DMARC1; p=none; rua=mailto:dmarc@avenirresearch.web.id` | `3600` (Auto) | Kebijakan DMARC untuk proteksi spoofing & phising. |
| **TXT** *(SPF)* | `@` atau `avenirresearch.web.id.` | `v=spf1 include:spf.brevo.com ~all` | `3600` (Auto) | Jika sudah ada SPF hosting Sumopod, gabungkan: `v=spf1 include:_spf.sumopod.com include:spf.brevo.com ~all`. |

4. Simpan seluruh rekam DNS di Sumopod.
5. Tunggu proses propagasi DNS (biasanya 5 menit hingga 2 jam).
6. Kembali ke dashboard Brevo pada halaman Domain, lalu klik tombol **Check Configuration / Authenticate this domain**.
7. Pastikan status domain berubah menjadi **"Authenticated"** dengan centang hijau pada DKIM dan kepemilikan domain.

---

### Langkah 4: Menambahkan & Memverifikasi Sender (Email Pengirim)

1. Pada dashboard Brevo, pilih tab **Senders** (di bawah menu *Senders, Domains & Dedicated IPs*).
2. Klik tombol **Add a sender**.
3. Isi data pengirim resmi:
   - **From Name**: `Tim Avenir Research` (atau `Avenir Intelligence`)
   - **From Email**: `marketing@avenirresearch.web.id` (harus menggunakan domain yang telah diautentikasi di Sumopod)
4. Klik **Save**.
5. Brevo akan mengirimkan email kode verifikasi ke `marketing@avenirresearch.web.id` (buka Webmail/Email Client Sumopod Anda).
6. Masukkan kode verifikasi atau klik tautan verifikasi pada email tersebut.
7. Status sender kini menjadi **Verified & Ready to use**.

---

### Langkah 5: Konfigurasi Environment Aplikasi Laravel

Buka file `.env` di server/root proyek Avenir dan sesuaikan variabel Brevo dengan data yang telah dibuat:

```env
# ==============================================================================
# BREVO EMAIL MARKETING CONFIGURATION (Domain: Sumopod Provider)
# ==============================================================================
BREVO_API_KEY=xkeysib-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
BREVO_SENDER_EMAIL=marketing@avenirresearch.web.id
BREVO_SENDER_NAME="Tim Avenir Research"
```

Setelah memperbarui `.env`, jalankan perintah pembersihan cache konfigurasi Laravel:
```bash
php artisan config:clear
```

---

### Langkah 6: Pengujian Koneksi & Validasi di Platform Avenir

1. **Uji Koneksi API (Health Check Ping)**:
   - Buka Admin Panel Avenir di browser: `/admin/email-blasts/create`.
   - Di pojok kanan form atau status bar, sistem melakukan pengecekan otomatis via endpoint `GET /admin/email-blasts/api/brevo-ping`.
   - Sistem akan menampilkan status **"Brevo API Terhubung"** beserta detail kuota akun.
2. **Uji Coba Pengiriman Cepat (Send Quick Test)**:
   - Pada halaman pembuatan email blast (*Step 3: Review & Schedule*), masukkan email admin pribadi Anda pada form *Send Test Email*.
   - Klik tombol **"Kirim Email Uji Coba"**.
   - Cek kotak masuk (*Inbox*) email Anda untuk memverifikasi bahwa pengirim tampil sebagai `Tim Avenir Research <marketing@avenirresearch.web.id>`, format HTML dark-mode tampil rapi, dan personalisasi nama/email berfungsi sempurna.

---

## 4. Skema Database & Model Eloquent

Integrasi ini menggunakan 2 tabel database utama: `email_blasts` dan `email_blast_recipients`.

```mermaid
erDiagram
    USERS ||--o{ EMAIL_BLASTS : creates
    EMAIL_BLASTS ||--|{ EMAIL_BLAST_RECIPIENTS : contains
    USERS ||--o{ EMAIL_BLAST_RECIPIENTS : targets

    EMAIL_BLASTS {
        bigint id PK
        string title
        string mode "custom_content | brevo_template"
        string subject
        longtext body_content
        unsigned_bigint brevo_template_id
        json template_params
        json attachments
        string sender_name
        string sender_email
        string target_type "all_users | subscription_status | role | custom_csv | manual_list"
        json target_criteria
        unsigned_int total_recipients
        unsigned_int sent_count
        unsigned_int failed_count
        string status "draft | scheduled | processing | completed | failed | cancelled"
        timestamp scheduled_at
        timestamp started_at
        timestamp completed_at
        uuid created_by FK
        timestamps timestamps
    }

    EMAIL_BLAST_RECIPIENTS {
        bigint id PK
        foreign_id email_blast_id FK
        uuid user_id FK
        string email
        string name
        string status "pending | sent | failed"
        string brevo_message_id
        text error_message
        timestamp sent_at
        timestamps timestamps
    }
```

### File Migrasi:
1. `database/migrations/2026_09_23_170000_create_email_blasts_and_recipients_tables.php`
2. `database/migrations/2026_09_23_204821_add_attachments_to_email_blasts_table.php`

### Relasi Model Eloquent:
- **`App\Models\EmailBlast`**:
  - `creator()`: `BelongsTo` ke `App\Models\User` melalui `created_by`.
  - `recipients()`: `HasMany` ke `App\Models\EmailBlastRecipient` melalui `email_blast_id`.
  - *Casts*: `attachments` (array), `template_params` (array), `target_criteria` (array), `scheduled_at` (datetime), `started_at` (datetime), `completed_at` (datetime).
- **`App\Models\EmailBlastRecipient`**:
  - `emailBlast()`: `BelongsTo` ke `App\Models\EmailBlast`.
  - `user()`: `BelongsTo` ke `App\Models\User`.
  - *Casts*: `sent_at` (datetime).

---

## 5. Layanan Penyelesai Audiens (*Audience Resolver Service*)

File: `app/Services/Brevo/AudienceResolverService.php`

Service ini bertugas memetakan kriteria segmentasi dari input admin menjadi daftar penerima yang telah dinormalisasi (*array of recipients: `{user_id, email, name}`*) dengan validasi format email dan pembersihan duplikasi (*unique by email*).

| Target Type | Nilai Kriteria | Logika Resolusi |
| :--- | :--- | :--- |
| `all_users` | - | Mengambil seluruh record `User` yang memiliki email valid. |
| `subscription_status` | `active` | Mengambil user yang memiliki `user_profiles.is_subscriber = 1`, `subscription_ends_at > now()`, paket bukan `trial`, serta seluruh mitra terverifikasi (`partners.is_verified = 1`). |
| | `trial` | Mengambil user dengan `user_profiles.subscription_package_id = 'trial'` dan masa aktif belum kedaluwarsa. |
| | `expired` | Mengambil user dengan `user_profiles.subscription_ends_at <= now()`. |
| | `free` | Mengambil user terdaftar yang tidak memiliki riwayat langganan aktif. |
| `role` | `roles: ['subscriber', 'mitra', ...]` | Mengambil user berdasarkan relasi peran *Spatie RBAC* (`User::role(...)`). |
| `manual_list` / `custom_csv` | `raw_emails` atau `selected_emails` | Melakukan parsing teks multi-baris/koma dengan regex: mendukung format `user@domain.com` maupun `Nama Lengkap <user@domain.com>`. |

---

## 6. Layanan Klien Brevo (*Brevo Email Service*)

File: `app/Services/Brevo/BrevoEmailService.php`

Service ini membungkus HTTP Client Laravel untuk berkomunikasi langsung dengan REST API Brevo v3.

### Method Utama:

#### 1. `sendTransactionalEmail(array $payload): array`
- Mengirim satu email transaksional ke endpoint `https://api.brevo.com/v3/smtp/email`.
- Header: `api-key: {BREVO_API_KEY}`, `Accept: application/json`, `Content-Type: application/json`.
- Melemparkan `BrevoApiException` jika API mengembalikan respons status `>= 400`.

#### 2. `sendBatchBroadcast(array $recipients, array $blastData): array`
- Melakukan siaran massal dengan memecah daftar penerima menjadi *chunks* berukuran **50 penerima**.
- Memanfaatkan properti `messageVersions` pada payload Brevo untuk melakukan personalisasi dinamis (`{{name}}`, `{{email}}`) per penerima dalam **1 kali HTTP Request per chunk**.
- **Isolasi Kegagalan (Fallback)**: Jika pengiriman chunk secara batch menghasilkan exception (misal salah satu email terblokir/blacklist), service secara otomatis mengulang pengiriman khusus chunk tersebut secara **individual** per recipient, sehingga email valid tetap berhasil dikirim dan recipient bermasalah dicatat sebagai `failed`.
- Mengembalikan rekapitulasi: `['success_count' => int, 'failed_count' => int, 'results' => array]`.

#### 3. `wrapCleanEmailHtml(string $content, string $subject, string $senderName): string`
- Membungkus konten HTML dari WYSIWYG / Block Builder ke dalam kerangka HTML email berstandar korporat Avenir Research.
- Desain *responsive dark-theme* (`#060a08` & `#0c120f`) dengan aksen hijau emerald (`#10b981`), header resmi Avenir, typography clean, dan footer kepatuhan PT Avenir Riset Ekosistem.

#### 4. `ping(): bool` & `getAccountInfo(): array`
- Memeriksa konektivitas dan keabsahan API Key dengan melakukan query ke `https://api.brevo.com/v3/account`.

#### 5. `getEmailCredits()`, `getEmailQuotaStatus()` & `assertEmailQuotaAvailable()`
- Memilih kuota **email** dari payload akun dan mengabaikan plan SMS/WhatsApp.
- Nilai `0` memblokir pengiriman langsung, pengiriman email tes, dispatch ulang, dan batch job.
- Nilai `-1` diperlakukan sebagai kuota tidak terbatas; `null` menunjukkan bahwa format kuota tidak dikenali.
- Pemeriksaan dilakukan lagi di `sendBatchBroadcast()` agar request langsung atau job terjadwal tidak dapat melewati guard pada UI.

---

## 7. Penanganan Lampiran (*Attachments*) & Media

Sistem mendukung 2 jenis aset pada email blast:

### A. Gambar Inline / Banner
- Endpoint: `POST /admin/email-blasts/upload-image`
- File disimpan pada storage publik: `storage/app/public/email-images/`
- Batas ukuran: Maksimal **5 MB** (Mimes: `jpg, jpeg, png, webp, gif`).
- URL absolut dari host request langsung disematkan ke dalam tag `<img>` pada template email.
- Gambar bukan attachment MIME/CID. Mail client mengambil gambar dari URL server ketika pesan dibuka.
- Server produksi wajib memakai HTTPS, menjalankan `php artisan storage:link`, dan membuka `/storage/email-images/...` tanpa autentikasi.
- File harus tetap tersedia setelah deployment. URL lokal, private, atau file pada storage sementara akan menyebabkan gambar rusak di inbox.

### B. Lampiran Dokumen Resmi (*Attachments*)
- Endpoint: `POST /admin/email-blasts/upload-attachment`
- File disimpan pada storage publik: `storage/app/public/email-attachments/`
- Batas ukuran: Maksimal **15 MB** (Mimes: `pdf, xlsx, xls, csv, doc, docx, ppt, pptx, zip, png, jpg, jpeg`).
- **Mekanisme Pengiriman ke Brevo**:
  Jika file tersimpan di storage lokal, sistem membaca isi berkas dan meng-encode-nya menjadi **Base64** (`content: base64_encode(...)`). Jika berupa tautan eksternal, sistem menyematkannya via parameter `url`. Brevo API akan menyematkan file tersebut sebagai lampiran unduh resmi pada email penerima.

```json
"attachment": [
  {
    "name": "Avenir_Quarterly_Report_Q3.pdf",
    "content": "JVBERi0xLjQKJcOkw7zDtsOfcdc..."
  }
]
```

---

## 8. Alur Eksekusi & Background Queue Jobs

File: `app/Jobs/ProcessEmailBlastJob.php`

### Siklus Hidup Eksekusi Pengiriman:
1. **Validasi Status**: Memastikan status blast bukan `cancelled` atau `completed`.
2. **Pembaruan Status Awal**: Mengubah `status` menjadi `processing` dan mencatat `started_at = now()`.
3. **Penyelesaian Audiens**: Memanggil `AudienceResolverService::resolve(...)`.
4. **Pembersihan & Bulk Insert**: Menghapus entri recipient pending sebelumnya (jika ada) dan melakukan `DB::table('email_blast_recipients')->insert(...)` dalam pecahan 500 baris.
5. **Eksekusi Pengiriman Batch**: Memanggil `BrevoEmailService::sendBatchBroadcast(...)`.
6. **Pembaruan Log Penerima**: Memperbarui status setiap record penerima (`status = 'sent'|'failed'`, `brevo_message_id`, `error_message`, `sent_at`).
7. **Pembaruan Rekap Akhir**: Memperbarui kolom `sent_count`, `failed_count`, `status = 'completed'`, dan `completed_at = now()`.

---

## 9. Penjadwalan Otomatis (*Scheduled Broadcast*)

File: `app/Console/Commands/ProcessScheduledEmailBlastsCommand.php`

Command ini memproses campaign yang dijadwalkan ketika waktu eksekusi telah tercapai.

### Signature Command:
```bash
php artisan email-blast:process-scheduled
```

### Konfigurasi Cron (`routes/console.php`):
```php
// Dijalankan otomatis setiap menit oleh daemon Laravel Scheduler
Schedule::command('email-blast:process-scheduled')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();
```

---

## 10. Antarmuka Admin Panel (Vue 3 + Inertia)

Modul frontend terletak di `resources/js/Pages/Admin/EmailBlasts/`.

### Struktur Komponen Frontend:

```
resources/js/Pages/Admin/EmailBlasts/
├── Index.vue                   # Daftar email blast, metrik, filter status & pencarian
├── Create.vue                  # Wizard 3-langkah pembuatan kampanye email baru
├── Edit.vue                    # Edit kampanye berstatus draft/scheduled
├── Show.vue                    # Detail hasil pengiriman, log per penerima, dan live status
├── useEmailBlast.js            # Composable state management, form handlers & validasi
└── Components/
    ├── StepHeader.vue               # Indikator visual progress langkah wizard (1, 2, 3)
    ├── Step1CategoryAndAudience.vue  # Segmentasi target penerima & pemilihan mode
    ├── Step2ContentEditor.vue       # Editor visual, AI generator, attachments, auto-fill
    ├── Step3ReviewSchedule.vue      # Ringkasan, live test preview, dan opsi penjadwalan
    ├── VisualBlockBuilder.vue       # Drag & drop/klik visual builder blok email
    ├── SpamScoreCard.vue            # Analisis potensi spam konten email
    ├── LlmPromptModal.vue           # Modal prompt generator AI untuk konten email
    ├── EmailPreviewModal.vue        # Modal simulasi preview tampilan email di mobile & desktop
    └── EmailBlastDatePicker.vue     # Komponen custom date & time picker penjadwalan
```

### Fitur Unggulan UI:
1. **Auto-Fill Konten Cepat**: Mengambil judul, ringkasan, dan tautan dari **50 Artikel Terbaru**, **50 Berita Terkini**, atau **50 Riset Baru** secara instan ke dalam editor email.
2. **Visual Block Builder**: Menyediakan blok siap pakai: *Header Logo*, *Hero Banner*, *Text Paragraf*, *Call-to-Action Button*, *Divider*, *Callout Box*, dan *Disclaimer Footer*.
3. **Live Personalization Tags**: Mendukung tag dinamis `{{name}}` dan `{{email}}` yang dapat disisipkan langsung ke subjek maupun isi pesan.
4. **Real-Time Spam Analysis**: Mendeteksi kata-kata pemicu spam (*all caps, spam trigger keywords, excessive punctuation*) secara lokal di browser sebelum pengiriman.

---

## 11. Daftar Endpoint API & Route Web

Seluruh rute dilindungi oleh middleware `auth` dan hak akses `role:admin`.

| Metode | URI | Handler | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/email-blasts` | `EmailBlastController@index` | Menampilkan tabel riwayat email blast. |
| `GET` | `/admin/email-blasts/create` | `EmailBlastController@create` | Menampilkan wizard pembuatan email blast baru. |
| `POST` | `/admin/email-blasts` | `EmailBlastController@store` | Menyimpan draft, menjadwalkan, atau mengirim langsung. |
| `GET` | `/admin/email-blasts/{email_blast}` | `EmailBlastController@show` | Menampilkan detail statistik dan log penerima. |
| `GET` | `/admin/email-blasts/{email_blast}/edit` | `EmailBlastController@edit` | Membuka form edit untuk draft/scheduled blast. |
| `PUT/PATCH` | `/admin/email-blasts/{email_blast}` | `EmailBlastController@update` | Memperbarui data draft/scheduled blast. |
| `DELETE` | `/admin/email-blasts/{email_blast}` | `EmailBlastController@destroy` | Menghapus data email blast. |
| `POST` | `/admin/email-blasts/upload-image` | `EmailBlastController@uploadImage` | Mengunggah gambar inline banner email. |
| `POST` | `/admin/email-blasts/upload-attachment` | `EmailBlastController@uploadAttachment` | Mengunggah file dokumen lampiran. |
| `POST` | `/admin/email-blasts/send-quick-test` | `EmailBlastController@sendQuickTest` | Mengirim email uji coba instan (tanpa simpan draft). |
| `POST` | `/admin/email-blasts/{email_blast}/send-test` | `EmailBlastController@sendTest` | Mengirim email uji coba dari draft yang ada. |
| `POST` | `/admin/email-blasts/{email_blast}/dispatch` | `EmailBlastController@dispatchBlast` | Memicu pengiriman segera untuk blast yang tertunda. |
| `POST` | `/admin/email-blasts/{email_blast}/cancel` | `EmailBlastController@cancel` | Membatalkan pengiriman email blast. |
| `GET` | `/admin/email-blasts/api/brevo-ping` | `EmailBlastController@brevoPing` | Mengetes koneksi dan kuota akun Brevo. |

---

## 12. Panduan Pengujian (*Automated Testing*)

Modul ini telah dilengkapi dengan unit dan feature tests lengkap menggunakan **PHPUnit / Mockery**.

### Berkas Test:
1. `tests/Feature/Jobs/ProcessEmailBlastJobTest.php` - Pengujian alur job siaran massal dan mock HTTP Brevo.
2. `tests/Feature/Jobs/ProcessEmailBlastRoleTargetTest.php` - Pengujian segmentasi audiens berbasis Spatie Role.
3. `tests/Feature/Jobs/SendBrevoEmailRecipientJobTest.php` - Pengujian fallback pengiriman per penerima dan penanganan exception.
4. `tests/Feature/Admin/EmailBlastControllerTest.php` - Pengujian controller, validasi form, upload file, dan dispatch action.
5. `tests/Unit/Services/BrevoEmailServiceTest.php` - Pengujian service klien Brevo API.
6. `tests/Unit/Services/AudienceResolverServiceTest.php` - Pengujian filter status langganan dan parser CSV manual.

### Cara Menjalankan Test:
```bash
# Menjalankan seluruh pengujian email blast
php artisan test --filter=EmailBlast

# Menjalankan pengujian service Brevo saja
php artisan test --filter=BrevoEmailServiceTest
```

Catatan handover: unit test service terakhir lulus **9 test / 22 assertion** dan build Vite produksi lulus. Feature test penuh saat ini terhalang oleh migrasi lama yang menjalankan sintaks MySQL `SHOW INDEXES` ketika test memakai SQLite. Lihat dokumen handover untuk detail file migrasi.

---

## 13. Panduan Pemecahan Masalah (*Troubleshooting*)

### 1. Pesan Gagal: `Brevo API key is not configured.`
- **Penyebab**: Variabel `BREVO_API_KEY` pada file `.env` belum diisi atau konfigurasi aplikasi masih ter-cache.
- **Solusi**:
  ```bash
  php artisan config:clear
  ```
  Pastikan `BREVO_API_KEY` terisi dengan benar di file `.env`.

### 2. Error Brevo: `401 Unauthorized` atau `403 Forbidden`
- **Penyebab**: API key tidak memiliki izin akses ke modul Transactional Email / SMTP di dashboard Brevo, atau IP server terblokir.
- **Solusi**: Buat API Key baru (v3) pada menu **Brevo Dashboard > SMTP & API > API Keys** dan pastikan akun Brevo sudah teraktivasi.

### 3. Error Brevo: `400 Bad Request (Invalid sender email)`
- **Penyebab**: Alamat email pengirim (`BREVO_SENDER_EMAIL`) belum diverifikasi sebagai *Authenticated Sender / Domain* di dashboard Brevo.
- **Solusi**: Daftarkan dan verifikasi domain/email pengirim di **Brevo > Senders & IP > Senders**.

### 4. Email Terjadwal Tidak Terkirim
- **Penyebab**: Laravel scheduler (`php artisan schedule:run`) tidak berjalan di server produksi.
- **Solusi**: Pastikan Cron Job server telah dikonfigurasi:
  ```crontab
  * * * * * cd /path-to-avenir && php artisan schedule:run >> /dev/null 2>&1
  ```
  Atau jika menggunakan Supervisor/Queue Worker, pastikan worker aktif:
  ```bash
  php artisan queue:work --tries=3
  ```

### 5. Gambar Tampil di Editor tetapi Rusak di Inbox
- **Penyebab umum**: URL gambar memakai localhost/HTTP, `/storage` belum ditautkan, file hilang setelah deployment, atau URL membutuhkan login.
- **Solusi**: buka URL `<img src>` melalui browser incognito. Pastikan URL memakai HTTPS publik dan jalankan `php artisan storage:link`.

### 6. Pengiriman Ditolak karena Kuota Habis
- Buka halaman daftar email blast dan periksa status koneksi serta kuota Brevo.
- Draft dan penjadwalan masih dapat disimpan, tetapi job akan tetap menolak pengiriman jika kuota masih kosong saat dieksekusi.
- Tambah kuota/tunggu reset Brevo, lalu dispatch kembali campaign yang gagal atau masih berupa draft/scheduled.

---

## 14. Batasan Kepatuhan Email Marketing

Modul belum memiliki subscribe/unsubscribe dan suppression list yang benar-benar berfungsi. Tautan footer default masih menuju halaman profil. `user_profiles.is_subscriber` adalah status paket berbayar dan bukan bukti consent marketing.

Sebelum penggunaan blast berskala besar, implementasi berikut disarankan:

1. suppression list lokal yang berlaku pada semua tipe target, termasuk CSV/manual;
2. signed unsubscribe URL yang dapat digunakan tanpa login;
3. sinkronisasi webhook unsubscribe, bounce, dan complaint dari Brevo;
4. header one-click unsubscribe; dan
5. audit waktu serta sumber consent.
