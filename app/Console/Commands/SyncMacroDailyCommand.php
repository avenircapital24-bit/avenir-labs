<?php

namespace App\Console\Commands;

use App\Models\MacroSeries;
use App\Services\Makro\CatatanTarik;
use App\Services\Makro\Simpanan;
use App\Services\Makro\SumberCsi;
use App\Services\Makro\SumberDjppr;
use App\Services\Makro\SumberFred;
use App\Services\Makro\SumberIndeks;
use App\Services\Makro\SumberKorea;
use App\Services\Makro\SumberPhei;
use App\Services\Makro\SumberResmi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncMacroDailyCommand extends Command
{
    protected $signature = 'macro:sync-daily {--history=30 : Jumlah observasi historis FRED yang diambil}';
    protected $description = 'Sinkronisasi data makro: sumber resmi (BI, US Treasury, New York Fed, BLS, BPS), lalu TradingView untuk SBN 5Y dan 10Y dan FRED untuk seri pemerintah AS lainnya';

    public function handle(): int
    {
        $historyLimit = max(2, (int) $this->option('history'));

        $this->info('Memulai sinkronisasi seri makro harian...');

        // 1. Sumber resmi. Yang gagal dilewati, angka lamanya tetap tampil.
        $resmi = SumberResmi::tarik();
        foreach ($resmi as $nama => $n) {
            $this->line("  {$nama}: ".(is_int($n) ? "{$n} baris baru" : $n));
        }

        // 2. TradingView, hanya SBN 5Y dan 10Y. Tenor lain dan CDS diisi tangan lewat Admin, Data Makro.
        $tv = self::tradingViewNyala() ? $this->tradingView(is_int($resmi['JISDOR'])) : 'dilewati, tidak dinyalakan di situs ini';
        $this->line('  TradingView: '.($tv === null ? 'dilewati, pasar belum tutup atau JISDOR hari itu belum terbit' : (is_int($tv) ? "{$tv} baris baru" : $tv)));

        // Tandai seri domestik harian yang sumber API-nya belum tersedia/belum stabil (tanpa dummy)
        $unavailableDomestic = [
            'sbn_2y' => ['label' => 'SBN 2 Tahun', 'unit' => '%', 'optional' => false, 'note' => 'Data belum tersedia (menunggu sumber stabil)'],
            'cds_5y' => ['label' => 'CDS Indonesia 5 Tahun', 'unit' => 'bp', 'optional' => true, 'note' => 'Data belum tersedia (seri opsional)'],
            'indonia' => ['label' => 'INDONIA', 'unit' => '%', 'optional' => true, 'note' => 'Data belum tersedia (sumber BI belum stabil)'],
        ];
        foreach ($unavailableDomestic as $sKey => $meta) {
            $hasExisting = MacroSeries::where('series_key', $sKey)->exists();
            if (!$hasExisting) {
                MacroSeries::updateOrCreate(
                    ['series_key' => $sKey, 'as_of_date' => null],
                    [
                        'label' => $meta['label'],
                        'region' => 'domestik',
                        'frequency' => 'daily',
                        'unit' => $meta['unit'],
                        'period_label' => null,
                        'value' => null,
                        'source' => 'Belum tersedia',
                        'status' => 'unavailable',
                        'is_optional' => $meta['optional'],
                        'notes' => $meta['note'],
                    ]
                );
                $this->line("  [UNAVAILABLE] {$meta['label']} ({$sKey}) -> ditandai Data belum tersedia");
            }
        }

        // 3. FRED untuk seri pemerintah AS yang belum ditarik langsung. Imbal hasil UST ikut dari sini hanya bila US Treasury gagal.
        $fred = SumberFred::tarik(! is_int($resmi['US Treasury']), $historyLimit);
        $this->line('  FRED: '.(is_int($fred) ? "{$fred} baris baru" : $fred));

        // 4. Sumber yang pemiliknya minta izin tayang. Yang belum dinyalakan di Admin atau MAKRO_IZIN dilewati dan angka lamanya tidak disentuh. KOSPI sesudah FMP, dan hanya bila kuncinya terisi.
        $berizin = [];
        foreach ([SumberIndeks::NAMA => SumberIndeks::tarik(...), SumberKorea::NAMA => SumberKorea::tarik(...), SumberCsi::NAMA => SumberCsi::tarik(...), 'DJPPR' => SumberDjppr::tarik(...), SumberPhei::NAMA => SumberPhei::tarik(...)] as $nama => $f) {
            try {
                $berizin[$nama] = $f();
            } catch (\Throwable $e) {
                $berizin[$nama] = 'gagal: '.mb_substr($e->getMessage(), 0, 160);
                Log::warning("Sumber makro {$nama} {$berizin[$nama]}");
            }
            $this->line("  {$nama}: ".(is_int($berizin[$nama]) ? "{$berizin[$nama]} baris baru" : $berizin[$nama]));
        }

        CatatanTarik::simpan($resmi + ($tv === null ? [] : ['TradingView' => $tv]) + ['FRED' => $fred] + $berizin, array_filter([SumberIndeks::NAMA => SumberIndeks::$rinci]));
        $this->info('Sinkronisasi makro harian selesai.');
        return self::SUCCESS;
    }

    /** Tanpa pengaturan, hanya nyala di Demo. Situs asli menunggu izin TradingView atau sumber pengganti. */
    public static function tradingViewNyala(): bool
    {
        $atur = config('services.tradingview.makro');

        return $atur === null || $atur === '' ? parse_url((string) config('app.url'), PHP_URL_HOST) === 'demo.researchavenir.com' : filter_var($atur, FILTER_VALIDATE_BOOL);
    }

    /**
     * TradingView tidak memberi tanggal, jadi tanggalnya diambil dari JISDOR yang hanya terbit di hari kerja.
     * Hanya baris hari ini yang boleh diperbarui. Hari sebelumnya diisi bila masih kosong, tidak pernah ditimpa.
     *
     * @return int|string|null jumlah baris baru, pesan gagal, atau null bila belum waktunya
     */
    private function tradingView(bool $jisdorBerhasil): int|string|null
    {
        $jam = now()->timezone('Asia/Jakarta');
        $hari = $jisdorBerhasil ? substr((string) MacroSeries::where('series_key', 'usdidr')->where('source', 'like', '%JISDOR%')->max('as_of_date'), 0, 10) : '';
        $hariIni = $jam->toDateString();
        $kemarin = $jam->copy()->previousWeekday()->toDateString();
        $sore = $hari === $hariIni && $jam->hour >= 17;
        // Pagi sebelum pasar buka dan akhir pekan, angkanya masih penutupan hari kerja terakhir.
        $susulan = $hari === $kemarin && ($jam->hour < 9 || $jam->isWeekend());
        if (! $sore && ! $susulan) {
            return null;
        }
        try {
            $res = Http::timeout(12)->withHeaders(['User-Agent' => 'Mozilla/5.0'])->post('https://scanner.tradingview.com/global/scan', [
                'symbols' => ['tickers' => ['TVC:ID05Y', 'TVC:ID10Y']],
                'columns' => ['name', 'close', 'change'],
            ]);
            if (! $res->successful()) {
                return 'gagal: HTTP '.$res->status();
            }
            $n = null;
            foreach ($res->json('data') ?? [] as $row) {
                $kunci = ['TVC:ID05Y' => 'sbn_5y', 'TVC:ID10Y' => 'sbn_10y'][$row['s'] ?? ''] ?? null;
                $v = $row['d'][1] ?? null;
                if (! $kunci || ! is_numeric($v) || $v < Simpanan::TANGAN[$kunci][0] || $v > Simpanan::TANGAN[$kunci][1]) {
                    continue;
                }
                $ada = MacroSeries::where('series_key', $kunci)->whereDate('as_of_date', $hari)->first();
                $punyaSumberLain = $ada && ! str_starts_with((string) $ada->source, 'TradingView');
                $n = (int) $n + (int) (! $punyaSumberLain && Simpanan::simpan($kunci, $hari, (float) $v, 'TradingView EOD', null, null, null, $sore));
            }

            return $n ?? 'gagal: tidak ada angka yang terbaca';
        } catch (\Throwable $e) {
            Log::warning('Sumber makro TradingView gagal: '.$e->getMessage());

            return 'gagal: '.mb_substr($e->getMessage(), 0, 160);
        }
    }
}
