<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

final class ResearchPdf
{
    public static function store(UploadedFile $file, bool $premium): string
    {
        $path = $file->store('reports', $premium ? 'local' : 'public');
        if (!$path) {
            throw new RuntimeException('Gagal menyimpan PDF riset.');
        }

        return $premium ? $path : '/storage/'.$path;
    }

    public static function filename(string $reference): string
    {
        if (!preg_match('#^(?:/?storage/)?reports/([a-zA-Z0-9_.-]+\.pdf)$#iD', $reference, $parts)) {
            throw new RuntimeException('Referensi PDF tidak valid.');
        }

        return $parts[1];
    }

    public static function path(string $reference, bool $private): string
    {
        $dir = storage_path('app/'.($private ? 'private' : 'public').'/reports');
        $path = $dir.'/'.self::filename($reference);
        $normalizedDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $dir);
        if (DIRECTORY_SEPARATOR === '\\' && preg_match('/^[a-z]:\\\\/', $normalizedDir)) {
            $normalizedDir = strtoupper($normalizedDir[0]).substr($normalizedDir, 1);
        }
        if (is_link($path) || is_link($normalizedDir) || (file_exists($normalizedDir) && realpath($normalizedDir) !== $normalizedDir)) {
            throw new RuntimeException('Lokasi PDF tidak aman.');
        }

        return $path;
    }

    public static function resolve(string $reference): ?string
    {
        try {
            // Existing references survive migration. New private uploads must never fall back to public storage.
            $private = self::path($reference, true);
            if (is_file($private)) {
                return $private;
            }
            if (!preg_match('#^/?storage/#', $reference)) {
                return null;
            }
            $legacy = self::path($reference, false);

            return is_file($legacy) ? $legacy : null;
        } catch (RuntimeException) {
            return null;
        }
    }
}