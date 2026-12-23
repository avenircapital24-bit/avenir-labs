# Avenir Research Platform & CMS Dashboard

Platform CMS, Portal Publikasi Riset Keuangan Eksklusif, dan **Avenir Terminal V2** berbasis **Laravel 11**, **Vue 3 (Inertia.js)**, dan **Tailwind CSS v4** yang dioptimalkan dengan estetika premium bertema **Dark Emerald** (`#121614` / `#090b0a`).

Platform ini didesain khusus untuk publikasi riset investasi saham Indonesia (IDX), analisis data kuantitatif harian (*End-of-Day*), serta terminal pasar finansial interaktif.

---

## Owner & Integrator
- **Platform Owner**: [Avenir Research](https://www.researchavenir.com/)
- **Developer / Integrator**: [@hasanarofid.site](https://hasanarofid.site)

---

## Central Documentation Hub (`docs/guide/`)

Dokumentasi proyek telah dipecah secara rapi dan komprehensif ke dalam beberapa modul spesifik di direktori `docs/guide/`. Silakan pilih topik yang ingin dipelajari:

| Modul Dokumentasi | Topik Utama & Cakupan |
| :--- | :--- |
| **[Arsitektur Sistem & Tech Stack](./docs/guide/01-architecture-and-tech-stack.md)** | Tech Stack (Laravel 11, Vue 3, Inertia, Python Engine), Diagram Arsitektur (Mermaid), Keamanan RBAC, & Integrasi Cloudflare R2 Storage. |
| **[Struktur Folder Terperinci](./docs/guide/02-folder-structure.md)** | Peta seluruh direktori (`app/`, `resources/js/`, `python_scripts/`, `routes/`, `database/`), fungsi controller, service, dan composables. |
| **[Alur & Proses Bisnis Utama](./docs/guide/03-business-flow.md)** | Diagram alur publikasi riset & paywall, Avenir Terminal V2 flow, Desk Brief & Market Intelligence, Sistem Mitra Affiliate, dan Supabase Migration. |
| **[Formula & Calculation Engine](./docs/guide/04-formulas-and-engines.md)** | Spesifikasi matematis Market Regime Score (0-100), Price Trend, Flow, Breadth, Sector Confluence, Financial Ratio Composables, & 39 Screener Rules Python. |
| **[Skema Database & Rute API](./docs/guide/05-api-and-database.md)** | Entity Relationship Diagram (ERD), skema tabel utama, relasi model Eloquent, dan pemetaan rute Web & API (`routes/web.php`). |
| **[Integrasi Brevo Email Blast](./docs/24-Brevo-Email-Blast-Integration-Specification.md)** | Arsitektur, setup domain/sender, segmentasi audiens, pengiriman batch, media, kuota, dan troubleshooting Brevo. |
| **[Handover Email Blast](./docs/25-Email-Blast-Handover.md)** | Status implementasi terakhir, konfigurasi produksi, checklist verifikasi, risiko, dan backlog untuk pengembang berikutnya. |

---

## Fitur Utama Platform

1. **Research Metadata CMS & Paywall Control**:
   - Pengelolaan metadata riset saham (Kode Ticker, Target Price, Buy Range, Tipe Analisis).
   - Pembatasan file PDF riset (*Free vs Paid Paywall*) berbasis status berlangganan pengguna.
2. **Avenir Terminal V2 (Interactive Analytics Terminal)**:
   - **29 Screener Technical**: *Quiet Volume Strong Close*, *Resistance Breakout*, *Bid Pressure*, *MA Cross*, *Overextended Spike*.
   - **10 Screener Fundamental**: *Compounding Growth*, *Defensive Value*, *Cash-Backed Return*, *Earnings Without Cash*.
   - **Valuation Matrix & Composite Score**: Visualisasi komparatif PER, PBV, ROE, DER, NPM, dan estimasi Fair Value.
3. **Market Intelligence & Regime Scoring Engine**:
   - Skor kesehatan pasar saham harian (0-100) berbasis 5 pembobotan komponen (*Price Trend 30%*, *Breadth 25%*, *Flow 20%*, *Rotation 15%*, *Volatility 10%*).
   - Matriks Konfluensi Sektor harian (*Strong*, *Building*, *Watch*, *Avoid*).
4. **Program Afiliasi / Portal Mitra**:
   - Sistem rujukan (*referral link*) otomatis untuk pelacakan komisi pendaftaran member baru.
5. **Dynamic Page Section Editor & Global Settings**:
   - Editor visual tanpa koding untuk mengubah teks headline landing page, testimoni, CS WhatsApp, dan tautan aplikasi Play Store.

---

## Panduan Instalasi & Menjalankan Lokal

### 1. Clone & Setup Environment
Salin file konfigurasi `.env.example` menjadi `.env` lalu sesuaikan kredensial database Anda (MySQL / MariaDB):
```bash
cp .env.example .env
```

### 2. Pasang Dependensi PHP & Node.js
```bash
# Install dependensi Laravel (PHP)
composer install

# Install dependensi Frontend & Bundler (JavaScript)
npm install
```

### 3. Migrasi & Seed Database Awal
```bash
php artisan migrate:fresh --seed
```

### 4. Impor Data Historis Supabase (Legacy Data Ingestion)
Langkah opsional, bukan bagian deploy. Jika diotorisasi, siapkan CSV di `storage/app/private/legacy-import/csv-supabase/` dengan akses terbatas. Jangan simpan CSV di `public/`, storage publik, atau Git. Gunakan data sintetis atau tersanitasi untuk pengujian.

```bash
php artisan avenir:import-legacy-data
```

### 5. Buat Tautan Storage
```bash
php artisan storage:link
```

### 6. Kompilasi Aset Frontend & Jalankan Server Dev
Buka dua jendela terminal terpisah:

```bash
# Terminal 1: Vite Dev Server (Hot Module Replacement)
npm run dev

# Terminal 2: PHP Local Web Server
php artisan serve --port=8001
```

Akses aplikasi melalui web browser di `http://127.0.0.1:8001`.

---

## Kredensial Akses Default (Development)

- **Super Admin**: `admin@cms.com` / `password`
- **Editor Riset**: `editor@cms.com` / `password`
- **Subscriber / Client**: `client@cms.com` / `password`

---

## Pengujian Otomatis (Automated Testing)

Menjalankan pengujian fitur autentikasi dan alur backend:
```bash
php artisan test
```
