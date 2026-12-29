<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Ownership Intelligence harus ikut tema terang: setiap token punya nilai
 * terang, dan warna teksnya terbaca (kontras minimal 4,5 banding 1).
 */
class TemaTerangOwnershipTest extends TestCase
{
    private function baca(string $berkas): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/'.$berkas);
    }

    private function token(string $pemilih): array
    {
        $css = $this->baca('public/css/ownership-v2.css');
        $awal = strpos($css, $pemilih." {\n");
        $this->assertNotFalse($awal, "Blok {$pemilih} tidak ditemukan");
        $blok = substr($css, $awal, strpos($css, "\n}", $awal) - $awal);
        preg_match_all('/(--[\w-]+):\s*([^;]+);/', $blok, $cocok, PREG_SET_ORDER);

        return array_column($cocok, 2, 1);
    }

    private function kontras(string $a, string $b): float
    {
        $terang = function (string $hex): float {
            $k = array_map(function ($v) {
                $v = hexdec($v) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $k[0] + 0.7152 * $k[1] + 0.0722 * $k[2];
        };
        $nilai = [$terang($a), $terang($b)];

        return (max($nilai) + 0.05) / (min($nilai) + 0.05);
    }

    public function test_setiap_token_warna_punya_nilai_terang(): void
    {
        $warna = fn (array $t) => array_keys(array_filter($t, fn ($v) => str_starts_with($v, '#') || str_starts_with($v, 'rgba')));
        $this->assertSame([], array_diff($warna($this->token(".oi-root,\n#brTip")), array_keys($this->token('html[data-theme="light"] :is(.oi-root, #brTip, .pfOv)'))));
        $this->assertSame([], array_diff($warna($this->token("\n:root")), array_keys($this->token("\nhtml[data-theme=\"light\"]"))));
    }

    public function test_teks_terbaca_di_tema_terang(): void
    {
        $utama = $this->token('html[data-theme="light"] :is(.oi-root, #brTip, .pfOv)');
        $data = $this->token("\nhtml[data-theme=\"light\"]");
        $teks = ['--ink', '--ink2', '--muted', '--faint', '--green', '--red', '--amber', '--gold', '--blue', '--violet', '--teal'];
        $teksData = ['--oi-naik', '--oi-turun', '--oi-netral', '--oi-emas', '--oi-oranye', '--oi-afiliasi', '--oi-langit', '--oi-biru', '--oi-manual', '--oi-ungu', '--oi-ungu2', '--oi-teks', '--oi-teks2', '--oi-redup', '--oi-sumbu'];
        foreach (['--card', '--bg', '--inset', '--card2'] as $latar) {
            foreach ($teks as $nama) {
                $this->assertGreaterThanOrEqual(4.5, $this->kontras($utama[$nama], $utama[$latar]), "{$nama} di {$latar}");
            }
            foreach ($teksData as $nama) {
                $this->assertGreaterThanOrEqual(4.5, $this->kontras($data[$nama], $utama[$latar]), "{$nama} di {$latar}");
            }
        }
    }

    public function test_warna_di_javascript_mengikuti_token(): void
    {
        $js = $this->baca('resources/js/Composables/useOwnershipV2Helpers.js');
        foreach (['OI_COLORS', 'JENIS_COLORS'] as $nama) {
            $awal = strpos($js, "export const {$nama} = {");
            $this->assertNotFalse($awal);
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b/i', substr($js, $awal, strpos($js, '};', $awal) - $awal), $nama);
        }
    }
}
