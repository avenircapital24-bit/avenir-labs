# 03. Alur & Proses Bisnis Utama

[Kembali ke README Utama](../../README.md) | [02. Struktur Folder](./02-folder-structure.md) | [04. Formula & Calculation Engine](./04-formulas-and-engines.md)

Dokumen ini menjelaskan proses bisnis inti yang didukung oleh sistem **Avenir Research**, lengkap dengan diagram alur (*flowchart & sequence diagram*).

---

## 1. Pengelolaan Publikasi Riset & Paywall Access Control

Sistem riset Avenir Research membagikan publikasi ke dalam 2 tingkatan akses: **Free** (Dapat dibaca oleh umum/guest) dan **Premium / Paid** (Terkunci untuk anggota berlangganan).

### Diagram Alur Akses Laporan Riset (Sequence Diagram):

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengunjung / Subscriber
    participant Web as Frontend Vue (Inertia)
    participant Auth as Auth Middleware
    participant Controller as ResearchReportController
    participant R2 as Cloudflare R2 Storage

    User->>Web: Membuka Katalog Riset / Detail Laporan
    Web->>Controller: GET /research/{slug}
    Controller->>Auth: Cek Status Autentikasi & Langganan
    
    alt Status Riset = Free
        Auth-->>Controller: Akses Diizinkan (Public)
        Controller-->>Web: Render Detail Riset & Tautan Download PDF
        Web-->>User: Tampilkan Dokumen PDF Riset
    else Status Riset = Paid / Premium
        alt User Belum Login / Masa Aktif Habis
            Auth-->>Controller: Akses Ditolak (Paywall Active)
            Controller-->>Web: Render Halaman Paywall / Form Langganan
            Web-->>User: Tampilkan Modal Pembatasan Akses & Tautan Pembayaran
        else User Berlangganan Aktif
            Auth-->>Controller: Akses Diizinkan (Subscriber Role)
            Controller->>R2: Request Secure Signed URL PDF
            R2-->>Controller: Kembalikan Direct PDF Stream
            Controller-->>Web: Render Reader PDF Eksklusif
            Web-->>User: Tampilkan Dokumen PDF Riset
        end
    end
```

---

## 2. Avenir Terminal V2 Analysis Flow

**Avenir Terminal V2** adalah pusat analisis pasar saham interaktif untuk pengambil keputusan investasi. Terminal ini menggabungkan data kuantitatif dari Python Engine, data sektoral, serta rasio keuangan emiten.

### Komponen Utama Terminal:

1. **Panel 1 - Market Intelligence Overview**: Menampilkan skor rezim pasar harian (*Regime Score* 0-100), status risiko pasar (*Risk-On*, *Neutral*, *Stress*), serta distribusi *advancers/decliners*.
2. **Panel 2 - Technical Screener (29 Indikator)**: Menyaring saham berdasarkan *Quiet Volume Strong Close*, *Resistance Breakout*, *Bid Pressure*, *MA Cross*, dan sinyal kehati-hatian (*Overextended Spike*).
3. **Panel 3 - Fundamental Screener (10 Indikator)**: Menyaring emiten berdasarkan *Compounding Growth*, *Defensive Value*, *Cash-Backed Return*, serta peringatan *Earnings Without Cash*.
4. **Panel 4 - Valuation Matrix & Financial Ratio**: Grafik dan tabel komparatif PER, PBV, ROE, DER, NPM, dan estimasi *Fair Value*.

```mermaid
flowchart TD
    A["Pengguna Membuka /terminal-v2"] --> B{"Memuat Cache Local storage/app/watchlist_latest.json"}
    B -->|"File Tersedia"| C["Render Instant Screener Grid 29 Technical + 10 Fundamental"]
    B -->|"File Tidak Ada"| D["Run Command Python Engine via PythonBridge.php"]
    D --> E["Update storage/app/watchlist_latest.json"]
    E --> C
    C --> F["User Memilih Filter Saham / Ticker Saham"]
    F --> G["Hitung Rasio Finansial Realtime (useFinancialFormulas.js)"]
    G --> H["Tampilkan Visualisasi Grafik Valuation & Confluence Signal"]
