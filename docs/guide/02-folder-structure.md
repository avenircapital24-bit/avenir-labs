# 02. Struktur Folder & Modul Terperinci

[Kembali ke README Utama](../../README.md) | [01. Arsitektur](./01-architecture-and-tech-stack.md) | [03. Alur Bisnis](./03-business-flow.md)

Dokumen ini memetakan seluruh direktori dan file penting dalam repositori **Avenir Research**, beserta tanggung jawab masing-masing modul.

---

## Gambaran Umum Struktur Repositori

```
avenir-new/
├── app/                        # Logika aplikasi Backend Laravel
│   ├── Console/Commands/       # Perintah CLI Artisan kustom
│   ├── Http/Controllers/       # Handler permintaan HTTP (Admin, Public, Api, Mitra)
│   ├── Models/                 # Model Eloquent Database
│   ├── Services/               # Core Business Logic & Engine Service Layer
│   │   ├── MarketIntelligence/ # Engine Scoring Market, Breadth, Flow, PythonBridge
│   │   └── Mitra/              # Service perhitungan komisi mitra affiliate
│   └── Traits/                 # Traits reusable (misal: ApiResponse, Auditable)
├── bootstrap/                  # Inisialisasi framework Laravel
├── config/                     # Konfigurasi aplikasi (database, auth, services, storage)
├── database/                   # Migrasi database, Seeders, dan Factories
│   ├── migrations/             # Definisi skema tabel MariaDB/MySQL
│   └── seeders/                # Seeder data pengguna & role awal
├── docs/                       # Dokumentasi proyek & Spesifikasi PRD
│   ├── guide/                  # Dokumentasi komprehensif modular
│   └── PRD/                    # Spesifikasi fungsional & riset terdahulu
├── public/                     # Asset publik (images, js terminal legacy, csv supabase)
├── python_scripts/             # Python & Node.js Engine untuk Watchlist Screener
├── resources/                  # Frontend assets & Vue templates
│   ├── css/                    # Tailwind CSS v4 & custom styles
│   └── js/                     # Vue 3 Inertia Applications
│       ├── Components/         # Komponen UI Reusable (UI Kits, Modals, Cards)
│       ├── Composables/        # Vue Composables (useFinancialFormulas.js, dll.)
│       ├── Layouts/            # AppLayout, AdminLayout, TerminalLayout
│       ├── Pages/              # Inertia Page Views (Admin, AvenirTerminalV2, Home)
│       ├── Stores/             # State Management (Pinia stores)
│       └── Utils/              # Helper functions & formatters
├── routes/                     # Definisi rute aplikasi
│   ├── auth.php                # Rute autentikasi (Login, Register, Reset Password)
│   ├── console.php             # Rute CLI commands scheduler
│   └── web.php                 # Rute utama web & Inertia endpoints
├── scripts/                    # Script otomatisasi ekstraksi / pembantu dev
├── storage/                    # Log, cache, dan file ekspor temporer
├── tests/                      # Automated Feature & Unit Tests (PHPUnit / Pest)
├── composer.json               # Dependensi PHP (Laravel, Spatie, Inertia)
├── package.json                # Dependensi JavaScript & CSS (Vue, Tailwind v4, Vite)
├── README.md                   # Portal & Hub Dokumentasi Utama
└── vite.config.js              # Konfigurasi bundler Vite + Inertia plugin
```

---

## Detail Direktori Utama

### 1. `app/Http/Controllers/`

Menangani alur permintaan pengguna dari rute web ke layanan internal backend:

- **`AvenirTerminalV2Controller.php`**: Controller utama untuk menyajikan antarmuka **Avenir Terminal V2**, memuat data screener 29 indikator teknikal + 10 indikator fundamental, valuation matrix, dan market intelligence snapshot.
- **`DeskBriefController.php`**: Mengolah dan menyajikan laporan harian pasar (*Desk Brief*), skor regime harian, dan grafik interaktif.
- **`Admin/`**:
  - `ResearchReportController.php`: Kelola metadata riset, unggah file PDF, atur status paywall (*Free* vs *Paid*).
  - `NewsController.php` / `PostController.php`: Kelola artikel & wawasan pasar.
  - `PaymentSubmissionController.php`: Verifikasi bukti pembayaran langganan anggota.
  - `PageSectionController.php`: Editor dinamis visual elemen landing page.
