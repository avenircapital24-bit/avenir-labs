# 18. Spesifikasi Pengoperasian & Pengembangan Katalog Riset Dual-Format (PDF vs HTML Kompleks)

Dokumen ini mengatur standar pengembangan, aturan database, batasan *Role-Based Access Control* (RBAC), serta panduan implementasi untuk fitur **Dual-Format Katalog Riset (PDF & Full HTML Interaktif)** pada platform Avenir Research.

---

## 1. Latar Belakang & Ringkasan Kebutuhan Bisnis

Berdasarkan kesepakatan dengan Klien dan *Feedback* Penggunaan:
1. **Format PDF (Default / Existing)**: Riset berbasis dokumen PDF yang dapat diunduh, dilengkapi ringkasan tesis singkat dan box target price di sisi kanan.
2. **Format Full HTML Interaktif**: Riset emiten yang ditulis dengan HTML kompleks sekelas *Halaman Artikel* (mendukung grafik interaktif TradingView/Chart.js/Plotly, tabel keuangan terstruktur, *custom styling*, dan *file upload* `.html`).
3. **Standar Tampilan Frontend (`/katalog/{slug}`)**:
   - **Bagian Atas (Header / Hero & Stats Bar)**: Tetap mempertahankan *layout* Katalog Riset standar (Judul, Ticker, Rekomendasi BUY/HOLD/SELL, Target Price, Upside, Analyst Info, serta Stat Bar Like/Komentar/Share/Bookmark).
   - **Bagian Bawah (Body Content)**:
     - Jika format = **PDF**: Tampilan *split layout* (Kartu Ringkasan Tesis di kiri + Box Target Price / Download PDF di kanan).
     - Jika format = **HTML**: Isi riset dirender secara **Full HTML Kompleks** seperti body Halaman Artikel (mengisi area bawah secara fleksibel & interaktif).

---

## 2. Aturan Hak Akses & Pembatasan Role (RBAC)

Aturan ini **WAJIB** ditegakkan di level Backend (Controller Validation) dan Frontend (Admin Panel Form):

| Role User | Opsi Format Riset (PDF vs HTML) | Input HTML Kompleks / Upload File HTML | PDF Upload |
| :--- | :--- | :--- | :--- |
| **`admin`** | ✅ Diberikan opsi memilih `pdf` atau `html` | ✅ Diizinkan | ✅ Opsional/Wajib jika mode PDF |
| **`tim_internal`** | ✅ Diberikan opsi memilih `pdf` atau `html` | ✅ Diizinkan | ✅ Opsional/Wajib jika mode PDF |
| **`mitra` / `contributor`** | ❌ **TIDAK BERLAKU** (Opsi dikunci ke `pdf`) | ❌ Dilarang/Sembunyikan | ✅ Wajib Upload PDF |

> **PERINGATAN HARD-RULE**:
> User dengan role `mitra` / `contributor` **TIDAK BOLEH** melihat atau memilih opsi `html`. Sistem wajib secara otomatis mengunci `format_type = 'pdf'` bagi contributor di Backend Controller agar tidak terjadi manipulasi request.

---

## 3. Analisis & Spesifikasi Database (`research` Table)

Berdasarkan dump database terkini (`/database_backup/db_avenir_live_backup_2026-07-28.sql`), tabel `research` membutuhkan penambahan kolom baru secara eksplisit tanpa mengganggu data yang sudah ada (*Backward Compatibility*).

### 3.1 Skema Kolom Baru
```sql
ALTER TABLE `research` 
ADD COLUMN `format_type` ENUM('pdf', 'html') NOT NULL DEFAULT 'pdf' AFTER `report_type`;
```

### 3.2 Migration Strategy (Laravel Migration)
File migration: `database/migrations/2026_07_28_000001_add_format_type_to_research_table.php`

```php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research', function (Blueprint $table) {
            if (!Schema::hasColumn('research', 'format_type')) {
                $table->enum('format_type', ['pdf', 'html'])->default('pdf')->after('report_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('research', function (Blueprint $table) {
            $table->dropColumn('format_type');
        });
    }
};
```

### 3.3 Penanganan Data Existing (*Zero Breaking Changes*)
- Semua *record* katalog riset lama secara otomatis terisi `format_type = 'pdf'`.
- Proses CRUD yang saat ini sudah berjalan **TIDAK BOLEH** terganggu atau mengalami crash.

