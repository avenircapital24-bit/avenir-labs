# 05. Skema Database & Rute API

[Kembali ke README Utama](../../README.md) | [04. Formula & Calculation Engine](./04-formulas-and-engines.md)

Dokumen ini mencatat struktur entitas relasional database MariaDB/MySQL, hubungan antar model Eloquent, serta direktori pemetaan rute aplikasi pada **Avenir Research**.

---

## 1. Skema Tabel Utilitas & Entitas Entitas Kunci

Database platform mengelola data riset, pengguna, interaksi, snapshot indikator pasar, hingga komisi mitra:

```mermaid
erDiagram
    users ||--o{ research_likes : "likes"
    users ||--o{ research_views : "views"
    users ||--o{ comments : "posts"
    users ||--o{ payment_submissions : "submits"
    users ||--o{ mitra_earnings : "earns"

    research_metas ||--o{ research_likes : "receives"
    research_metas ||--o{ research_views : "tracks"
    research_metas ||--o{ comments : "has"

    users {
        bigint id PK
        string name
        string email
        string role "admin / editor / client / mitra"
        timestamp email_verified_at
        timestamp subscription_expires_at
    }

    research_metas {
        bigint id PK
        string title
        string slug UK
        string ticker "Kode emiten"
        string category "Technicals / Fundamentals / Macro"
        string is_paid "free / paid"
        decimal target_price
        string pdf_url
        int views_count
        timestamp published_at
    }

    market_stance_dailies {
        bigint id PK
        date date UK
        int score "0 hingga 100"
        string label "Risk-On / Neutral / Stress"
        int momentum_score
        int breadth_score
        int foreign_score
        int sector_score
        int rupiah_score
    }

    sector_bias_dailies {
        bigint id PK
        date date
        string sector
        decimal return_1d
        int confluence_score
        string confluence_label "Strong / Building / Watch / Avoid"
    }

    watchlist_items {
        bigint id PK
        bigint user_id FK
        string symbol
        string notes
        timestamp created_at
    }

    payment_submissions {
        bigint id PK
        bigint user_id FK
        decimal amount
        string proof_image_path
        string status "pending / approved / rejected"
        timestamp created_at
    }
```

---

## 2. Penjelasan Detail Tabel Utama

### A. Tabel Core & Content
1. **`users`**: Menyimpan data identitas pengguna, kredensial terenkripsi, peran RBAC (`role`), dan tanggal kedaluwarsa langganan (`subscription_expires_at`).
2. **`research_metas`**: Menyimpan metadata laporan riset yang diterbitkan oleh tim analisis (Kode emiten, rentang harga beli/jual, target price, link Cloudflare R2 PDF, status paywall).
3. **`posts`**: Artikel berita, update makroekonomi, dan wawasan edukasi pasar saham.
4. **`comments`**: Komentar dan diskusi publik pada setiap laporan riset.

### B. Tabel Analytical Snapshot & Market Intelligence
1. **`market_snapshots`**: Penyimpanan raw EOD snapshot metric dari API eksternal dan Python Engine (Nilai transaksi, advancers/decliners, foreign net buy, nilai IHSG).
2. **`market_stance_dailies`**: Hasil kalkulasi *Regime Score* harian beserta skor 5 sub-komponennya.
3. **`sector_bias_dailies`**: Histori return sektoral harian dan *Confluence Score* sektor (-4 s.d. +4).
4. **`desk_briefs`**: Dokumen publikasi desk brief harian yang dibaca oleh investor setiap pagi sebelum pembukaan bursa.

### C. Tabel Transaksi & Affiliate
1. **`payment_submissions`**: Rekam jejak unggah bukti transfer pembayaran langganan anggota baru.
2. **`mitra_earnings`**: Laporan komisi mitra afiliasi hasil dari pendaftaran anggota baru via referral.
3. **`legacy_profiles`**: Tabel transisi pengamanan data pengguna historis dari database Supabase lama.

---

## 3. Pemetaan Rute Web & Endpoints (`routes/web.php`)

Rute terdaftar dikelompokkan berdasarkan middleware keamanan:

### A. Rute Publik (Tanpa Autentikasi)
- `GET /` -> `HomeController@index` (Landing Page Utama)
- `GET /news` -> `ArticleController@index` (Katalog Berita)
- `GET /research` -> `ResearchReportController@index` (Katalog Metadata Riset)
- `GET /desk-brief/{date}` -> `DeskBriefController@show` (View Desk Brief Harian)

### B. Rute Subscriber (`middleware: ['auth', 'verified']`)
- `GET /terminal-v2` -> `AvenirTerminalV2Controller@index` (Avenir Terminal V2 Interface)
- `GET /research/{slug}/download` -> `ResearchReportController@download` (Download Secure PDF Riset Premium)
- `POST /research/{id}/like` -> `InteractionController@like` (Toggle Like Riset)
- `POST /comments` -> `CommentController@store` (Kirim Komentar)
- `POST /watchlist` -> `WatchlistController@store` (Tambah Emiten Favorit)

### C. Rute Panel Admin (`middleware: ['auth', 'role:admin|editor']`)
- `GET /admin/dashboard` -> `Admin\DashboardController@index`
- `RESOURCE /admin/research` -> `Admin\ResearchReportController` (CRUD Metadata Riset)
- `RESOURCE /admin/news` -> `Admin\NewsController` (CRUD Artikel Berita)
- `GET /admin/payments` -> `Admin\PaymentSubmissionController@index` (Verifikasi Langganan)
- `POST /admin/eod-upload` -> `Admin\MarketSnapshotController@upload` (Unggah Data EOD Baru)

### D. Rute Portal Mitra (`middleware: ['auth', 'role:mitra']`)
- `GET /mitra/dashboard` -> `MitraController@index` (Panel Komisi & Stat Referral)
