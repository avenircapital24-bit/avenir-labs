<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\FinancialRatioUploadController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Financial Ratios: file laporan keuangan dan rasio, kelengkapan kuartal per emiten, dan sync dari Sectors.
 * Semua prosesnya memanggil FinancialRatioUploadController, jadi aturan dan validasinya sama dengan halaman lama.
 */
class Rasio extends Modul
{
    use DataEmiten;

    public const MENU = 'rasio';

    public const AKSI = [
        'rasio.upload' => ['unggah', true, false, true],
        'rasio.retry' => ['ulang', true, false, true],
        'rasio.retryall' => ['ulangSemua', true, false, true],
        'sectors.sync' => ['sync', true, false, true],
        'sectors.batch' => ['syncBelum', true, false, true],
    ];

    /** Nama lama yang artinya sama digabung, seperti saringan di halaman lama */
    private const JENIS = ['idx_xbrl' => 'laporan_keuangan', 'industry_ratios' => 'summary_financial_ratio'];

    private const FILE = 51200;

    /** Sekali jalan paling banyak segini emiten, sama dengan tombol di halaman lama */
    private const SEKALI = 50;

    public function data(Request $request): array
    {
        if ($kode = (string) $request->query('emiten')) {
            return $this->satuEmiten($kode);
        }
        $dasar = fn () => DB::table('financial_ratio_uploads as f')->leftJoin('users as u', 'u.id', '=', 'f.user_id')->select('f.id', 'f.filename', 'f.file_path', 'f.upload_type', 'f.status', 'f.total_records', 'f.log_message', 'f.created_at', 'f.updated_at', 'f.updated_at as waktu', 'u.name');
        $baris = fn ($x) => $this->file($x);
        if ($l = $this->riwayat($dasar(), 'f.updated_at', $request->query('q'), $request->query('sebelum'), ['f.filename', 'f.status', 'f.upload_type'], $baris)) {
            return $l;
        }
        $baru = $dasar()->orderByDesc('f.updated_at')->orderByDesc('f.id')->limit(300)->get();
        $rows = $baru->concat($dasar()->where('f.status', '!=', 'completed')->orderByDesc('f.id')->limit(300)->get())->unique('id');
        $n = DB::table('financial_ratio_uploads')->selectRaw("count(*) as semua, sum(status = 'failed') as gagal, sum(status in ('processing', 'pending')) as jalan, sum(case when status = 'completed' then total_records else 0 end) as baris")->first();
        $emiten = $this->emiten();
        $th = (int) now()->year;

        return [
            'batas' => $baru->count() === 300 ? (string) $baru->last()->waktu : null, 'jumlah' => array_map('intval', (array) $n), 'rows' => $rows->map($baris)->values()->all(),
            'antrean' => config('queue.default') !== 'sync', 'maks' => $this->maks(self::FILE, 0), 'jml' => self::KUARTAL,
            'periode' => array_map(fn ($i) => ($i % 4 + 1).'Q'.(22 + intdiv($i, 4)), range(0, self::KUARTAL - 1)), 'dua' => array_map(fn ($i) => ($i % 4 + 1).'Q'.substr((string) ($th - 1 + intdiv($i, 4)), -2), range(0, 7)),
            'laporan' => $emiten['laporan'], 'punya' => $emiten['punya'], 'belum' => $emiten['belum'], 'sekali' => self::SEKALI, 'token' => $this->kredit(), 'kunciSectors' => $this->kunciSectors(),
            'emiten' => array_map(fn ($x) => Arr::except($x, ['eod', 'eodAkhir', 'ksei']), $emiten['rows']),
        ];
    }

    private function file(object $x): array
    {
        return [
            'id' => (string) $x->id, 'file' => (string) $x->filename, 'jenis' => self::JENIS[$x->upload_type] ?? (string) $x->upload_type, 'st' => (string) $x->status, 'baris' => (int) $x->total_records, 'log' => $this->galat($x->log_message, 2000),
            'oleh' => (string) ($x->name ?: '-'), 'day' => $this->hari($w = $x->updated_at ?: $x->created_at), 'jam' => DasborData::pukul($w), 'awal' => $this->hari($x->created_at), 'umur' => $this->umur($x->updated_at), 'ada' => filled($x->file_path),
        ];
    }

