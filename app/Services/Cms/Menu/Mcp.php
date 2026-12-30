<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\McpConnectorController;
use App\Http\Controllers\Api\McpSseController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Sambungan Claude, sebaran PER, dan indeks sektor. Hitungannya tetap di McpConnectorController.
 * Alamat konektor, sandi database, dan letak file di server sengaja tidak pernah dikirim ke browser. Cuma statusnya.
 */
class Mcp extends Modul
{
    public const MENU = 'mcp';

    /** Hitungan indeks memuat semua harga di rentangnya sekaligus, sekitar 1 KB per baris */
    private const MAKS_BARIS = 250000;

    private const SEKTOR = [
        'A' => 'Energi', 'B' => 'Barang Baku', 'C' => 'Perindustrian', 'D' => 'Konsumen Primer', 'E' => 'Konsumen Nonprimer', 'F' => 'Kesehatan', 'G' => 'Keuangan', 'H' => 'Properti & Real Estat', 'I' => 'Teknologi', 'J' => 'Infrastruktur', 'K' => 'Transportasi & Logistik', '*' => 'Seluruh pasar',
    ];

    /** Keterangan singkat buat admin. Alat yang belum ada di sini memakai keterangan dari servernya. */
    private const ALAT = [
        'calculate_stock_pe_valuation' => 'Valuasi PER historis satu emiten dan kisaran wajarnya',
        'get_sector_pe_distribution' => 'Sebaran PER satu sub-industri, mediannya, dan emiten yang merugi',
        'calculate_sector_pe_ratio' => 'PER sektor per hari, total harga dibagi total laba',
        'calculate_sector_index' => 'Indeks sektor, bobot satu saham paling besar 9%',
        'get_stock_eod' => 'Harga harian, volume, dan saham beredar',
        'query_financials' => 'Laporan keuangan dan rasio emiten',
        'list_raw_financial_documents' => 'Daftar file laporan keuangan asli yang diunggah',
        'read_raw_financial_document' => 'Isi file laporan keuangan asli per baris',
        'read_financial_xlsx' => 'Laba bersih langsung dari file Excel laporan BEI',
        'run_safe_select_query' => 'Kueri baca ke database, buat memeriksa data',
        'list_macro_series' => 'Semua seri Data Makro, angka terakhir, sumber, dan umur datanya',
        'get_macro_history' => 'Riwayat satu seri makro dan siapa yang mengisinya',
        'check_macro_values' => 'Memeriksa angka makro sebelum disimpan',
        'save_macro_values' => 'Menyimpan angka makro yang sudah diperiksa',
        'undo_macro_values' => 'Membatalkan satu kiriman angka makro',
        'list_sectors' => 'Daftar kode sektor',
        'update_terminal_sector_data' => 'Menyusun ulang data sektor di Terminal',
    ];

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->has('pe')) {
            return $this->sebaran($request);
        }
        if ($request->has('indeks')) {
            return $this->indeks($request);
        }

        return [
            'web' => Route::has('api.mcp.sse'), 'desktop' => is_file(base_path('scripts/mcp/avenir_mcp_server.py')), 'alat' => $this->alat(), 'data' => $this->bahan(),
            'sektor' => collect(self::SEKTOR)->map(fn ($n, $k) => [$k, $n])->values()->all(),
            'emiten' => DB::table('master_stocks')->orderBy('code')->get(['code', 'name'])->map(fn ($x) => [$x->code, (string) $x->name])->all(),
        ] + ($request->user()?->hasRole('admin') ? ['konektor' => $this->konektor()] : []);
    }

    /** Daftar alat dibaca dari konektornya sendiri, jadi tidak pernah beda dengan yang benar-benar bisa dipakai */
    private function alat(): array
    {
        $isi = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $web = [];
        try {
            $jawab = app(McpSseController::class)->handleMessage(Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $isi), true);
            foreach (json_decode((string) $jawab->getContent(), true)['result']['tools'] ?? [] as $x) {
                $web[$x['name']] = (string) ($x['description'] ?? '');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $file = base_path('scripts/mcp/avenir_mcp_server.py');
        preg_match_all('/^\s*mcp\.tool\(\)\(tool_(\w+)\)/m', is_file($file) ? (string) file_get_contents($file) : '', $m);

        return collect(array_keys($web))->merge($m[1])->unique()->map(fn ($n) => ['id' => $n, 'ket' => self::ALAT[$n] ?? Str::limit($web[$n] ?? 'Belum ada keterangannya', 140), 'web' => isset($web[$n]), 'desktop' => in_array($n, $m[1], true)])->values()->all();
    }

    /** Kelengkapan harga harian. Menghitungnya membaca seluruh tabel, jadi disimpan sebentar. */
    private function bahan(): array
    {
        return Cache::remember('cms.mcp.bahan.'.now()->toDateString(), now()->addMinutes(max(1, (int) config('cms.cache_menit'))), function () {
            $n = DB::table('stock_prices')->selectRaw('count(*) as baris, sum(case when weight_for_index > 0 then 1 else 0 end) as bobot, min(date) as dari, max(date) as sampai')->first();

            return ['baris' => (int) $n->baris, 'bobot' => (int) $n->bobot, 'dari' => $this->data->hari($n->dari), 'sampai' => $this->data->hari($n->sampai)];
        });
    }

    private function sebaran(Request $r): array
    {
        $v = $this->cek($r, ['pe' => ['required', 'string', 'regex:/^[A-Za-z0-9]{2,10}$/'], 'tingkat' => 'required|in:sub,sektor', 'tanggal' => 'nullable|date_format:Y-m-d'], ['pe' => 'Kode emiten', 'tingkat' => 'Pembanding']);

        return $this->hitung(fn () => $this->lama(McpConnectorController::class, 'peDistribution', ['ticker' => $v['pe'], 'level' => $v['tingkat']] + (empty($v['tanggal']) ? [] : ['date' => $v['tanggal']])));
    }

    private function indeks(Request $r): array
    {
        $v = $this->cek($r, ['indeks' => 'required|in:'.implode(',', array_keys(self::SEKTOR)), 'mulai' => 'required|date_format:Y-m-d', 'selesai' => 'required|date_format:Y-m-d|after_or_equal:mulai'], ['indeks' => 'Sektor', 'mulai' => 'Tanggal mulai', 'selesai' => 'Tanggal selesai']);

        return $this->hitung(function () use ($v) {
            $n = DB::table('stock_prices as sp')->whereBetween('sp.date', [$v['mulai'], $v['selesai']])->where('sp.close', '>', 0)->where('sp.last_price', '>', 0)
                ->when($v['indeks'] !== '*', fn ($q) => $q->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')->where(function ($s) use ($v) {
                    $s->where('sp.sector_code', $v['indeks']);
                    foreach (McpConnectorController::SECTOR_MAP[$v['indeks']] as $kata) {
                        $s->orWhere('ms.sector', 'like', "%$kata%");
                    }
                }))->count();
            if ($n > self::MAKS_BARIS) {
                throw new Tolak('Rentangnya terlalu panjang, ada '.number_format($n, 0, ',', '.').' baris harga. Pilih tanggal mulai yang lebih dekat, atau satu sektor saja.');
            }
            if (($kini = ini_parse_quantity((string) ini_get('memory_limit'))) > 0 && $kini < 512 << 20) {
                @ini_set('memory_limit', '512M');
            }

            return $this->lama(McpConnectorController::class, 'calculateSector', ['sector_code' => $v['indeks'], 'start_date' => $v['mulai'], 'end_date' => $v['selesai']]);
        });
    }

    /** Alamat endpoint dan API key MCP khusus role admin. */
    private function konektor(): array
    {
        $utama = (string) (config('services.mcp.secret') ?: env('MCP_SECRET_KEY', ''));
        $news = (string) (config('services.mcp.news_secret') ?: env('MCP_NEWS_SECRET_KEY', ''));
        $artikel = (string) (config('services.mcp.articles_secret') ?: env('MCP_ARTICLES_SECRET_KEY', '') ?: $utama);
        $marketing = (string) (config('services.mcp.marketing_secret') ?: env('MCP_MARKETING_SECRET_KEY', ''));

        return [
            ['id' => 'utama', 'nama' => 'Researchavenir MCP (Utama)', 'url' => url('/api/mcp'), 'key' => $utama, 'ket' => 'Header X-MCP-KEY / Authorization: Bearer, atau masukkan saat otorisasi OAuth.'],
            ['id' => 'news', 'nama' => 'News MCP', 'url' => url('/api/mcp/news/sse'), 'key' => $news, 'ket' => 'Khusus baca, buat, edit, dan terbitkan News.'],
            ['id' => 'articles', 'nama' => 'Articles MCP', 'url' => url('/api/mcp/articles/sse'), 'key' => $artikel, 'ket' => 'Khusus editorial artikel.'],
            ['id' => 'marketing', 'nama' => 'Marketing (Brevo) MCP', 'url' => url('/api/mcp/marketing/sse'), 'key' => $marketing, 'ket' => 'Khusus Email Marketing Brevo (cek kuota, draft, preview, test, jadwal).'],
        ];
    }

    /** Penolakan waktu membaca data dijawab dengan alasannya, sama dengan penolakan di tindakan */
    private function hitung(callable $f): array
    {
        try {
            return $f();
        } catch (Tolak $e) {
            throw new HttpResponseException(response()->json(['pesan' => $e->getMessage()], 422));
        }
    }
}