```

---

## 3. Desk Brief & Market Intelligence Flow

Sistem ini memproses data transaksi harian pasar saham (*End-of-Day / EOD*) untuk menghasilkan skor kondisi pasar harian (*Market Stance / Regime Score*).

### Formula Pembobotan Regime Score:

- **Price Trend (30%)**: Posisi IHSG terhadap MA20, MA60, return 5 hari, return 20 hari, dan *drawdown*.
- **Market Breadth (25%)**: Rasio jumlah saham naik (*advancers*) vs turun (*decliners*), serta *net new highs*.
- **Foreign & Capital Flow (20%)**: Intensitas akumulasi/distribusi dana asing 5 hari dan 20 hari.
- **Sector Rotation (15%)**: Persentase sektor yang membukukan return positif dan performa relatif terhadap IHSG.
- **Volatility & Stability (10%)**: *Volatility percentile* harian dan rentang transaksi harian.

```mermaid
flowchart LR
    EODData["EOD Data Feed / PDF Upload"] --> InputParser["Gather Market Snapshot Data"]
    InputParser --> ScoringEngine["ScoringEngine.php"]
    ScoringEngine --> PyEngine["Run Python Scripts (price_trend.py, flow.py, volatility.py)"]
    PyEngine --> Aggregator["Aggregator Composite Score (0-100)"]
    Aggregator --> Classification{"Klasifikasi Rezim Pasar"}
    Classification -->|"Skor di bawah 35"| Stress["Stress / Risk-Off Pressure"]
    Classification -->|"Skor 35 - 44"| RiskOff["Risk-Off"]
    Classification -->|"Skor 45 - 54"| DefNeu["Defensive Neutral"]
    Classification -->|"Skor 55 - 64"| NeuRot["Neutral Rotation"]
    Classification -->|"Skor 65 - 74"| ConRot["Constructive Rotation"]
    Classification -->|"Skor 75 ke atas"| RiskOn["Risk-On Accumulation"]
    Classification --> StoreDB[("Simpan ke market_stance_dailies")]
```

---

## 4. Alur Program Mitra / Affiliate System

Platform menyediakan modul khusus untuk mengelola program rujukan (*affiliate referral*):

```mermaid
sequenceDiagram
    autonumber
    actor Partner as Mitra / Afiliasi
    actor Lead as Calon Member Baru
    participant System as Platform Avenir
    participant Admin as Admin Verification

    Partner->>System: Dapatkan Link Referral (misal: researchavenir.com?ref=MITRA123)
    Partner->>Lead: Bagikan Link Referral
    Lead->>System: Daftar & Ajukan Bukti Pembayaran Langganan
    System->>System: Simpan Cookie / Session ID Referral Mitra
    Admin->>System: Verifikasi Pembayaran Langganan (Status = Approved)
    System->>System: Hitung Komisi Mitra (MitraIncomeService.php)
    System->>Partner: Update Balance & Dashboard Pendapatan Mitra
```

---

## 5. Alur Migrasi Data Historis (Supabase Legacy Ingestion)

Untuk menjaga kesinambungan data pengguna dan histori pembayaran dari platform lama (Supabase PostgreSQL), sistem menyediakan perintah CLI khusus:

```bash
php artisan avenir:import-legacy-data
```

```mermaid
flowchart TD
    Start["Jalankan Command artisan avenir:import-legacy-data"] --> ReadCSV["Baca CSV privat di storage/app/private/legacy-import/csv-supabase/"]
    ReadCSV --> CleanTimestamp["Membersihkan Timestamp PostgreSQL ke format MariaDB/MySQL"]
    CleanTimestamp --> ImportProfiles["Import profiles -> legacy_profiles & users"]
    ImportProfiles --> ImportResearch["Import research_metas & research_views"]
    ImportResearch --> ImportInteractions["Import research_likes & comments"]
    ImportInteractions --> ImportPayments["Import payment_submissions & histori langganan"]
    ImportPayments --> FixFKConstraints["Jalankan Foreign Key Safety Checks & Orphan Cleanup"]
    FixFKConstraints --> Finish["Migrasi Selesai Tanpa Data Loss"]
```

---

## 6. Alur Email Marketing & Broadcast (Integrasi Brevo API)

Platform Avenir Research terintegrasi dengan Brevo API v3 untuk mendistribusikan email pengumuman, pembaruan riset, promosi langganan, dan siaran massal dengan segmentasi audiens dinamis.

Spesifikasi teknis lengkap dapat dibaca pada [24-Brevo-Email-Blast-Integration-Specification.md](../24-Brevo-Email-Blast-Integration-Specification.md).

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Tim Admin Marketing
    participant Web as Admin Panel (Vue 3 / Inertia)
    participant Ctrl as EmailBlastController
    participant Resolver as AudienceResolverService
    participant Queue as Background Queue / Job
    participant Brevo as Brevo API v3 Cloud
    actor Recipient as Member / Mitra Recipient

    Admin->>Web: Buat Kampanye Email (Visual Builder / Template Brevo)
    Admin->>Web: Pilih Target Audiens (Subscriber, Mitra, Roles, CSV)
    Admin->>Ctrl: Submit (Simpan / Jadwalkan / Kirim Sekarang)
    
    alt Kirim Sekarang / Trigger Penjadwalan Cron
        Ctrl->>Queue: Dispatch ProcessEmailBlastJob
        Queue->>Resolver: Resolusi Daftar Penerima Valid
        Resolver-->>Queue: Kembalikan Array Penerima (Unik & Tervalidasi)
        Queue->>Queue: Bulk Insert ke tabel email_blast_recipients
        Queue->>Brevo: POST /v3/smtp/email (Batch Chunks of 50 via messageVersions)
        Brevo-->>Recipient: Kirimkan Email dengan Personalisasi & Lampiran
        Brevo-->>Queue: Response Message IDs
        Queue->>Queue: Update Status Penerima & Rekapitulasi Selesai
    end
```

