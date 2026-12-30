<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use Illuminate\Support\Str;

/**
 * Satu baris di ai_usage_logs untuk tiap panggilan ke model. Isi permintaan dan jawabannya tidak dicatat, begitu juga pesan galat aslinya,
 * karena bisa memuat isinya. Catatan yang gagal ditulis tidak mengganggu fiturnya.
 */
class CatatanAi
{
    /** @param  array{masuk?: int, keluar?: int, biaya?: ?float}  $h */
    public static function tulis(string $fitur, string $penyedia, string $model, float $mulai, array $h = [], ?string $sebab = null, ?string $oleh = null): void
    {
        [$masuk, $keluar] = [max(0, (int) ($h['masuk'] ?? 0)), max(0, (int) ($h['keluar'] ?? 0))];
        rescue(fn () => AiUsageLog::create([
            'user_id' => $oleh ?? auth()->id(), 'feature' => $fitur, 'provider' => $penyedia, 'model' => Str::limit($model, 100, ''),
            'prompt_tokens' => $masuk, 'completion_tokens' => $keluar, 'total_tokens' => $masuk + $keluar, 'cost_usd' => $h['biaya'] ?? null,
            'question' => self::nama($fitur).' (isinya tidak dicatat)', 'status' => $sebab === null ? 'ok' : ($sebab === self::sebab(429) ? 'rate_limited' : 'error'), 'sebab' => $sebab,
            'latency_ms' => (int) round((microtime(true) - $mulai) * 1000),
        ]));
    }

    public static function nama(string $fitur): string
    {
        return config("ai_fitur.catatan.$fitur") ?? Str::ucfirst(str_replace('_', ' ', $fitur));
    }

    /** Kode HTTP jadi kalimat tetap. 0 berarti tidak ada jawaban. */
    public static function sebab(int $kode): string
    {
        return match (true) {
            $kode === 0, $kode === 408, $kode === 504, $kode === 524 => 'Penyedianya tidak menjawab',
            $kode === 401, $kode === 403 => 'Kuncinya ditolak atau batas kuncinya habis',
            $kode === 402 => 'Saldo penyedianya habis',
            $kode === 404 => 'Model atau penyedianya tidak tersedia',
            $kode === 429 => 'Kena batas atau penyedianya sedang penuh',
            $kode >= 500 => 'Penyedianya sedang bermasalah',
            default => 'Permintaannya ditolak penyedia',
        };
    }

    public const TAK_TERBACA = 'Jawabannya tidak bisa dibaca';

    /** Baris lama tidak punya sebab. Yang tersimpan pesan galatnya, jadi cuma kodenya yang diambil, bukan kalimatnya. */
    public static function dariPesan(string $status, ?string $pesan): string
    {
        return match (true) {
            preg_match('/\b(?:status(?: code)?|HTTP|error|code)\D{0,12}([45]\d\d)\b/i', (string) $pesan, $m) === 1 => self::sebab((int) $m[1]),
            preg_match('/time(?:d )?\s?out|cURL error (?:6|7|28)\b/i', (string) $pesan) === 1 => self::sebab(0),
            $status === 'rate_limited' => self::sebab(429),
            default => 'Sebabnya belum tercatat',
        };
    }
}
