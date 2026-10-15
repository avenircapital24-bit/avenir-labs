# Dokumen Analisis & Rencana Adaptasi Konversi Gambar ke Format WebP

| Dokumen | Analisis Teknis & Arsitektur |
| :--- | :--- |
| **Proyek** | Avenir Website ([avenir-new](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new)) |
| **Status Sistem** | Production / Active (Live) |
| **Tujuan** | Standarisasi penyimpanan gambar ke format WebP untuk efisiensi storage, bandwidth, dan optimasi Core Web Vitals (LCP & SEO) tanpa menimbulkan *breaking changes*. |
| **Penyusun** | Tim Engineering & AI Pair Programmer |
| **Tanggal** | 15 Oktober 2026 |

---

## 1. Executive Summary & Latar Belakang

Saat ini sistem web Avenir sedang berjalan aktif (*production*). Banyak fitur melakukan penanganan upload gambar (cover artikel, berita, riset, profil, dan attachment editor). Semua gambar yang diunggah saat ini disimpan apa adanya sesuai format asli pengguna (PNG, JPG, JPEG) menggunakan native Laravel `$file->store(..., 'public')`.

### Mengapa WebP?
1. **Reduksi Ukuran File:** WebP menghasilkan ukuran **25% – 35% lebih kecil** dibanding JPEG pada kualitas setara, dan **60% – 80% lebih kecil** dibanding PNG dengan tetap mempertahankan *alpha channel* (transparansi).
2. **Kecepatan Akses (Core Web Vitals - LCP):** Waktu *loading* halaman utama dan katalog riset/artikel menjadi jauh lebih cepat di sisi client/browser.
3. **Penghematan Bandwidth & Disk Storage:** Server tidak menyimpan file PNG mentah berukuran multi-megabyte yang biasanya diunggah langsung dari screenshot/kamera.

---

## 2. Audit Titik Upload Gambar Saat Ini (Current State)

Berdasarkan audit kode di repo `avenir-new`, berikut modul-modul yang menangani upload gambar:

