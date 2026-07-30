# 📌 Rules & Spesifikasi Fitur Ownership Intelligence (Pengembangan Jaringan Kepemilikan)

**Dokumen Acuan:** `docs/PRD/ownership/Avenir-OwnershipIntelligence-35-deskbrief-ui.html`  
**File Mapping Data:** `docs/PRD/ownership/Ownership_Mapping-3.xlsx`  
**Database Backup Baseline:** `database_backup/db_avenir_live_backup_2026-07-30.sql`  
**Tanggal Update:** 30 Juli 2026  

---

## 1. Scope & Navigasi Halaman

| Komponen | Path / Route | File Utama |
|---|---|---|
| **Admin Panel** | `/admin/desk-brief/ownership` | `app/Http/Controllers/Admin/OwnershipController.php`, `resources/js/Pages/Admin/Ownership/Index.vue` |
| **Frontend (FE)** | `/desk-brief/ownership-intelligence` | `resources/js/Pages/OwnershipIntelligence/Index.vue` |
| **Komponen Network** | Frontend Detail View | `resources/js/Pages/OwnershipIntelligence/Components/NetworkPane.vue` |
| **Master Stock & Sector**| `/admin/master-stock` | `app/Http/Controllers/Admin/MasterStockController.php`, tabel `master_stocks` |

---

## 2. Aturan Visual & UX Jaringan Kepemilikan (`NetworkPane.vue`)

UI/UX wajib presisi 1:1 dengan acuan `Avenir-OwnershipIntelligence-35-deskbrief-ui.html`.

### 🟢 Aturan Interaksi & SVG/Canvas Graph:
1. **Directional Edges (Arah Panah)**:
   - Panah menunjuk dari **Pemilik → Emiten/Entitas yang Dimiliki** (`direction: owner -> target`).
2. **Kategori Node & Skema Warna**:
   - `Domestic`: `#40e07a` (Hijau)
   - `Foreign`: `#ff5c67` (Merah/Pink)
   - `Emiten / Holdco`: `#9b6cff` (Ungu)
   - `Government`: `#f6c247` (Kuning/Emas)
3. **Fitur Interaktif Graph**:
   - **Hover**: Menampilkan tooltip berisi rincian % kepemilikan, jumlah lembar saham, dan kategori entitas.
   - **Scroll / Pinch**: Zoom in & zoom out grafik.
   - **Drag Area Kosong**: Pan / geser posisi canvas.
   - **Drag Node**: Memindahkan bulatan node ke posisi baru (force simulation update).
   - **Klik Node**: Memfokuskan entitas/emiten tersebut dan memperbarui dua tabel detail di bawahnya.
4. **Toolbar & Quick Controls**:
   - Controls: Zoom In (`+`), Zoom Out (`-`), Re-center / Fit View (`⤢`).
   - Depth Selector: Filter kedalaman hubungan (1-hop, 2-hop, 3-hop, 4-hop).
5. **Dual Detail Tables (Bagian Bawah)**:
   - **Owners of selected issuer**: Menampilkan daftar seluruh pemegang saham dari emiten yang sedang dipilih.
   - **Holdings by selected entity**: Menampilkan seluruh portofolio kepemilikan saham oleh entitas/investor yang sedang dipilih.

---

## 3. Integrasi Master Sector & Icon (`/admin/master-stock`)

1. **Dynamic Sector Icon Loading**:
   - Node emiten di `NetworkPane.vue` WAJIB mengambil data sektor dan `logo_url` dari Master Stock (`/admin/master-stock` / API `/api/master-stocks`).
   - Jika logo emiten spesifik belum tersedia, tampilkan SVG badge icon sektor sesuai dengan nama sektor di `master_stocks.sector` (misal: *Financials, Energy, Basic Materials, Consumer Non-Cyclicals, Technology, Healthcare, Infrastructure, Logistics, Real Estate*).
2. **Fast-Path JSON Injection**:
   - Saat pipeline Python (`scripts/build_ownership_excel.py`) mengekstrak data snapshot, sertakan metadata sektor & icon dari `master_stocks` langsung ke dalam file JSON output (`storage/app/public/ownership_data/ownership_data_<id>.json`) agar rendering Vue frontend berjalan mulus tanpa tambahan fetch HTTP berlebih.

---

## 4. Aturan Pemrosesan Data & Mapping (`Ownership_Mapping-3.xlsx`)

1. **Mapping Entitas & UBO**:
   - Pemrosesan data KSEI wajib mengacu pada tabel relasi di `Ownership_Mapping-3.xlsx` untuk mengelompokkan Ultimate Beneficial Owners (UBO), konsorsium, dan holding company.
2. **Standardisasi Tipe Entitas**:
   - Entitas diklasifikasikan ke dalam 4 tipe utama untuk pewarnaan node: `Domestic`, `Foreign`, `Emiten/Holdco`, dan `Government`.
3. **Audit & Log Change**:
   - Setiap perubahan struktur jaringan antar-snapshot wajib dicatat pada tabel `ownership_changes` dan `ownership_audits`.

---

## 5. Aturan Panel Admin (`/admin/desk-brief/ownership`)

1. **Upload 4 File KSEI + Mapping Excel**:
   - Mendukung upload file KSEI harian (≥5%), bulanan komposisi (1%), bulanan klasifikasi, dan bulanan tipe, serta opsi pembaruan file mapping `Ownership_Mapping-3.xlsx`.
2. **Sync & Re-build Cache**:
   - Sediakan tombol perintah untuk me-refresh/re-build cache JSON jaringan kepemilikan dan menyinkronkan data sektor terbaru dari `/admin/master-stock`.
3. **Queue Execution**:
   - Pemrosesan file fisik Excel dan eksekusi Python (`scripts/build_ownership_excel.py`) wajib berjalan melalui background job (`ProcessOwnershipCsvJob` & `ExtractKseiOwnershipJob`).

---

## 6. Integrasi Database Baseline (`db_avenir_live_backup_2026-07-30.sql`)

1. **Skema Tabel Resmi**:
   - `ownership_snapshots` (metadata upload & path JSON)
   - `ownership_entities` (master entitas & emiten)
   - `ownership_edges` (relasi kepemilikan antar-entitas)
   - `ownership_changes` (delta perubahan kepemilikan)
   - `ownership_audits` (audit per emiten per snapshot)
2. **Zero Breaking Changes**:
   - DILARANG menghapus atau mengubah nama kolom pada tabel-tabel di atas tanpa penyesuaian skema di `db_avenir_live_backup_2026-07-30.sql`.

---

## 7. Checklist Verifikasi & Quality Assurance

- [ ] Node emiten di `NetworkPane.vue` menampilkan logo/icon sektor sesuai data `/admin/master-stock`.
- [ ] Panah jaringan kepemilikan mengarah dengan benar (Pemilik → Yang Dimiliki).
- [ ] Filter kedalaman (1-hop hingga 4-hop) dan zoom/fit view berfungsi lancar di `NetworkPane.vue`.
- [ ] Klik node emiten memperbarui isi tabel *Owners of selected issuer* & *Holdings by selected entity*.
- [ ] Pipeline Python `build_ownership_excel.py` menghasilkan JSON lengkap sesuai skema `Ownership_Mapping-3.xlsx`.
- [ ] Upload file KSEI di Admin Panel (`/admin/desk-brief/ownership`) memicu pembaruan cache data jaringan secara otomatis.
