<?php

namespace App\Services\MyAvenir;

use App\Models\Setting;
use App\Models\User;
use App\Services\OpenRouterService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Saklar dan batas biaya AI My Avenir. Satu pertanyaan satu baris di ai_usage_logs, dibuat sebelum ada yang dikirim.
 * Biaya tertinggi tiap panggilan dipesan dulu di bawah satu kunci, lalu diganti biaya nyatanya. Proses yang mati di tengah meninggalkan pesanannya, jadi batasnya tidak bisa terlewati.
 */
class JatahAi
{
    public const FITUR = 'my_avenir_ai';

    private const SAKLAR = 'my_avenir_ai';

    public function __construct(private OpenRouterService $ai) {}

    /** Kenapa AI-nya tidak bisa dipakai akun ini sekarang, null kalau bisa */
    public function halangan(User $u): ?string
    {
        return match (true) {
            ! config('my_avenir.ai.aktif') => 'AI-nya dimatikan di server',
            ! $this->nyala() => 'AI-nya sedang dimatikan',
            ! $this->ai->isConfigured() => 'Kunci OpenRouter belum diisi di setelan admin',
            $this->terpakai() >= config('my_avenir.ai.batas_bulan') => 'Batas biaya AI bulan ini sudah habis',
            $this->hariIni($u) >= config('my_avenir.ai.batas_hari') => 'Jatah '.config('my_avenir.ai.batas_hari').' pertanyaan AI-mu hari ini sudah habis',
            default => null,
        };
    }

    public function keadaan(User $u): array
    {
        return ['nyala' => config('my_avenir.ai.aktif') && $this->nyala(), 'halangan' => $this->halangan($u), 'terpakai' => round($this->terpakai(), 4), 'batas_bulan' => config('my_avenir.ai.batas_bulan'),
            'hari' => $this->hariIni($u), 'batas_hari' => config('my_avenir.ai.batas_hari')];
    }

    /** Dibaca langsung dari tabelnya, supaya mematikan langsung berlaku */
    private function nyala(): bool
    {
        return DB::table('settings')->where('key', self::SAKLAR)->value('value') !== '0';
    }

    public function saklar(bool $nyala): void
    {
        Setting::setValue(self::SAKLAR, $nyala ? '1' : '0');
    }

    private function terpakai(): float
    {
        return (float) DB::table('ai_usage_logs')->where('feature', self::FITUR)->where('created_at', '>=', now()->startOfMonth())->sum('cost_usd');
    }

    private function hariIni(User $u): int
    {
        return DB::table('ai_usage_logs')->where('feature', self::FITUR)->where('user_id', $u->getKey())->where('created_at', '>=', now()->startOfDay())->count();
    }

    /** Membuka baris untuk satu pertanyaan. Isi pertanyaannya tidak ikut dicatat, karena percakapannya cuma milik akun itu. */
    public function buka(User $u): int
    {
        return $this->terkunci(function () use ($u) {
            if ($x = $this->halangan($u)) {
                throw new AiTidakBisa($x);
            }

            return DB::table('ai_usage_logs')->insertGetId(['user_id' => $u->getKey(), 'feature' => self::FITUR, 'provider' => 'openrouter', 'model' => config('my_avenir.ai.model'), 'question' => 'Pertanyaan di My Avenir (isinya tidak dicatat)',
                'status' => 'error', 'cost_usd' => 0, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Memesan biaya tertinggi satu panggilan */
    public function pesan(int $id, float $maks): void
    {
        $this->terkunci(function () use ($id, $maks) {
            if (! config('my_avenir.ai.aktif') || ! $this->nyala()) {
                throw new AiTidakBisa('AI-nya sedang dimatikan');
            }
            if ($this->terpakai() + $maks > config('my_avenir.ai.batas_bulan')) {
                throw new AiTidakBisa('Batas biaya AI bulan ini sudah habis');
            }
            DB::table('ai_usage_logs')->where('id', $id)->increment('cost_usd', $maks);
        });
    }

    /** Mengganti pesanan satu panggilan dengan biaya nyatanya */
    public function catat(int $id, float $maks, float $nyata, int $masuk = 0, int $keluar = 0): void
    {
        DB::table('ai_usage_logs')->where('id', $id)->incrementEach(['cost_usd' => $nyata - $maks, 'prompt_tokens' => $masuk, 'completion_tokens' => $keluar, 'total_tokens' => $masuk + $keluar]);
    }

    public function tutup(int $id, string $status, float $mulai): void
    {
        DB::table('ai_usage_logs')->where('id', $id)->update(['status' => $status, 'latency_ms' => (int) round((microtime(true) - $mulai) * 1000), 'updated_at' => now()]);
    }

    /** Biaya paling tinggi satu panggilan: satu token dianggap 2,5 huruf, jawabannya penuh, dan penyedianya dua kali harga daftar */
    public static function maks(string $isi): float
    {
        $h = config('my_avenir.ai.harga');

        return round((mb_strlen($isi) / 2.5 * $h['masuk'] + config('my_avenir.ai.maks_token') * $h['keluar']) * 2 / 1e6, 6);
    }

    private function terkunci(callable $f): mixed
    {
        return Cache::lock('my_avenir_ai:jatah', 10)->block(5, $f);
    }
}
