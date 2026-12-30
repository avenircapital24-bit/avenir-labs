<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\EodUploadController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * EOD Uploads: file Stock Summary, broker summary dari Invezgo, file KSEI, dan data yang sudah tersimpan per emiten.
 * Semua prosesnya memanggil EodUploadController, jadi aturan dan validasinya sama dengan halaman lama.
 */
class Eod extends Modul
{
    use DataEmiten;

    public const MENU = 'eod';

    public const AKSI = [
        'eod.upload' => ['unggah', true, false, true],
        'eod.reprocess' => ['ulang', true, false, true],
        'eod.update' => ['ubah', true, true],
        'eod.delete' => ['hapus', true, false],
        'eod.ksei' => ['ksei', true, false, true],
        'eod.terminal' => ['terminal', true, false, true],
        'eod.watchlist' => ['watchlist', true, false, true],
        'broker.sync' => ['brokerAmbil', true, false, true],
        'broker.upload' => ['brokerUnggah', true, false, true],
        'broker.delete' => ['brokerHapus', true, false, true],
    ];

    /** Batas token Invezgo sebulan dan arti lengkap setahun, sama dengan EodUploadController */
    private const KUOTA = 30000;

    private const SETAHUN = 200;

    private const FILE = 10240;

    public function data(Request $request): array
    {
        if ($kode = (string) $request->query('emiten')) {
            return $this->satuEmiten($kode);
        }
        if ($kode = (string) $request->query('broker')) {
            return $request->query('tanggal') ? $this->brokerHari($kode, (string) $request->query('tanggal')) : $this->brokerEmiten($kode);
        }
        if ($request->boolean('perkiraan')) {
            return $this->perkiraan($request);
        }

        $dasar = fn () => DB::table('eod_uploads as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->select('e.id', 'e.user_id', 'e.filename', 'e.file_path', 'e.trading_date', 'e.status', 'e.processed_rows', 'e.error_message', 'e.created_at', 'e.updated_at', 'e.created_at as waktu', 'u.name');
        $baris = fn ($x) => $this->file($x, $request->user());
        if ($l = $this->riwayat($dasar(), 'e.created_at', $request->query('q'), $request->query('sebelum'), ['e.filename', 'e.status', 'e.trading_date'], $baris)) {
            return $l;
        }
        $baru = $dasar()->orderByDesc('e.created_at')->orderByDesc('e.id')->limit(300)->get();
        $rows = $baru->concat($dasar()->where('e.status', '!=', 'completed')->orderByDesc('e.id')->limit(200)->get())->unique('id');
        $n = DB::table('eod_uploads')->selectRaw("count(*) as semua, sum(status = 'failed' or (status = 'completed' and processed_rows = 0)) as gagal, sum(status = 'completed' and processed_rows > 0) as beres, sum(status in ('processing', 'pending')) as jalan")->first();
        $emiten = $this->emiten();
        $broker = $this->broker();
        $snap = DB::table('ownership_snapshots')->whereNotNull('file_path')->orderByDesc('id')->first(['period_date', 'created_at']);

        return [
            'batas' => $baru->count() === 300 ? (string) $baru->last()->waktu : null, 'jumlah' => array_map('intval', (array) $n), 'rows' => $rows->map($baris)->values()->all(),
            'antrean' => config('queue.default') !== 'sync', 'maks' => $this->maks(self::FILE, 20),
            'harga' => $this->hari($emiten['harga']), 'belum' => $emiten['belum'], 'snap' => $this->hari($snap?->period_date ?? $snap?->created_at), 'token' => $this->kredit(), 'kunciSectors' => $this->kunciSectors(),
            'emiten' => array_map(fn ($x) => Arr::except($x, ['ada', 'dua']) + ($broker['emiten'][strtoupper($x['kode'])] ?? ['hari' => 0, 'bb' => 0, 'dari' => null, 'sampai' => null]), $emiten['rows']),
            'pasar' => $broker['pasar'], 'invezgo' => $this->invezgo(),
        ];
    }

    private function file(object $x, $user): array
    {
        return [
            'id' => (string) $x->id, 'file' => (string) $x->filename, 'bursa' => $this->hari($x->trading_date), 'st' => (string) $x->status, 'baris' => (int) $x->processed_rows, 'galat' => $this->galat($x->error_message),
            'oleh' => (string) ($x->name ?: '-'), 'day' => $this->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at), 'umur' => $this->umur($x->updated_at), 'ada' => filled($x->file_path), 'boleh' => $user->hasRole('admin') || $x->user_id === $user->id,
        ];
    }