| Modul / Controller | Field Upload | Lokasi Penyimpanan Saat Ini | Catatan |
| :--- | :--- | :--- | :--- |
| [`app/Http/Controllers/Admin/ArticleController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Admin/ArticleController.php) | `image` (Cover & Editor) | `articles-covers`, `editor-images` | Sering diakses publik di halaman artikel |
| [`app/Http/Controllers/Mitra/ArticleController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Mitra/ArticleController.php) | `image` (Cover & Editor) | `articles-covers`, `editor-images` | Dipakai oleh kontributor Mitra |
| [`app/Http/Controllers/Admin/NewsController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Admin/NewsController.php) | `image` | `news-covers` | Berita emiten/pasar |
| [`app/Http/Controllers/Admin/ResearchController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Admin/ResearchController.php) | `image` (Cover Riset) | `covers` | Tampil di katalog riset Avenir |
| [`app/Http/Controllers/Mitra/ResearchController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Mitra/ResearchController.php) | `image` | `covers` | Upload riset mitra |
| [`app/Http/Controllers/Admin/PostController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Admin/PostController.php) | `image` | `posts` | Feed/postingan umum |
| [`app/Http/Controllers/ProfileController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/ProfileController.php) | `photo` | `profile-photos` | Foto profil user |
| [`app/Http/Controllers/Admin/OwnershipManualInputController.php`](file:///home/hasanarofid/Documents/hasanarofid/avenir/avenir-new/app/Http/Controllers/Admin/OwnershipManualInputController.php) | `ubo_image`, `shareholder_image` | `ownership_manual_inputs` | Bagan struktur kepemilikan saham |

> [!NOTE]
> Semua controller di atas menyimpan path berupa string (`articles-covers/filename.png`) di database. Frontend memanggilnya melalui helper `asset('storage/' . $path)`.

---

## 3. Komparasi Opsi Pendekatan Teknis

Ada 3 pendekatan utama yang dapat dipilih oleh tim developer:

### Opsi A: Native PHP GD (`imagewebp`) — *Direkomendasikan*
*Memanfaatkan ekstensi PHP GD yang sudah terpasang dan aktif di server lokal/production saat ini.*

- **Kelebihan:**
  - **Zero Dependency:** Tidak perlu menambahkan package di `composer.json`.
  - **Super Ringan & Cepat:** Langsung diproses oleh runtime C bawaan PHP.
  - **Kompatibilitas Penuh:** Server saat ini telah diverifikasi mendukung `WebP Support: bool(true)`.
  - Mudah dibungkus dalam 1 class service sederhana (`ImageService.php`).
- **Kekurangan:**
  - Kode manipulasi tingkat lanjut (seperti auto-orientasi EXIF kamera HP atau crop dinamis) harus ditulis manual menggunakan fungsi GD.

### Opsi B: Library `intervention/image` (v3)
*Menambahkan library standard ekosistem PHP/Laravel untuk pengolahan gambar.*

- **Kelebihan:**
  - Sintaks sangat ekspresif (`Image::read($file)->toWebp(80)->save(...)`).
  - Fitur lengkap: resize, crop, auto-orient, watermark, thumbnail.
- **Kekurangan:**
  - Menambah dependensi baru di `composer.json` (`intervention/image`).
  - Butuh memory overhead sedikit lebih tinggi dibanding GD native murni.

### Opsi C: Background Asynchronous Processing (Laravel Queue Job)
*Upload gambar asli disimpan dulu, lalu Job Queue mengonversi ke WebP di latar belakang.*

- **Kelebihan:**
  - Respon HTTP form upload instan (tidak membebani request life-cycle user).
- **Kekurangan:**
  - Kompleksitas tinggi: Memerlukan state gambar (apakah sudah selesai diconvert atau belum), worker queue harus dipastikan selalu berjalan, dan ada potensi *race condition* jika gambar langsung dirender setelah form disubmit.

---

## 4. Usulan Arsitektur & Desain Kode (Berdasarkan Opsi A)

Untuk menjaga kode tetap **KISS (Keep It Simple, Stupid)** dan **DRY (Don't Repeat Yourself)**, buat satu service tunggal: `app/Services/ImageService.php`.

### A. Desain `ImageService.php`
```php
<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ImageService
{
    /**
     * Konversi dan simpan file gambar yang diunggah ke format WebP.
     *
     * @param UploadedFile $file       File dari $request->file(...)
     * @param string       $folder     Subfolder di storage/app/public/
     * @param int          $quality    Kualitas WebP (1-100, default 80 ideal untuk web)
     * @param int|null     $maxWidth   Opsional batas lebar maksimum (auto-scale)
     * @return string                  Relative path yang siap disimpan ke database
     */
    public static function uploadAsWebp(
        UploadedFile $file,
        string $folder = 'uploads',
        int $quality = 80,
        ?int $maxWidth = 1920
    ): string {
        $extension = strtolower($file->getClientOriginalExtension());
        $realPath = $file->getRealPath();

        // 1. Inisialisasi resource GD berdasarkan format asli
        $sourceImage = match ($extension) {
            'jpeg', 'jpg' => @imagecreatefromjpeg($realPath),
            'png'         => @imagecreatefrompng($realPath),
            'webp'        => @imagecreatefromwebp($realPath),
            'gif'         => @imagecreatefromgif($realPath),
            default       => null,
        };

        // Fallback aman: jika bukan format yang didukung GD, simpan secara reguler
        if (!$sourceImage) {
            return $file->store($folder, 'public');
        }

        try {
            $origWidth = imagesx($sourceImage);
            $origHeight = imagesy($sourceImage);

            // 2. Auto-scale jika resolusi melebihi $maxWidth
            if ($maxWidth && $origWidth > $maxWidth) {
                $newWidth = $maxWidth;
                $newHeight = (int) round(($origHeight / $origWidth) * $newWidth);

                $targetImage = imagecreatetruecolor($newWidth, $newHeight);
            } else {
                $newWidth = $origWidth;
                $newHeight = $origHeight;
                $targetImage = imagecreatetruecolor($origWidth, $origHeight);
            }

            // 3. Pertahankan transparansi PNG / WebP (Alpha Channel)
            imagealphablending($targetImage, false);
            imagesavealpha($targetImage, true);
            $transparent = imagecolorallocatealpha($targetImage, 0, 0, 0, 127);
            imagefilledrectangle($targetImage, 0, 0, $newWidth, $newHeight, $transparent);

            // 4. Salin & Resample
            imagecopyresampled(
                $targetImage,
                $sourceImage,
                0, 0, 0, 0,
                $newWidth,
                $newHeight,
                $origWidth,
                $origHeight
            );

            // 5. Siapkan folder & nama file WebP
            $filename = Str::random(40) . '.webp';
            $targetDir = storage_path('app/public/' . trim($folder, '/'));

            if (!file_exists($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $destination = $targetDir . '/' . $filename;

            // 6. Simpan sebagai WebP
            imagewebp($targetImage, $destination, $quality);

            // Bersihkan resource memori
            imagedestroy($sourceImage);
            imagedestroy($targetImage);

            return trim($folder, '/') . '/' . $filename;

        } catch (\Throwable $e) {
            Log::error('Gagal convert ke WebP, fallback ke upload biasa: ' . $e->getMessage());
            if (isset($sourceImage) && is_resource($sourceImage)) {
                imagedestroy($sourceImage);
            }
            return $file->store($folder, 'public');
        }
    }
}
```

### B. Perbandingan Integrasi pada Controller
Tidak ada perubahan pada struktur database maupun response API/Blade.

```diff
// app/Http/Controllers/Admin/ArticleController.php
+ use App\Services\ImageService;

  if ($request->hasFile('image')) {
-     $path = $request->file('image')->store('articles-covers', 'public');
+     $path = ImageService::uploadAsWebp($request->file('image'), 'articles-covers', 80, 1600);
      $validated['image'] = $path;
  }
```

---

## 5. Rencana Transisi Aman (Zero Downtime Strategy)

Karena website **sudah beroperasi di production**, implementasi wajib mengikuti prinsip kehati-hatian:

```
[Phase 1: Validasi & Service]
         │
         ▼
[Phase 2: Whitelist Form Input] ──► Form tetap menerima .jpg, .png, .webp (tidak menolak input user lama)
         │
         ▼
[Phase 3: Rollout Bertahap]    ──► Terapkan per modul (Mulai dari Cover Artikel & Berita)
         │
         ▼
[Phase 4: Backward Compatibility] ──► Gambar lama (.jpg/.png) TETAP dibiarkan dan dapat diload normal
         │
         ▼
[Phase 5: Optional Batch Script]  ──► Artisan Command untuk mengonversi gambar lama saat off-peak hours
```

### Catatan Kritis untuk Tim:
1. **Backward Compatibility:**
   Database menyimpan path relatif lengkap dengan ekstensinya (misal `articles-covers/abc.png` atau `articles-covers/xyz.webp`). Blade/Frontend menggunakan `asset('storage/' . $item->image)`. Dengan demikian, gambar lama bertipe `.png`/`.jpg` dan gambar baru bertipe `.webp` **dapat hidup berdampingan tanpa error 404**.
2. **Validasi Request:**
   Aturan validasi di FormRequest / Controller tetap mempertahankan:
   `'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120'`
   User bebas mengunggah JPG atau PNG dari perangkat mereka, sistem backend yang bertugas menstandardisasinya menjadi `.webp`.
3. **Kapasitas Memori (PHP `memory_limit`):**
   Saat fungsi GD melakukan `imagecreatefromjpeg()` untuk file beresolusi sangat besar (misal 4K/6000x4000 dari kamera DSLR), GD membutuhkan alokasi memori RAM uncompressed. Pastikan `memory_limit` PHP di server minimal `256M` (umumnya sudah default di Laravel/cPanel).

---

## 6. Bahan Diskusi Tim Pengembang (Discussion Points)

Saat mendiskusikan dokumen ini bersama tim, berikut poin-poin keputusan yang perlu disepakati:

1. **Pilihan Engine:** Apakah sepakat menggunakan **Native PHP GD** (rekomendasi: zero-dependency) atau ingin memakai package **`intervention/image`**?
2. **Standar Kualitas & Dimensi:**
   - Kualitas WebP default: **80%** (titik temu terbaik antara rasio kompresi dan ketajaman mata manusia).
   - Batas Max Width: Apakah disepakati di **1920px** untuk cover/banner dan **800px** untuk foto profil?
3. **Ruang Lingkup Rollout:**
   - Apakah konversi diterapkan untuk **semua modul** atau diprioritaskan pada **Artikel, Berita, dan Katalog Riset** terlebih dahulu?
4. **Strategi File Lama:**
   - Apakah gambar lama dibiarkan seperti apa adanya (status quo), atau perlu dibuatkan satu perintah Artisan (`php artisan images:convert-to-webp`) yang dijalankan sekali untuk menghemat storage server?
