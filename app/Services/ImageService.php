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

    /**
     * Konversi dan simpan binary gambar (dari base64 / URL) ke format WebP di disk public.
     */
    public static function storeBinaryAsWebp(
        string $binary,
        string $folder = 'uploads',
        int $quality = 80,
        ?int $maxWidth = 1600
    ): ?string {
        $sourceImage = @imagecreatefromstring($binary);
        if (!$sourceImage) {
            return null;
        }

        try {
            $origWidth = imagesx($sourceImage);
            $origHeight = imagesy($sourceImage);

            if ($maxWidth && $origWidth > $maxWidth) {
                $newWidth = $maxWidth;
                $newHeight = (int) round(($origHeight / $origWidth) * $newWidth);
            } else {
                $newWidth = $origWidth;
                $newHeight = $origHeight;
            }

            $targetImage = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($targetImage, false);
            imagesavealpha($targetImage, true);
            $transparent = imagecolorallocatealpha($targetImage, 0, 0, 0, 127);
            imagefilledrectangle($targetImage, 0, 0, $newWidth, $newHeight, $transparent);

            imagecopyresampled(
                $targetImage,
                $sourceImage,
                0, 0, 0, 0,
                $newWidth,
                $newHeight,
                $origWidth,
                $origHeight
            );

            $filename = Str::random(40) . '.webp';
            $cleanFolder = trim($folder, '/');
            $targetDir = storage_path('app/public/' . $cleanFolder);
            if (!file_exists($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $destination = $targetDir . '/' . $filename;
            imagewebp($targetImage, $destination, $quality);

            imagedestroy($sourceImage);
            imagedestroy($targetImage);

            return $cleanFolder . '/' . $filename;
        } catch (\Throwable $e) {
            Log::error('Gagal menyimpan binary gambar ke WebP: ' . $e->getMessage());
            return null;
        }
    }
}