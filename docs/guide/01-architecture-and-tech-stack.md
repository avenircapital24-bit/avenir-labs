# 01. Arsitektur Sistem & Tech Stack

[Kembali ke README Utama](../../README.md) | [02. Struktur Folder](./02-folder-structure.md)

Dokumen ini menjelaskan gambaran umum arsitektur teknis, komponen-komponen penyusun, serta alur komunikasi antar lapisan (layers) pada platform **Avenir Research**.

---

## Tech Stack Utama

Platform Avenir Research dibangun menggunakan perpaduan teknologi modern untuk menghasilkan aplikasi web yang sangat responsif (*Single Page Application experience*) namun tetap kaya akan fitur analisis pasar keuangan secara real-time/EOD.

| Kategori | Teknologi | Deskripsi / Peran |
| :--- | :--- | :--- |
| **Core Framework** | **Laravel 11** | Backend Framework (PHP 8.2+) yang menangani rute, autentikasi, ORM (Eloquent), otorisasi, queue, serta API. |
| **Frontend Adapter** | **Inertia.js (v1.x)** | Menghubungkan Laravel backend dengan Vue 3 tanpa memerlukan pembuatan REST API terpisah secara manual. |
| **Frontend Framework** | **Vue 3 (Composition API)** | Reactive UI library yang menyusun antarmuka pengguna (*Pages*, *Components*, *Composables*, *Stores*). |
| **Styling & Design System** | **Tailwind CSS v4** | Framework CSS utility-first bertema **Dark Emerald Premium** (`#121614` / `#090b0a`). |
| **Calculation Engine** | **Python 3 / Node.js** | Menjalankan algoritma kuantitatif pasar harian (Regime Scoring, Watchlist Screener, Market Breadth). |
| **Database** | **MySQL 8.0 / MariaDB** | Database relasional tempat penyimpanan data transaksi, riset, indikator emiten, dan snapshot pasar. |
| **Object Storage** | **Cloudflare R2 / S3 Storage** | Penyimpanan file laporan riset (PDF), thumbnail, serta dokumen publikasi. |
| **Email & Broadcast** | **Brevo API v3 (REST)** | Layanan pengiriman email transaksional dan siaran email pemasaran massal (batch broadcasting). |
| **State Management** | **Pinia / Vue Reactive Stores** | Manajemen state lokal frontend untuk terminal instan dan preferensi analisis pengguna. |

---

## Diagram Arsitektur Sistem

Berikut adalah diagram alur komunikasi arsitektur platform dari antarmuka pengguna hingga ke lapisan pemroses data background dan penyimpanan:

```mermaid
flowchart TD
    subgraph ClientLayer ["Client Layer - Browser"]
        User["User / Subscriber / Admin"]
        VueApp["Vue 3 SPA (Inertia Pages & Components)"]
        PiniaStore["Pinia Store / Composables (useFinancialFormulas)"]
    end

    subgraph ServerLayer ["Laravel Application Server (PHP 8.2+)"]
        InertiaMiddleware["Inertia Middleware & Auth"]
        Controllers["Controllers (AvenirTerminalV2, DeskBrief, Admin)"]
        Services["Services Layer (MarketDataService, CalculationEngine)"]
        ConsoleCommands["Artisan Commands (avenir:import-legacy-data)"]
    end

    subgraph DataEngine ["Analytics & Data Engine"]
        PythonBridge["PythonBridge.php"]
        PythonScripts["Python Engine (watchlist_engine.py, price_trend.py)"]
        NodeParser["Node.js HTML Watchlist Generator"]
    end

    subgraph StorageLayer ["Database & External Storage"]
        Database[("MariaDB / MySQL Database")]
        CloudflareR2[("Cloudflare R2 / S3 Object Storage")]
        ExternalAPIs["Sectors API / IDX Data Feeds"]
    end

    User -->|"HTTPS Request"| VueApp
    VueApp -->|"Inertia Props"| InertiaMiddleware
    InertiaMiddleware -->|"HTTP Response"| VueApp
    InertiaMiddleware --> Controllers
    Controllers --> Services
    Services --> Database
    Services --> ExternalAPIs
    Services --> CloudflareR2
    Services -->|"Execute Shell"| PythonBridge
    PythonBridge --> PythonScripts
    PythonScripts --> NodeParser
    ConsoleCommands --> Database
```

---

## Autentikasi & Otorisasi Akses (RBAC)

Avenir Research menerapkan sistem otorisasi berbasis peran (*Role-Based Access Control*) untuk mengamankan akses fitur dan konten premium:

```mermaid
flowchart LR
    Guest["Guest (Pengunjung)"] -->|"Melihat Landing Page & Berita"| PublicAccess["Akses Publik"]
    Subscriber["Subscriber / Client"] -->|"Akses Riset Premium & Terminal V2"| PremiumAccess["Akses Premium"]
    Mitra["Mitra / Affiliate"] -->|"Lacak Referral Income"| MitraAccess["Akses Mitra"]
    Editor["Editor"] -->|"Kelola Laporan Riset"| AdminAccess["Panel Admin"]
    Admin["Super Admin"] -->|"Akses Penuh Seluruh Sistem"| AdminAccess
```

### Hak Akses Berdasarkan Peran:

1. **Guest (Non-Autentikasi)**:
   - Mengakses Landing Page, daftar artikel berita, pratinjau judul laporan riset.
   - Tidak dapat mengunduh dokumen riset berkategori `Paid/Premium`.
2. **Subscriber / Client (Pengguna Berlangganan)**:
   - Dapat membuka seluruh file PDF riset eksklusif Avenir.
   - Akses ke fitur **Avenir Terminal V2** (Interactive Screener, Valuation, Market Intelligence).
   - Fitur interaksi: Komentar, Like riset, Bookmark emiten.
3. **Mitra / Affiliate**:
   - Memiliki link rujukan (*referral link*) unik.
   - Dashboard khusus untuk memantau pendaftaran anggota baru dan estimasi komisi kompensasi.
4. **Editor & Admin**:
   - Pengelolaan konten riset (*Research Meta*), pembuatan halaman berita, manajemen banner.
   - Pengaturan konfigurasi aplikasi (*Global Settings*), upload EOD data, dan pengawasan log aktivitas.

---

## Integrasi Storage & Media

- **Local / Linked Storage**: Direktori `storage/app/public` digunakan untuk menyimpan cache file lokal dan ekspor JSON temporer (`watchlist_latest.json`).
- **Cloud Storage (Cloudflare R2)**: Dokumen riset PDF publik dan file media diunggah langsung ke Cloudflare R2 menggunakan adapter Flysystem S3 untuk menjamin latensi rendah dan biaya pengunduhan tanpa *egress fee*.
