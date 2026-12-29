<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Teks di strip, gerbang premium, dan tombol halaman publik harus terbaca
 * di mode terang maupun gelap (kontras minimal 4,5 banding 1).
 */
class KontrasTemaHalamanPublikTest extends TestCase
{
    private static function baca(string $berkas): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/'.$berkas);
    }

    private static function token(string $tema): array
    {
        $css = self::baca('resources/css/app.css');
        self::assertSame(1, preg_match("/^html\[data-theme='{$tema}'\] \{(.*?)^\}/ms", $css, $blok), "Blok token tema {$tema} tidak ditemukan");
        preg_match_all('/--brand-([a-z-]+):\s*([^;]+);/', $blok[1], $cocok, PREG_SET_ORDER);
        $token = array_column($cocok, 2, 1);
        foreach ($token as $nama => $nilai) {
            if (preg_match('/^var\(--brand-([a-z-]+)\)$/', $nilai, $rujuk)) {
                $token[$nama] = $token[$rujuk[1]];
            }
        }

        return $token;
    }

    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function campur(string $a, float $bagian, string $b): string
    {
        $hasil = array_map(fn ($x, $y) => (int) round($x * $bagian + $y * (1 - $bagian)), self::rgb($a), self::rgb($b));

        return vsprintf('#%02x%02x%02x', $hasil);
    }

    private static function kontras(string $a, string $b): float
    {
        $terang = function (string $hex): float {
            $k = array_map(function ($v) {
                $v /= 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, self::rgb($hex));

            return 0.2126 * $k[0] + 0.7152 * $k[1] + 0.0722 * $k[2];
        };
        $nilai = [$terang($a), $terang($b)];

        return (max($nilai) + 0.05) / (min($nilai) + 0.05);
    }

    public static function tema(): array
    {
        return ['terang' => ['light'], 'gelap' => ['dark']];
    }

    #[DataProvider('tema')]
    public function test_pasangan_warna_terbaca(string $tema): void
    {
        $t = self::token($tema);
        $pasangan = [
            'aksen strip Langganan, Masuk, Daftar, Lupa sandi' => [self::campur($t['emerald'], 0.35, $t['paper']), $t['ink']],
            'strip pendaftaran mitra' => [$t['emerald'], $t['header']],
            'ajakan katalog di halaman mitra' => [$t['muted'], $t['header']],
            'tombol garis di halaman mitra' => [$t['header-text'], $t['header']],
            'tombol hijau' => [$t['primary-ink'], $t['emerald']],
            'contoh isian formulir' => [$t['muted'], $t['paper']],
            'saham naik di strip pasar' => ['#7ee2ac', '#101411'],
            'gerbang premium katalog' => ['#f4f8f5', '#101713'],
        ];
        foreach ($pasangan as $nama => [$teks, $latar]) {
            $this->assertGreaterThanOrEqual(4.5, self::kontras($teks, $latar), "{$nama} ({$tema})");
        }
    }

    public function test_halaman_memakai_pasangan_yang_diuji(): void
    {
        $campuran = 'color: color-mix(in srgb, var(--emerald) 35%, var(--paper));';
        foreach (['Subscription', 'Auth/Login', 'Auth/Register', 'Auth/ForgotPassword'] as $halaman) {
            $this->assertStringContainsString($campuran, self::baca("resources/js/Pages/V2/{$halaman}.vue"), $halaman);
        }
        $this->assertMatchesRegularExpression('/\.premium-gate \{[^}]*background: #101713;\s*color: #f4f8f5;/', self::baca('resources/js/Pages/V2/KatalogDetail.vue'));
        $this->assertStringContainsString('.ticker-item .up { color:#7ee2ac; }', self::baca('resources/js/Components/NewMarketStrip.vue'));
        $this->assertStringNotContainsString('bg-brand-emerald text-white', self::baca('resources/js/Components/V2/Navbar.vue'));
    }

    /**
     * Vue membuang semua yang ada setelah :global(...), jadi
     * ":global(html[data-theme='dark']) .kotak" malah mewarnai seluruh html.
     */
    public function test_aturan_tema_tidak_menimpa_seluruh_halaman(): void
    {
        foreach (['Partners', 'KatalogDetail'] as $halaman) {
            $this->assertDoesNotMatchRegularExpression('/:global\((?:html\[data-theme=[^)]*|\.dark)\)\s+[.\[]/', self::baca("resources/js/Pages/V2/{$halaman}.vue"), $halaman);
        }
    }
}