    private function broker(): array
    {
        return $this->simpan('broker', function () {
            $pasar = [];
            foreach (DB::table('broker_summaries')->selectRaw('market, count(*) as n')->groupBy('market')->get() as $x) {
                $m = trim((string) $x->market) ?: 'RG';
                $pasar[$m] = ($pasar[$m] ?? 0) + $x->n;
            }

            return ['pasar' => (object) $pasar, 'emiten' => DB::table('broker_summaries')->selectRaw('kode, count(distinct date) as hari, count(*) as bb, min(date) as dari, max(date) as sampai')->groupBy('kode')->get()
                ->mapWithKeys(fn ($x) => [strtoupper($x->kode) => ['hari' => (int) $x->hari, 'bb' => (int) $x->bb, 'dari' => $this->hari($x->dari), 'sampai' => $this->hari($x->sampai)]])->all()];
        });
    }

    /** Pemakaian bulan ini dari catatan pemakaian. Kalau catatannya kosong, dihitung dari data yang masuk, seperti di halaman lama. */
    private function invezgo(): array
    {
        $log = fn () => DB::table('api_sync_logs')->where('provider', 'invezgo');
        $pakai = (int) $log()->where('created_at', '>=', now()->startOfMonth())->sum('credits_used');
        $kira = $pakai === 0;
        if ($kira) {
            $pakai = DB::query()->fromSub(DB::table('broker_summaries')->whereBetween('date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->select('kode', 'date')->distinct(), 'b')->count();
        }
        /* Ringkasan di akhir tiap sync selalu tercatat berhasil walau semua permintaannya ditolak, jadi nggak dipakai */
        $akhir = $log()->where('endpoint', 'not like', '%/batch')->orderByDesc('id')->first(['status', 'created_at']);

        return ['kunci' => \App\Services\KunciApi::nilai('invezgo') !== '', 'pakai' => $pakai, 'kira' => $kira, 'sisa' => max(0, self::KUOTA - $pakai), 'batas' => self::KUOTA, 'status' => (string) $akhir?->status, 'day' => $this->hari($akhir?->created_at), 'jam' => DasborData::pukul($akhir?->created_at)];
    }

    /* ---------- Rincian yang diambil waktu dibuka ---------- */

    private function brokerEmiten(string $kode): array
    {
        abort_unless(DB::table('master_stocks')->where('code', strtoupper(trim($kode)))->exists(), 404);
        $d = $this->lama(EodUploadController::class, 'brokerEmitenDetail', [], ['code' => $kode], [], 'GET');

        return [
            'kode' => $d['emiten']['code'], 'nama' => $d['emiten']['name'], 'sektor' => $d['emiten']['sector'], 'sub' => $d['emiten']['sub_industry'], 'hari' => (int) $d['stats']['trading_days'], 'baris' => (int) $d['stats']['total_rows'], 'dari' => $this->hari($d['stats']['min_date']), 'sampai' => $this->hari($d['stats']['max_date']), 'beli' => (float) $d['stats']['total_buy_val'],
            'rows' => array_map(fn ($x) => ['tgl' => substr((string) $x['date'], 0, 10), 'day' => $this->hari($x['date']), 'broker' => (int) $x['total_brokers'], 'beli' => (float) $x['total_buy_val'], 'jual' => (float) $x['total_sell_val'], 'lot' => (float) $x['total_buy_lot']], $d['history']),
        ];
    }

    private function brokerHari(string $kode, string $tanggal): array
    {
        abort_unless(preg_match('/^\d{4}-\d\d-\d\d$/', $tanggal), 404);
        $d = $this->lama(EodUploadController::class, 'brokerSummaryDetail', [], ['code' => $kode, 'date' => $tanggal], [], 'GET');

        return ['kode' => $d['kode'], 'nama' => $d['name'], 'sektor' => $d['sector'], 'day' => $this->hari($tanggal), 'beli' => $d['buyers'], 'jual' => $d['sellers']];
    }

    /** @return array{kode: string, dari: string, sampai: string, pasar: string, ulang: bool} */
    private function rentang(Request $r): array
    {
        $v = $this->cek($r, ['kode' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]{4,5}(,[A-Za-z0-9]{4,5})?$/'], 'dari' => 'required|date_format:Y-m-d', 'sampai' => 'required|date_format:Y-m-d', 'pasar' => 'required|in:RG,NG,TN', 'ulang' => 'nullable|boolean'], ['kode' => 'Kode emiten', 'dari' => 'Tanggal mulai', 'sampai' => 'Tanggal akhir', 'pasar' => 'Pasar']);
        if ($v['dari'] > $v['sampai'] || $v['sampai'] > now()->toDateString()) {
            throw new Tolak($v['dari'] > $v['sampai'] ? 'Tanggal mulai harus sebelum tanggal akhir.' : 'Tanggal akhirnya belum lewat.');
        }

        return ['kode' => strtoupper((string) ($v['kode'] ?? '')), 'ulang' => $r->boolean('ulang')] + $v;
    }

    private function hitung(array $v): array
    {
        return $this->lama(EodUploadController::class, 'estimateBrokerTokens', ['ticker' => $v['kode'], 'start' => $v['dari'], 'end' => $v['sampai'], 'market' => $v['pasar'], 'fresh' => $v['ulang']]);
    }

    private function perkiraan(Request $r): array
    {
        try {
            $d = $this->hitung($this->rentang($r));
        } catch (Tolak|ValidationException $e) {
            throw new HttpResponseException(response()->json(['pesan' => $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage()], 422));
        }

        return ['target' => (int) $d['total_tasks'], 'kosong' => (int) $d['missing_tasks'], 'biaya' => (int) $d['cost_per_task'], 'token' => (int) $d['total_token_cost'], 'sisa' => (int) $d['token_remaining']];
    }

    /* ---------- Stock Summary ---------- */

    private function catatan($user, string $id): object
    {
        $x = DB::table('eod_uploads')->where('id', (int) $id)->first() ?: throw new Tolak('Filenya sudah nggak ada di riwayat.');
        abort_unless($user->hasRole('admin') || $x->user_id === $user->id, 403);
        $this->sasaran[] = 'file #'.$x->id;

        return $x;
    }

    /** Dikirim satu per satu ke alur lama. Kalau satu file gagal di tengah jalan, sisanya tetap diproses dan status tiap file dibaca dari catatannya. */
    public function unggah(Request $r): void
    {
        $files = array_values(Arr::wrap($r->file('files')));
        Validator::make(['files' => $files], ['files' => 'required|array|max:20', 'files.*' => 'required|mimes:xlsx,xls,csv|max:'.self::FILE], ['files.required' => 'Pilih filenya dulu.', 'files.max' => 'Paling banyak 20 file sekali unggah.', 'files.*.mimes' => 'Filenya harus .xlsx, .xls, atau .csv.', 'files.*.max' => 'Ada file yang lebih besar dari 10 MB.', 'files.*.uploaded' => 'Ada file yang lebih besar dari batas server.'])->validate();
        foreach ($files as $f) {
            $nama = $f->getClientOriginalName();
            if (! preg_match('/\d{8}/', $nama, $m) || ! checkdate((int) substr($m[0], 4, 2), (int) substr($m[0], 6, 2), (int) substr($m[0], 0, 4))) {
                throw new Tolak("Nama file $nama nggak memuat tanggal yang benar, misalnya 20261222. Belum ada yang diunggah.");
            }
        }
        $awal = (int) DB::table('eod_uploads')->max('id');
        foreach ($files as $f) {
            $this->jalankan(fn () => $this->lama(EodUploadController::class, 'store', [], [], ['files' => [$f]]));
        }
        $this->laporkan(DB::table('eod_uploads')->where('id', '>', $awal)->where('user_id', $r->user()->id)->orderBy('id')->get());
    }

    public function ulang(Request $r): void
    {
        $x = $this->catatan($r->user(), (string) $r->input('id'));
        $this->jalankan(fn () => $this->lama(EodUploadController::class, 'reprocess', [], ['id' => $x->id]));
        $this->laporkan(DB::table('eod_uploads')->where('id', $x->id)->get());
    }

    /** File yang isinya nggak terbaca sudah ditandai gagal di catatannya oleh alur lama, jadi galatnya cukup dicatat di log server */
    private function jalankan(callable $f): void
    {
        try {
            $f();
        } catch (Tolak|HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function laporkan($rows): void
    {
        $this->lupakan();
        $this->sasaran = $rows->map(fn ($x) => 'file #'.$x->id.' '.$x->status)->all();
        $gagal = $rows->filter(fn ($x) => $x->status === 'failed' || ($x->status === 'completed' && ! $x->processed_rows));
        $beres = $rows->where('status', 'completed')->count() - $gagal->where('status', 'completed')->count();
        $jalan = $rows->count() - $gagal->count() - $beres;
        $this->balasan = ['gagal' => $gagal->count(), 'pesan' => implode(', ', array_filter([$beres ? "$beres file berhasil" : '', $jalan ? "$jalan file masih diproses" : '', $gagal->count() ? $gagal->count().' file gagal: '.$this->galat($gagal->first()->error_message ?: 'nggak ada baris yang masuk', 160) : ''])) ?: 'Nggak ada file yang diproses'];
    }

    public function ubah(Request $r): void
    {
        $v = $this->cek($r, ['tanggal' => 'required|date_format:Y-m-d', 'status' => 'required|in:pending,processing,completed,failed'], ['tanggal' => 'Tanggal bursa', 'status' => 'Status']);
        $x = $this->catatan($r->user(), (string) $r->input('id'));
        $this->rekam->baris('eod_uploads', ['id' => $x->id], fn () => $this->lama(EodUploadController::class, 'update', ['trading_date' => $v['tanggal'], 'status' => $v['status']], ['id' => $x->id], [], 'PUT'));
    }

    public function hapus(Request $r): void
    {
        $ids = array_map('intval', $this->cek($r, ['ids' => 'required|array|max:200', 'ids.*' => 'integer'])['ids']);
        foreach ($ids as $id) {
            $this->catatan($r->user(), (string) $id);
        }
        $this->lama(EodUploadController::class, 'bulkDestroy', ['ids' => $ids], [], [], 'DELETE');
    }

    /* ---------- KSEI dan proses lanjutan ---------- */

    public function ksei(Request $r): void
    {
        $v = $this->cek($r, ['file' => 'required|file', 'tanggal' => 'nullable|date_format:Y-m-d'], ['file' => 'File KSEI', 'tanggal' => 'Tanggal periode']);
        $awal = (int) DB::table('ownership_snapshots')->max('id');
        $this->lama(EodUploadController::class, 'uploadKseiFile', ['period_date' => $v['tanggal'] ?? null], [], ['ksei_file' => $r->file('file')]);
        $s = DB::table('ownership_snapshots')->where('id', '>', $awal)->orderByDesc('id')->first();
        $this->sasaran[] = 'snapshot #'.$s?->id;
        $this->lupakan();
        $this->balasan = $s?->file_path || config('queue.default') !== 'sync' ? ['pesan' => $s?->file_path ? 'File KSEI selesai diproses' : 'File KSEI diterima, sedang diproses di belakang'] : ['gagal' => 1, 'pesan' => 'File KSEI tersimpan, tapi isinya belum berhasil dibaca. Cek formatnya, atau lihat log server'];
    }

    public function terminal(Request $r): void
    {
        $this->balasan['pesan'] = 'Data Terminal selesai dibangun ulang, Technical Labs masuk antrean';
        $this->lama(EodUploadController::class, 'rebuildTerminalDataset');
    }

    public function watchlist(): void
    {
        $this->balasan['pesan'] = 'Technical Labs masuk antrean hitung ulang';
        $this->lama(EodUploadController::class, 'recalculateWatchlist');
    }

    /* ---------- Broker summary ---------- */

    /**
     * Satu emiten ditunggu sampai selesai, semua emiten berjalan di belakang, sama dengan halaman lama.
     * Alur lama bisa melapor berhasil walau Invezgo menolak, jadi hasilnya dihitung dari baris yang benar-benar masuk.
     */
    public function brokerAmbil(Request $r): void
    {
        $v = $this->rentang($r);
        if (\App\Services\KunciApi::nilai('invezgo') === '') {
            throw new Tolak('Kunci API Invezgo belum diisi di Web Settings, Kunci API, jadi nggak ada yang bisa diambil.');
        }
        $isi = ['ticker' => $v['kode'], 'start' => $v['dari'], 'end' => $v['sampai'], 'market' => $v['pasar'], 'fresh' => $v['ulang']];
        $this->sasaran = [$v['kode'] ?: 'semua emiten', $v['dari'].' sampai '.$v['sampai'], $v['pasar']];
        if (! $v['kode']) {
            $this->lama(EodUploadController::class, 'syncBrokerFromApi', $isi);
            $this->lupakan();
            $this->balasan['pesan'] = 'Pengambilan data broker semua emiten berjalan di belakang. Hasilnya muncul bertahap di daftar ini';

            return;
        }
        $perlu = (int) $this->hitung($v)['missing_tasks'];
        if (! $perlu) {
            throw new Tolak("Data broker {$v['kode']} di rentang itu sudah lengkap, jadi nggak ada yang perlu diambil.");
        }
        $mulai = Carbon::now()->startOfSecond();
        $log = (int) DB::table('api_sync_logs')->max('id');
        $gagal = '';
        try {
            $this->lama(EodUploadController::class, 'syncBrokerFromApi', $isi);
        } catch (Tolak $e) {
            $gagal = $e->getMessage();
        }
        $masuk = DB::table('broker_summaries')->whereIn('kode', explode(',', $v['kode']))->whereBetween('date', [$v['dari'], $v['sampai']])->where('market', $v['pasar'])->where('updated_at', '>=', $mulai)->selectRaw('count(*) as n, count(distinct date) as hari')->first();
        $catatan = fn () => DB::table('api_sync_logs')->where('id', '>', $log)->where('provider', 'invezgo');
        $token = (int) $catatan()->sum('credits_used');
        /* Dilihat dari jawaban Invezgo, bukan cuma waktu ubah barisnya, karena tarikan sebelumnya bisa jatuh di detik yang sama */
        $diterima = $catatan()->where('endpoint', 'not like', '%/batch')->where('status', 'success')->exists();
        $this->lupakan();
        if ($diterima && $masuk->n) {
            $this->balasan['pesan'] = "{$masuk->n} baris broker {$v['kode']} masuk buat {$masuk->hari} hari bursa, memakai $token token".($gagal ? '. Penutupnya gagal di server, jadi tampilan di Terminal bisa telat berubah' : '');

            return;
        }
        $ditolak = $catatan()->whereIn('status', ['unauthorized', 'rate_limited', 'error'])->exists();
        $this->balasan = ['gagal' => 1, 'pesan' => ($token && ! $ditolak ? "Invezgo nggak punya data {$v['kode']} di rentang itu, $token token terpakai" : 'Invezgo menolak atau nggak menjawab. Cek kunci atau kuotanya').'. Nggak ada baris yang masuk'.($v['ulang'] ? ', data lama di rentang itu tetap ada' : '')];
    }

    public function brokerUnggah(Request $r): void
    {
        $v = $this->cek($r, ['file' => 'required|file|mimes:xlsx,xls,csv|max:51200', 'tanggal' => 'nullable|date_format:Y-m-d', 'pasar' => 'required|in:RG,NG,TN'], ['file' => 'File', 'tanggal' => 'Tanggal', 'pasar' => 'Pasar']);
        $mulai = Carbon::now()->startOfSecond();
        try {
            $this->lama(EodUploadController::class, 'uploadBrokerSummary', ['date' => $v['tanggal'] ?? null, 'market' => $v['pasar']], [], ['file' => $r->file('file')]);
        } catch (Tolak $e) {
            throw new Tolak($this->galat($e->getMessage(), 180));
        }
        $n = DB::table('broker_summaries')->where('updated_at', '>=', $mulai)->count();
        $this->lupakan();
        $this->balasan = $n ? ['pesan' => "$n baris broker masuk dari file"] : ['gagal' => 1, 'pesan' => 'Filenya terbaca, tapi nggak ada baris baru yang masuk. Cek nama kolomnya di petunjuk'];
    }

    public function brokerHapus(Request $r): void
    {
        $v = $this->cek($r, ['kode' => 'required|string|max:10', 'tanggal' => ['required', 'regex:/^(all|\d{4}-\d\d-\d\d)$/']], ['kode' => 'Kode emiten', 'tanggal' => 'Tanggal']);
        $kode = strtoupper(trim($v['kode']));
        $n = DB::table('broker_summaries')->where('kode', $kode)->when($v['tanggal'] !== 'all', fn ($q) => $q->where('date', $v['tanggal']))->count();
        if (! $n) {
            throw new Tolak('Data brokernya sudah nggak ada. Muat ulang data dulu.');
        }
        $this->sasaran = [$kode, $v['tanggal'] === 'all' ? 'semua tanggal' : $v['tanggal'], "$n baris"];
        $this->lama(EodUploadController::class, 'brokerSummaryDelete', ['kode' => $kode, 'date' => $v['tanggal']], [], [], 'DELETE');
        $this->lupakan();
        $this->balasan['pesan'] = "$n baris broker $kode dihapus";
    }
}
