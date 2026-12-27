<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\OwnershipController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\Ownership\LbreCompletenessMatrix;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Ownership Intel: unggahan data kepemilikan KSEI dan IDX, daftar snapshot, dan catatan pengendali akhir yang diisi manual.
 * Yang mengubah data tetap lewat OwnershipController.
 */
class Ownership extends Modul
{
    public const MENU = 'ownership';

    public const AKSI = [
        'ownership.upload' => ['unggah', true, false, true],
        'snap.delete' => ['hapusSnapshot', true, false],
        'ubo.create' => ['buatCatatan', true, true],
        'ubo.update' => ['ubahCatatan', true, true],
        'ubo.berkas' => ['simpanBerkas', true, false],
        'ubo.delete' => ['hapusCatatan', true, false],
        'ubo.import' => ['impor', true, true],
    ];

    private const BANYAK = 200;

    private const TABEL = 'ownership_manual_inputs';

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($id = (int) $request->query('snap')) {
            $x = DB::table('ownership_snapshots')->where('id', $id)->first(['id']) ?? abort(404);

            return collect(['relasi' => 'ownership_edges', 'perubahan' => 'ownership_changes', 'audit' => 'ownership_audits'])->map(fn ($t) => DB::table($t)->where('snapshot_id', $x->id)->count())->all();
        }

        $q = DB::table('ownership_snapshots')->orderByDesc('period_date')->orderByDesc('id');
        $cari = trim((string) $request->query('q'));
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';

