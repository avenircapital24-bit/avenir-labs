<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class OgImageController extends Controller
{
    /**
     * Generate or serve an optimized 1200x630 OpenGraph JPEG image (< 150KB)
     * specially tailored for WhatsApp, Facebook, Twitter, and LinkedIn link previews.
     */
    public function show(Request $request)
    {
        $path = $request->query('path');
        if (!$path) {
            return $this->serveDefaultOgImage();
        }

        // Decode if encoded
        $path = urldecode($path);

        // Sanitize path to prevent directory traversal
        if (str_contains($path, '..')) {
            return $this->serveDefaultOgImage();
        }

        $fullPath = null;

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            // For remote images, check cache first or fetch
            $cacheHash = 'remote_' . md5($path);
            $cacheDir = storage_path('app/public/og-cache');
            if (!file_exists($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            $cacheFile = $cacheDir . '/' . $cacheHash . '.jpg';

            if (!file_exists($cacheFile)) {
                $ctx = stream_context_create(['http' => ['timeout' => 5]]);
                $content = @file_get_contents($path, false, $ctx);
                if ($content) {
                    $tempRemote = $cacheDir . '/temp_' . md5($path);
                    file_put_contents($tempRemote, $content);
                    $fullPath = $tempRemote;
                } else {
                    return $this->serveDefaultOgImage();
                }
            } else {
                return response()->file($cacheFile, [
                    'Content-Type' => 'image/jpeg',
                    'Cache-Control' => 'public, max-age=31536000',
                ]);
            }
        } else {
            $cleanPath = ltrim(parse_url($path, PHP_URL_PATH), '/');
            $fullPath = public_path($cleanPath);

            if (!file_exists($fullPath)) {
                $storagePath = storage_path('app/public/' . str_replace('storage/', '', $cleanPath));
                if (file_exists($storagePath)) {
                    $fullPath = $storagePath;
                } else {
                    return $this->serveDefaultOgImage();
                }
            }
        }

        $cacheHash = md5($fullPath . '_' . filemtime($fullPath));
        $cacheDir = storage_path('app/public/og-cache');
        if (!file_exists($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/' . $cacheHash . '.jpg';

        if (!file_exists($cacheFile)) {
            $this->createOptimizedOgJpeg($fullPath, $cacheFile);
        }

        // Clean up temp file if remote
        if (isset($tempRemote) && file_exists($tempRemote)) {
            @unlink($tempRemote);
        }

        if (file_exists($cacheFile)) {
            return response()->file($cacheFile, [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'public, max-age=31536000',
            ]);
        }

        return $this->serveDefaultOgImage();
    }

    private function serveDefaultOgImage()
    {
        $defaultPath = public_path('images/hero_laptop.png');
        if (!file_exists($defaultPath)) {
            abort(404);
        }

        $cacheDir = storage_path('app/public/og-cache');
        if (!file_exists($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/default_hero_og.jpg';

        if (!file_exists($cacheFile)) {
            $this->createOptimizedOgJpeg($defaultPath, $cacheFile);
        }

        return response()->file($cacheFile, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }

    private function createOptimizedOgJpeg($sourcePath, $targetPath)
    {
        $info = @getimagesize($sourcePath);
        if (!$info) {
            return false;
        }

        $mime = $info['mime'];
        switch ($mime) {
            case 'image/jpeg':
                $src = @imagecreatefromjpeg($sourcePath);
                break;
            case 'image/png':
                $src = @imagecreatefrompng($sourcePath);
                break;
            case 'image/webp':
                $src = @imagecreatefromwebp($sourcePath);
                break;
            case 'image/gif':
                $src = @imagecreatefromgif($sourcePath);
                break;
            default:
                $src = false;
        }

        if (!$src) {
            return false;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);

        $targetW = 1200;
        $targetH = 630;

        $dst = imagecreatetruecolor($targetW, $targetH);

        // Fill background with sleek dark color #090b0a
        $bg = imagecolorallocate($dst, 9, 11, 10);
        imagefill($dst, 0, 0, $bg);

        // Calculate aspect ratio fit or crop
        $scale = min($targetW / $origW, $targetH / $origH);
        $newW = (int) round($origW * $scale);
        $newH = (int) round($origH * $scale);
        $offX = (int) round(($targetW - $newW) / 2);
        $offY = (int) round(($targetH - $newH) / 2);

        imagecopyresampled($dst, $src, $offX, $offY, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($src);

        // Save as JPEG with 82% quality (results in ~70KB - 120KB crisp image for WhatsApp)
        imagejpeg($dst, $targetPath, 82);
        imagedestroy($dst);

        return true;
    }
}
