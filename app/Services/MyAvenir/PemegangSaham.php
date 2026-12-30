<?php

namespace App\Services\MyAvenir;

use App\Http\Controllers\DeskBriefController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pemegang saham dari snapshot kepemilikan situs, sama dengan yang dibaca Terminal. Di beberapa emiten (SIDO, CCSI, SCCO, SMAR di berkas Mei 2026) kolom
 * berkasnya bergeser: nama pemegangnya berisi jenis investor ("Corporate"), dan semua pemegang sejenis terjumlah jadi satu baris. Pemegang aslinya tercatat
 * keluar di berkas yang sama, jadi baris itu dikembalikan ke pemegang yang jumlah lembarnya persis sama, atau yang namanya menempel di nama emiten.
 */
class PemegangSaham
{
    private const JENIS = ['Individual', 'Corporate', 'Mutual Funds', 'Securities Company', 'Private Equity', 'Investment Advisors', 'Private Bank', 'Firm', 'Bank', 'Insurance', 'State Owned Enterprises', 'Investment Manager', 'Pension Funds',
        'Venture Capital', 'Partnership', 'Trustee Bank', 'Sovereign Wealth Fund', 'Sole Proprietorship', 'Government', 'Financial Institutional', 'PermanentEstablishment', 'Brokerage Firms', 'Exchange Traded Funds',
        'Capital Market Supporting Institutions And Professions', 'Commanditaire Vennootschap (CV) Or Limited Partnership', 'Hedge Fund', 'Cooperatives', 'Investment Fund Selling Agent', 'Foundation', 'International Organization',
        'State Owned Company', 'Peer To Peer Lending', 'Educational Institution', 'Diocese'];

    public function __construct(private DeskBriefController $terminal) {}

    /** @return array{asof: ?string, public: float, holders: list<array{n: string, p: float, s: ?int, c: string, f: int}>, bergeser: bool} bergeser: namanya hilang dan tidak bisa dikembalikan */
    public function untuk(string $kode): array
    {
        $o = $this->terminal->emitenProfileOwnership($kode)['ownership'];
        if (! array_filter($o['holders'], self::bergeser(...))) {
            return $o + ['bergeser' => false];
        }
        $h = Cache::remember("my_avenir_pemegang_v1_{$kode}_{$o['asof']}", 3600, fn () => $this->betulkan($kode, $o) ?? []);
        usort($h, fn ($a, $b) => $b['p'] <=> $a['p']);

        return ['holders' => $h, 'bergeser' => ! $h] + $o;
    }

    public static function bergeser(array $h): bool
    {
        return in_array($h['n'], self::JENIS, true);
    }

    private function betulkan(string $kode, array $o): ?array
    {
        $disk = Storage::disk('public');
        foreach (DB::table('ownership_snapshots')->whereNotNull('file_path')->where('period_date', $o['asof'])->orderByDesc('id')->limit(12)->pluck('file_path') as $berkas) {
            $d = $disk->exists($berkas) ? json_decode((string) $disk->get($berkas), true) : null;
            // Nama emiten per baris, karena di baris yang bergeser nama pemegangnya menempel di situ
            $emiten = array_column(array_filter($d['edges'] ?? [], fn ($e) => ($e['ticker'] ?? '') === $kode), 'issuer', 'investor');
            if ($emiten) {
                $keluar = array_filter($d['changes'] ?? [], fn ($x) => ($x['ticker'] ?? '') === $kode && ($x['source'] ?? '') !== 'Laporan IDX' && ($x['prevShares'] ?? 0) > 0 && ($x['latestShares'] ?? null) === 0);

                return self::cocokkan($o['holders'], $keluar, $emiten);
            }
        }

        return null;
    }

    private static function cocokkan(array $holders, array $keluar, array $emiten): ?array
    {
        $hasil = [];
        foreach ($holders as $h) {
            if (! self::bergeser($h)) {
                $hasil[] = $h;

                continue;
            }
            if ($cocok = self::jumlahPersis($keluar, (int) $h['s'])) {
                foreach ($cocok as $k) {
                    $hasil[] = ['n' => $k['investor'], 'p' => (float) $k['prevPct'], 's' => (int) $k['prevShares'], 'c' => ($k['classification'] ?? '') ?: $h['n'], 'f' => ($k['localForeign'] ?? '') === 'F' ? 1 : 0];
                }
            } elseif (count($cocok = array_filter($keluar, fn ($k) => Str::endsWith(Str::upper($emiten[$h['n']] ?? ''), ' '.Str::upper($k['investor'])))) === 1) {
                $hasil[] = ['n' => reset($cocok)['investor'], 'c' => $h['n']] + $h;
            } else {
                return null;
            }
            $keluar = array_diff_key($keluar, $cocok);
        }

        return $hasil;
    }

    /** Kumpulan pemegang yang jumlah lembarnya persis $lembar */
    private static function jumlahPersis(array $keluar, int $lembar): array
    {
        if (! $keluar || $lembar <= 0 || count($keluar) > 20) {
            return [];
        }
        $k = array_key_first($keluar);
        $sisa = array_diff_key($keluar, [$k => 1]);
        if ((int) $keluar[$k]['prevShares'] === $lembar) {
            return [$k => $keluar[$k]];
        }
        if ($x = self::jumlahPersis($sisa, $lembar - (int) $keluar[$k]['prevShares'])) {
            return [$k => $keluar[$k]] + $x;
        }

        return self::jumlahPersis($sisa, $lembar);
    }
}