            return ['rows' => $q->where(fn ($q) => $q->where('files_summary', 'like', $pola)->orWhere('period_date', 'like', $pola))->limit(200)->get()->map(fn ($x) => $this->snapshot($x))->all()];
        }
        $sebelum = preg_match('/^(\d{4}-\d\d-\d\d)\.(\d+)$/', (string) $request->query('sebelum'), $m) ? $m : null;
        if ($sebelum) {
            $q->where(fn ($q) => $q->whereDate('period_date', '<', $m[1])->orWhere(fn ($q) => $q->whereDate('period_date', $m[1])->where('id', '<', (int) $m[2])));
        }
        $rows = $q->limit(self::BANYAK + 1)->get();
        $batas = null;
        if ($rows->count() > self::BANYAK) {
            $rows->pop();
            $batas = substr((string) $rows->last()->period_date, 0, 10).'.'.$rows->last()->id;
        }
        $hasil = ['rows' => $rows->map(fn ($x) => $this->snapshot($x))->all(), 'batas' => $batas];
        if ($sebelum) {
            return $hasil;
        }

        return $hasil + [
            'jumlah' => DB::table('ownership_snapshots')->count(),
            /* Satu baris per emiten, jadi aman dikirim semua. Cadangan JSON-nya dibuat dari sini. */
            'ubo' => DB::table(self::TABEL)->orderByDesc('updated_at')->get()->map(fn ($x) => $this->catatan($x))->all(),
            'matriks' => $this->matriksLbre(),
        ];
    }

    private function matriksLbre(): array
    {
        $lbrePath = Storage::disk('public')->path('ownership_data/lbre_data.json');
        $decoded = is_file($lbrePath) ? json_decode((string) @file_get_contents($lbrePath), true) : null;
        $matrix = LbreCompletenessMatrix::fromReports(is_array($decoded) ? $decoded : []);
        $emiten = DB::table('master_stocks')
            ->whereNotNull('code')
            ->where('code', 'not like', '^%')
            ->where('code', '!=', 'IHSG')
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(fn ($r) => ['kode' => strtoupper(trim((string) $r->code)), 'nama' => (string) ($r->name ?: $r->code)])
            ->values()
            ->all();

        return [
            'years' => $matrix['years'] ?: [now()->format('Y')],
            'months' => $matrix['months'] ?: [],
            'emiten' => $emiten,
        ];
    }

    private function snapshot(object $x): array
    {
        $file = (string) $x->files_summary;
        $tipe = (string) $x->snapshot_type;
        $daftar = array_values(array_filter(array_map('trim', explode(',', $file))));

        return [
            'id' => (string) $x->id, 'day' => $this->data->hari($x->period_date), 'tipe' => $tipe ?: 'Harian (≥5%)', 'jenis' => self::jenis($tipe, $file),
            'file' => $daftar, 'unggah' => $this->data->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at), 'siap' => (bool) $x->file_path,
        ];
    }

    /** Satu snapshot bisa masuk beberapa jenis, misalnya unggahan gabungan yang juga berisi file 1%. Aturannya sama dengan saringan di halaman lama. */
    private static function jenis(string $tipe, string $file): array
    {
        $j = [];
        if ($tipe === 'Bulanan (1%)' || str_contains($file, '1%:') || stripos($file, 'satu-persen') !== false) {
            $j[] = 'satu';
        }
        if (in_array($tipe, ['Registrasi', 'Laporan Registrasi']) || preg_match('/registrasi|LBRE|d5cd4b194a|Perubahan.Struktur/i', $file)) {
            $j[] = 'registrasi';
        }
        $j[] = ['Harian (≥5%)' => 'harian', 'Bulanan' => 'bulanan', 'Laporan IDX (PDF)' => 'pdf', 'Kombinasi' => 'kombinasi'][$tipe] ?? '';

        return array_values(array_filter($j));
    }

    private function catatan(object $x): array
    {
        $berkas = fn ($p) => $p ? '/storage/'.ltrim((string) $p, '/') : '';

        return [
            'id' => (string) $x->id, 'kode' => (string) $x->ticker, 'ubo' => (string) $x->ubo, 'persen' => $x->ubo_pct === null ? null : (float) $x->ubo_pct, 'grup' => (string) $x->group_override,
            'sumber' => (string) $x->ubo_source, 'catatan' => (string) $x->note, 'bagan' => $berkas($x->ubo_image_path), 'pemegang' => $berkas($x->shareholder_image_path), 'pdf' => $berkas($x->pdf_path), 'pdfNama' => (string) $x->pdf_name,
            'day' => $this->data->hari($x->updated_at), 'waktu' => $x->updated_at ? Carbon::parse($x->updated_at)->toJSON() : null,
        ];
    }

    /* ---------- Snapshot ---------- */

    public function unggah(Request $r): void
    {
        $excel = 'file|extensions:xlsx,xls,csv|max:102400';
        $v = $this->cek($r, ['jenis' => 'required|in:harian,bulanan,pdf', 'tanggal' => 'nullable|date_format:Y-m-d', 'satu' => $excel, 'klasifikasi' => $excel, 'tipe' => $excel], ['jenis' => 'Jenis datanya']);
        $file = array_values(Arr::wrap($r->file('file')));
        $files = [];
        if ($v['jenis'] === 'bulanan') {
            $files = array_filter(['file_monthly_1pct' => $r->file('satu'), 'file_monthly_classification' => $r->file('klasifikasi'), 'file_monthly_type' => $r->file('tipe')]);
        } elseif ($file) {
            [$maks, $aturan] = $v['jenis'] === 'pdf' ? [20, 'required|file|extensions:pdf|max:20480'] : [10, 'required|'.$excel];
            if (count($file) > $maks) {
                throw new Tolak("Paling banyak $maks file sekali unggah.");
            }
            validator(['f' => $file], ['f.*' => $aturan], ['f.*.extensions' => $v['jenis'] === 'pdf' ? 'Filenya harus PDF.' : 'Filenya harus Excel atau CSV.', 'f.*.max' => 'Ada file yang terlalu besar.', 'f.*' => 'Ada file yang rusak atau gagal terkirim.'])->validate();
            $files = [$v['jenis'] === 'pdf' ? 'files_idx_pdf' : 'files_daily_5pct' => $file];
        }
        if (! $files) {
            throw new Tolak('Pilih filenya dulu.');
        }
        $this->balasan = ['hasil' => $this->lama(OwnershipController::class, 'upload', array_filter(['date_current' => $v['tanggal'] ?? null]), [], $files)['pesan']];
        $this->sasaran[] = $v['jenis'].', '.count(Arr::flatten($files)).' file';
    }

    public function hapusSnapshot(Request $r): void
    {
        foreach ($this->cek($r, ['ids' => 'required|array|max:50', 'ids.*' => 'integer'])['ids'] as $id) {
            $this->lama(OwnershipController::class, 'destroy', [], ['id' => (int) $id], [], 'DELETE');
            $this->sasaran[] = 'snapshot #'.(int) $id;
        }
    }

    /* ---------- Catatan pengendali akhir ---------- */

    private function isian(Request $r): array
    {
        return $this->cek($r, ['ubo' => 'nullable|string|max:255', 'persen' => 'nullable|numeric|min:0|max:100', 'grup' => 'nullable|string|max:255', 'sumber' => 'nullable|string', 'catatan' => 'nullable|string'], ['ubo' => 'Pengendali akhir', 'persen' => 'Porsi', 'grup' => 'Grup']);
    }

    /** Alur lama menimpa catatan yang kodenya sama tanpa bertanya, jadi yang baru ditolak kalau kodenya sudah ada */
    private function kodeBaru(Request $r): string
    {
        $kode = strtoupper(trim($this->cek($r, ['kode' => 'required|string|max:20'], ['kode' => 'Kode emiten'])['kode']));
        if ($kode === '' || DB::table(self::TABEL)->where('ticker', $kode)->exists()) {
            throw new Tolak($kode === '' ? 'Kode emitennya belum diisi.' : "$kode sudah punya catatan. Ubah yang itu saja.");
        }

        return $kode;
    }

    private function kodeLama(int $id): string
    {
        return (string) (DB::table(self::TABEL)->where('id', $id)->lockForUpdate()->value('ticker') ?? throw new Tolak('Catatannya sudah nggak ada. Muat ulang data buat lihat yang terbaru.'));
    }

    private function simpan(string $kode, array $v, array $files = []): void
    {
        $this->sasaran[] = $kode;
        $this->lama(OwnershipController::class, 'storeManualInput', ['ticker' => $kode, 'ubo' => $v['ubo'] ?? null, 'ubo_pct' => $v['persen'] ?? null, 'group_override' => $v['grup'] ?? null, 'ubo_source' => $v['sumber'] ?? null, 'note' => $v['catatan'] ?? null], [], $files);
        $this->balasan = ['row' => $this->catatan(DB::table(self::TABEL)->where('ticker', $kode)->first())];
    }

    public function buatCatatan(Request $r): void
    {
        [$v, $kode] = [$this->isian($r), $this->kodeBaru($r)];
        $this->rekam->baris(self::TABEL, ['ticker' => $kode], fn () => $this->simpan($kode, $v));
    }

    public function ubahCatatan(Request $r): void
    {
        [$v, $kode] = [$this->isian($r), $this->kodeLama((int) $this->cek($r, ['id' => 'required|integer'])['id'])];
        $this->rekam->baris(self::TABEL, ['ticker' => $kode], fn () => $this->simpan($kode, $v));
    }

    /** Catatan yang membawa file. File lamanya langsung dihapus dari server, jadi tidak bisa dibatalkan. */
    public function simpanBerkas(Request $r): void
    {
        $v = $this->isian($r) + $this->cek($r, ['id' => 'nullable|integer', 'bagan' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240', 'pdf' => 'nullable|file|mimes:pdf|max:20480'], ['bagan' => 'Gambar bagan', 'pdf' => 'PDF']);
        $kode = empty($v['id']) ? $this->kodeBaru($r) : $this->kodeLama((int) $v['id']);
        $this->simpan($kode, $v, array_filter(['ubo_image' => $r->file('bagan'), 'pdf_file' => $r->file('pdf')]));
    }

    public function hapusCatatan(Request $r): void
    {
        foreach ($this->cek($r, ['ids' => 'required|array|max:50', 'ids.*' => 'integer'])['ids'] as $id) {
            $this->sasaran[] = $this->kodeLama((int) $id);
            $this->lama(OwnershipController::class, 'deleteManualInput', [], ['id' => (int) $id], [], 'DELETE');
        }
    }

    /** Isi tiap kode dicatat dulu sebelum ditimpa, jadi satu impor bisa dibatalkan sekaligus */
    public function impor(Request $r): void
    {
        $this->cek($r, ['file' => 'required|file|mimes:json,txt|max:5120'], ['file' => 'File']);
        $isi = json_decode((string) file_get_contents($r->file('file')->getRealPath()), true);
        if (! is_array($isi) || ! $isi || count($isi) > 2000 || array_filter($isi, fn ($x) => ! is_array($x))) {
            throw new Tolak('Isi filenya bukan cadangan catatan pengendali akhir.');
        }
        $jalan = fn () => $this->lama(OwnershipController::class, 'importManualInputs', [], [], ['json_file' => $r->file('file')]);
        $kode = [];
        foreach ($isi as $k => $x) {
            /* Cara membaca kodenya sama dengan importManualInputs */
            $kode[] = strtoupper(trim((string) (is_string($k) && str_starts_with($k, 'E:') ? substr($k, 2) : ($x['ticker'] ?? $k))));
        }
        foreach (array_unique(array_filter($kode)) as $t) {
            $dalam = $jalan;
            $jalan = fn () => $this->rekam->baris(self::TABEL, ['ticker' => $t], $dalam);
        }
        $this->balasan = ['hasil' => $jalan()['pesan'], 'ubo' => DB::table(self::TABEL)->orderByDesc('updated_at')->get()->map(fn ($x) => $this->catatan($x))->all()];
    }
}