    public function unggah(Request $r): void
    {
        $v = $this->cek($r, ['jenis' => 'required|in:auto,laporan_keuangan,summary_financial_ratio'], ['jenis' => 'Tipe data']);
        $files = array_values(Arr::wrap($r->file('files')));
        if (! $files) {
            throw new Tolak('Pilih filenya dulu.');
        }
        $this->lama(FinancialRatioUploadController::class, 'store', ['upload_type' => $v['jenis']], [], ['files' => $files]);
        $this->laporkan(DB::table('financial_ratio_uploads')->whereIn('filename', array_map(fn ($f) => $f->getClientOriginalName(), $files))->get());
    }

    public function ulang(Request $r): void
    {
        $id = (int) $r->input('id');
        if (! DB::table('financial_ratio_uploads')->where('id', $id)->exists()) {
            throw new Tolak('Filenya sudah nggak ada di riwayat.');
        }
        $this->lama(FinancialRatioUploadController::class, 'retry', [], ['id' => $id]);
        $this->laporkan(DB::table('financial_ratio_uploads')->where('id', $id)->get());
    }

    public function ulangSemua(): void
    {
        $ids = DB::table('financial_ratio_uploads')->where('status', 'failed')->pluck('id');
        if ($ids->isEmpty()) {
            throw new Tolak('Sudah nggak ada file yang gagal. Muat ulang data dulu.');
        }
        $this->lama(FinancialRatioUploadController::class, 'retryAllFailed');
        $this->laporkan(DB::table('financial_ratio_uploads')->whereIn('id', $ids)->get());
    }

    private function laporkan($rows): void
    {
        $this->lupakan();
        $this->sasaran = $rows->map(fn ($x) => 'file #'.$x->id.' '.$x->status)->all();
        $n = $rows->countBy('status');
        $gagal = $rows->where('status', 'failed');
        $kosong = $rows->where('status', 'completed')->where('total_records', 0)->count();
        $this->balasan = ['gagal' => $gagal->count(), 'pesan' => implode(', ', array_filter([
            ($n['completed'] ?? 0) ? $n['completed'].' file selesai'.($kosong ? ", tapi $kosong nggak punya baris yang masuk" : '') : '', ($n['processing'] ?? 0) ? $n['processing'].' file masih diproses' : '',
            $gagal->count() ? $gagal->count().' file gagal: '.$this->galat($gagal->first()->log_message ?: 'nggak ada keterangannya', 160) : '',
        ])) ?: 'Nggak ada file yang diproses'];
    }

    /* ---------- Sync dari Sectors, memakai kuota berbayar ---------- */

    private function perluKunci(): void
    {
        if (! $this->kunciSectors()) {
            throw new Tolak('Kunci API Sectors belum diisi di server, jadi nggak ada yang bisa diambil.');
        }
    }

    public function sync(Request $r): void
    {
        $v = $this->cek($r, ['kode' => 'required|string|max:10|exists:master_stocks,code'], ['kode' => 'Kode emiten']);
        $this->perluKunci();
        $this->sasaran[] = $v['kode'];
        $this->lama(FinancialRatioUploadController::class, 'syncSectorsEmiten', ['type' => 'single', 'ticker' => $v['kode']]);
        $this->lupakan();
        $this->balasan['pesan'] = "Laporan {$v['kode']} diperbarui dari Sectors";
    }

    public function syncBelum(): void
    {
        $this->perluKunci();
        $ada = fn () => DB::table('emiten_financials')->distinct()->count('kode');
        $awal = $ada();
        $this->lama(FinancialRatioUploadController::class, 'syncSectorsEmiten', ['type' => 'batch_missing', 'limit' => self::SEKALI]);
        $this->lupakan();
        $n = $ada() - $awal;
        $this->sasaran[] = "$n emiten baru";
        $this->balasan = $n ? ['pesan' => "$n emiten sekarang punya laporan keuangan"] : ['gagal' => 1, 'pesan' => 'Sync selesai, tapi nggak ada laporan yang masuk. Cek kuota Sectors, atau emitennya memang nggak ada di sana'];
    }
}