- **`Mitra/MitraController.php`**: Dashboard komisi & referral link untuk mitra afiliasi.
- **`WatchlistController.php`**: Controller pemrosesan data watchlist kustom pengguna.

---

### 2. `app/Services/`

Pusat logika bisnis dan algoritma kalkulasi kuantitatif backend:

```
app/Services/
├── CalculationEngineService.php  # Perhitungan TTM (Trailing Twelve Months), Margin, YoY Growth, PE/PBV backend
├── MarketDataService.php         # Integrasi API data pasar eksternal (Sectors API / EOD feeds)
├── SectorsApiService.php         # Adapter HTTP ke penyedia data Sectors Financial API
├── OpenRouterService.php         # Integrasi LLM AI untuk generasi ringkasan riset otomatis
└── MarketIntelligence/           # Engine Analisis Risiko & Rezim Pasar
    ├── PythonBridge.php          # Jembatan eksekusi Python script dari PHP
    ├── ScoringEngine.php         # Pembobotan regime score (Price Trend 30%, Breadth 25%, Flow 20%, Rotation 15%, Volatility 10%)
    ├── BreadthService.php        # Kalkulasi advancing/declining stocks & net high/low
    ├── KeyDriversEngine.php      # Analisis penggerak pasar utama (Top gainers/value drivers)
    ├── ConfluenceService.php     # Kalkulasi sinyal konfluensi sektor (Strong, Building, Watch, Avoid)
    └── DeltaEngine.php           # Perubahan delta indikator harian
```

---

### 3. `resources/js/` (Frontend Vue 3 + Inertia)

Struktur komponen antarmuka pengguna berbasis Inertia.js:

```
resources/js/
├── Pages/
│   ├── Admin/                  # Panel Admin (News, Research, Payments, Settings)
│   ├── AvenirTerminalV2/       # Terminal V2 Multi-Panel Analisis Pasar
│   │   ├── Index.vue           # Container Utama Terminal
│   │   └── Partials/           # Panel Screener, Valuation, Market Intelligence, DebugPanel
│   ├── DeskBrief/              # Halaman Publikasi Desk Brief Harian
│   ├── Home.vue                # Landing Page Utama Avenir Research
│   └── Mitra/                  # Panel Khusus Affiliate / Mitra
├── Composables/
│   ├── useFinancialFormulas.js # Composable rumus matematika finansial (PER, PBV, ROE, DER, Market Cap, Composite Score)
│   └── useWatchlistFilter.js   # State & filter reaktif untuk watchlist
└── Layouts/
    ├── AppLayout.vue           # Layout default publik / subscriber
    ├── AdminLayout.vue         # Layout sidebar dark emerald panel admin
    └── TerminalLayout.vue      # Layout khusus full-screen Avenir Terminal
```

---

### 4. `python_scripts/` (Engine Kuantitatif & Screener)

Mesin pemroses data kuantitatif berbasis Python 3 dan Node.js:

- **`watchlist_engine.py`**: Membaca dataset EOD, memproses 29 indikator teknikal (Quiet Volume, Resistance Breakout, MA20 Cross, Bid Pressure) dan 10 indikator fundamental (Compounding Growth, Defensive Value, Earnings without Cash), lalu mengekspor hasil screener ke `storage/app/watchlist_latest.json`.
- **`generate_watchlist_from_html.cjs`**: Parser Node.js untuk mengekstrak data dari file PRD HTML ke format JSON terstruktur secara instan.
- **`extract_watchlist_5.py`**: Helper script ekstraksi raw data dari file HTML EOD.

---

### 5. `routes/web.php` & `routes/auth.php`

- **`routes/web.php`**: Mendefinisikan seluruh rute publik, rute terautentikasi (`auth`), rute khusus subscriber (`role:client`), rute mitra (`role:mitra`), serta rute panel admin (`role:admin|editor`).
- **`routes/auth.php`**: Rute autentikasi standar (Login, Register, Logout, Password Reset, Email Verification).