---

## 4. Alur & Spesifikasi Panel Admin (`/admin/katalog-riset`)

### 4.1 Logika Controller (`app/Http/Controllers/Admin/ResearchController.php`)

1. **Otentikasi Role**:
   ```php
   $user = auth()->user();
   $canUseHtmlFormat = $user->hasAnyRole(['admin', 'tim_internal']);
   ```
2. **Validasi Request**:
   ```php
   $rules = [
       'title'          => 'required|string|max:255',
       'ticker'         => 'nullable|string|max:50',
       'sector'         => 'nullable|string|max:255',
       'recommendation' => 'nullable|string|max:50',
       'target_price'   => 'nullable|string|max:255',
       'upside'         => 'nullable|string|max:50',
       'report_type'    => 'nullable|string|max:255',
       'is_premium'     => 'boolean',
       'format_type'    => 'required|in:pdf,html',
       'subtitle'       => 'nullable|string',
       'content'        => 'nullable|string',
       'image'          => 'nullable',
       'pdf_path'       => 'nullable',
   ];

   // Paksa format_type = pdf jika user bukan Admin / Tim Internal
   if (!$canUseHtmlFormat) {
       $validated['format_type'] = 'pdf';
   }

   // Jika format PDF dan new record, validasi file PDF jika diperlukan
   if ($validated['format_type'] === 'pdf' && !$isEdit) {
       // pdf_path optional / required menyesuaikan flow existing
   }
   ```

### 4.2 UI Form Editor (`resources/js/Pages/Admin/Research/CreateEdit.vue`)

1. **Format Selector Switcher** (Tampak hanya untuk Admin & Tim Internal):
   - Komponen Radio Switch:
     - **PDF Report (Default)**: Membuka input Upload File PDF + Subtitle / Ringkasan Tesis singkat.
     - **Full HTML / Riset Interaktif**: Membuka Editor HTML Kompleks.
2. **Fitur HTML Editor untuk Riset Interaktif**:
   - **Upload File HTML** (`.html` reader): Membaca file `.html` dan memasukkan string HTML ke dalam `content`.
   - **QuillEditor / Code Mode Switcher**: Opsi beralih antara Quill Rich Editor & Raw HTML Editor.
   - **Paste Raw HTML Handler**: Otomatis mendeteksi tag `<div`, `<table`, `<script`, `<iframe`, `<style`, `<svg` saat di-paste.

---

## 5. Alur & Spesifikasi Frontend (`/katalog/{slug}`)

File komponen: `resources/js/Pages/KatalogDetail.vue`

### 5.1 Tata Letak Halaman (Header Tetap Konsisten)
Aturan rendering di `KatalogDetail.vue`:
1. **Bagian Atas (Header & Stats Bar)**:
   - Selalu menampilkan Hero Banner Katalog Riset (Judul, Ticker, Rekomendasi, Target Price, Upside, Penulis, Tanggal, Stat Bar Suka/Komentar/Share/Bookmark).
2. **Bagian Bawah (Area Konten Utama)**:
   - **Kondisi `format_type === 'html'`**:
     - Tampilkan container `.guest-lock-wrap` berisi `<div class="guest-lock-content db-content" v-html="research.content"></div>`.
     - Mendukung eksekusi script grafik interaktif, iframe, dan styling tabel terstruktur.
   - **Kondisi `format_type === 'pdf'`**:
     - Tampilkan *Split Layout* standar (Kartu Ringkasan Tesis di kiri + Box Target Price / Download PDF di kanan).

---

## 6. Checklist Verifikasi & Jaminan Kualitas (QA)

Sebelum fitur ini dinyatakan selesai:
- [ ] Fitur CRUD Katalog Riset yang sudah ada tetap berfungsi 100% tanpa error.
- [ ] Role `mitra` / `contributor` terbukti **TIDAK BISA** memilih format `html` baik lewat UI maupun manipulasi API request.
- [ ] Role `admin` dan `tim_internal` dapat membuat Katalog Riset format `html` dan format `pdf` dengan lancar.
- [ ] Halaman `/katalog/{slug}` merender bagian Header Katalog secara konsisten, dan bagian bawah menyesuaikan format (HTML interaktif vs PDF Download Box).
- [ ] Tidak ada kelas CSS lama (seperti `.dcf-box`, `.db-content`) yang rusak atau hilang.
