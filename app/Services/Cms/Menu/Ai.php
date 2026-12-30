<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Models\Setting;
use App\Services\Ai\PemakaianAi;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\DataduniaAiService;
use App\Services\OpenRouterService;
use App\Services\Proyeksi\AgenProyeksi;
use App\Services\Proyeksi\RekamJejak;
use App\Services\Proyeksi\Sesi;
use App\Services\Proyeksi\Setelan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pertanyaan member ke Analis AI, pemakaian token per model, dan log audit model (khusus admin).
 * Jawaban lengkap satu baris diambil waktu dibuka, jadi daftarnya tetap ringan.
 */
class Ai extends Modul
{
    public const MENU = 'ai';

    /** Agent proyeksi harga: cuma admin yang bisa menyalakan, mengubah model, atau menjalankannya */
    public const AKSI = [
        'proyeksi.atur' => ['proyeksiAtur', false, true],
        'proyeksi.nyala' => ['proyeksiNyala', false, true],
        'proyeksi.jalan' => ['proyeksiJalan', false, false, true],
    ];

    private const SEKALI = 100;

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->query('bagian') === 'audit') {
            abort_unless($request->user()->hasRole('admin'), 403);

            return $request->has('id') ? $this->auditSatu((int) $request->query('id')) : $this->audit($request);
        }
        if (in_array($bagian = $request->query('bagian'), ['biaya', 'catatan', 'saldo'], true)) {
            abort_unless($request->user()->hasRole('admin'), 403);
            $p = app(PemakaianAi::class);

            return match ($bagian) {
                'saldo' => $p->saldo(), 'catatan' => $p->log($request), default => $p->ringkas(is_string($x = $request->query('rentang')) ? $x : '')
            };
        }
        if ($request->has('id')) {
            return $this->satu((int) $request->query('id'));
        }
        if ($request->hasAny(['q', 'sebelum', 'status', 'provider'])) {
            return $this->pakai($request);
        }

        return $this->pakai($request) + [
            'n' => $this->jumlah(), 'batasHari' => $this->batasHari(),
            'model' => DB::table('ai_usage_logs')->selectRaw('provider, model, count(*) as minta, sum(prompt_tokens) as tanya, sum(completion_tokens) as jawab, sum(total_tokens) as token')->groupBy('provider', 'model')->orderByDesc('token')->limit(200)->get()
                ->map(fn ($x) => ['id' => $x->provider.'|'.$x->model, 'provider' => (string) $x->provider, 'model' => (string) $x->model, 'minta' => (int) $x->minta, 'tanya' => (int) $x->tanya, 'jawab' => (int) $x->jawab, 'token' => (int) $x->token])->all(),
        ] + ($request->user()->hasRole('admin') ? ['biaya' => app(PemakaianAi::class)->ringkas('30'), 'audit' => $this->audit($request), 'proyeksi' => $this->proyeksi()] : []);
    }

    private function jumlah(): array
    {
        $hari = now()->startOfDay()->toDateTimeString();
        $pekan = now()->startOfDay()->subDays(6)->toDateTimeString();
        $n = DB::table('ai_usage_logs')->selectRaw(
            "count(*) as semua, sum(case when created_at >= ? then 1 else 0 end) as hari, sum(total_tokens) as token, sum(case when created_at >= ? then total_tokens else 0 end) as token_hari,
            avg(case when status = 'ok' then latency_ms end) as latensi, sum(case when created_at >= ? and status = 'error' then 1 else 0 end) as gagal, sum(case when created_at >= ? and status = 'rate_limited' then 1 else 0 end) as mentok",
            [$hari, $hari, $pekan, $pekan]
        )->first();

        return array_map(fn ($v) => (int) round((float) $v), (array) $n);
    }

    /** Dibaca sama persis dengan yang dipakai WatchlistController::aiAssist waktu membatasi pertanyaan */
    private function batasHari(): int
    {
        return (int) config(app(DataduniaAiService::class)->isConfigured() ? 'services.datadunia.daily_limit' : 'services.gemini.daily_limit', 20);
    }

    private function pakai(Request $r): array
    {
        $q = DB::table('ai_usage_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->orderByDesc('a.id')->select('a.id', 'u.name', 'u.email', 'a.provider', 'a.model', 'a.status', 'a.prompt_tokens', 'a.completion_tokens', 'a.total_tokens', 'a.latency_ms', 'a.question', 'a.screener_query', 'a.created_at');
        $this->cari($q, $r, ['a.question', 'a.model', 'a.screener_query', 'u.name', 'u.email']);
        foreach (['status', 'provider'] as $k) {
            if (is_string($v = $r->query($k)) && $v !== '') {
                $q->where("a.$k", $v);
            }
        }

        return $this->lembar($q, 'a.id', $r, fn ($x) => [
            'id' => (string) $x->id, 'nama' => $x->name ?: 'Tamu', 'email' => (string) $x->email, 'provider' => (string) $x->provider, 'model' => (string) $x->model, 'status' => (string) $x->status,
            'tanya' => (int) $x->prompt_tokens, 'jawab' => (int) $x->completion_tokens, 'token' => (int) $x->total_tokens, 'ms' => (int) $x->latency_ms, 'soal' => Str::limit((string) $x->question, 240), 'saring' => Str::limit((string) $x->screener_query, 120),
        ]);
    }

    private function satu(int $id): array
    {
        $x = DB::table('ai_usage_logs')->where('id', $id)->first(['question', 'answer', 'screener_query']) ?? abort(404);

        return ['soal' => (string) $x->question, 'isi' => (string) $x->answer, 'saring' => (string) $x->screener_query];
    }

    private function audit(Request $r): array
    {
        $q = DB::table('ai_logs')->orderByDesc('id')->select('id', 'feature', 'model', 'input_hash', 'created_at');
        if ($r->query('bagian') === 'audit') {
            $this->cari($q, $r, ['feature', 'model', 'input_hash']);
        }

        return $this->lembar($q, 'id', $r, fn ($x) => ['id' => (string) $x->id, 'fitur' => (string) $x->feature, 'model' => (string) $x->model, 'sidik' => (string) $x->input_hash]) + ['semua' => DB::table('ai_logs')->count()];
    }

    private function auditSatu(int $id): array
    {
        $x = DB::table('ai_logs')->where('id', $id)->first(['output', 'sources']) ?? abort(404);
        $sumber = json_decode((string) $x->sources, true);

        return ['isi' => (string) $x->output, 'sumber' => $sumber === null ? (string) $x->sources : json_encode($sumber, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
    }

    private function cari($q, Request $r, array $kolom): void
    {
        $cari = $r->query('q');
        if (is_string($cari) && trim($cari) !== '') {
            $pola = '%'.addcslashes(mb_substr(trim($cari), 0, 100), '%_\\').'%';
            $q->where(function ($s) use ($kolom, $pola) {
                foreach ($kolom as $k) {
                    $s->orWhere($k, 'like', $pola);
                }
            });
        }
    }

    /** Satu lembar baris terbaru. batas = nomor baris terakhirnya, dikirim balik waktu minta yang lebih lama. */
    private function lembar($q, string $id, Request $r, callable $bentuk): array
    {
        if ($sebelum = (int) $r->query('sebelum')) {
            $q->where($id, '<', $sebelum);
        }
        $l = $q->limit(self::SEKALI + 1)->get();
        $lagi = $l->count() > self::SEKALI;
        $l = $l->take(self::SEKALI);

        return ['batas' => $lagi ? (string) $l->last()->id : null, 'rows' => $l->map(fn ($x) => $bentuk($x) + ['day' => $this->data->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at)])->all()];
    }

    /* ---------- Agent proyeksi harga ---------- */

    private function proyeksi(): array
    {
        $s = Setelan::ambil();
        $tanggal = app(Sesi::class)->terakhir();
        $kunci = 'cms.proyeksi.cakupan.'.now()->toDateString().'.'.$tanggal;
        $emiten = $tanggal ? cache()->remember($kunci, now()->addMinutes(max(1, (int) config('cms.cache_menit'))), fn () => collect(Setelan::CAKUPAN)->map(fn ($n, $k) => count(Setelan::emiten($k, $tanggal)))->all()) : array_fill_keys(array_keys(Setelan::CAKUPAN), 0);
        $rentang = $tanggal ? cache()->remember($kunci.'.rentang', now()->addMinutes(max(1, (int) config('cms.cache_menit'))), function () {
            $d = array_slice(app(Sesi::class)->daftar(), -20);

            return [count(array_intersect($d, Sesi::tanpaRentang($d[0], end($d)))), count($d)];
        }) : [0, 0];
        $r = DB::table('proyeksi_harga')->where('created_at', '>=', now()->startOfMonth())->selectRaw("COUNT(*) as n, SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as jadi, SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) as tolak, SUM(CASE WHEN status = 'gagal' THEN 1 ELSE 0 END) as gagal")->first();
        $rata = DB::table('proyeksi_harga')->where('model', $s['model'])->whereIn('status', ['selesai', 'ditolak'])->where('created_at', '>=', now()->subDays(30))->avg('biaya_usd');

        return $s + [
            'kunci' => app(OpenRouterService::class)->isConfigured(), 'tanggal' => $this->data->hari($tanggal), 'emiten' => $emiten, 'pilihan' => Setelan::CAKUPAN,
            'daftarModel' => collect(config('proyeksi.model') + [$s['model'] => Setelan::model($s['model'])])->map(fn ($m, $k) => ['id' => $k, 'nama' => $m['nama'], 'masuk' => $m['masuk'], 'keluar' => $m['keluar']])->values()->all(), 'hargaDibaca' => $this->data->hari(config('proyeksi.harga_dibaca')),
            'terpakai' => round(AgenProyeksi::terpakai(), 4), 'n' => (int) $r->n, 'jadi' => (int) $r->jadi, 'tolak' => (int) $r->tolak, 'gagal' => (int) $r->gagal, 'rata' => $rata === null ? null : (float) $rata,
            'rentangKosong' => $rentang[0], 'rentangSesi' => $rentang[1], 'rentangKurang' => $rentang[0] > config('proyeksi.maks_tanpa_rentang.rusak') * $rentang[1],
            'perkiraan' => AgenProyeksi::PERKIRAAN, 'maksKeluar' => config('proyeksi.maks_token_keluar'), 'rekam' => app(RekamJejak::class)->ringkas(), 'minDinilai' => config('proyeksi.min_dinilai'), 'aturanLewat' => now()->toDateString() > config('proyeksi.aturan_sampai'),
            'akhir' => DB::table('proyeksi_harga')->orderByDesc('id')->limit(12)->get(['kode', 'tanggal', 'status', 'gagal', 'biaya_usd', 'model'])->map(fn ($x) => ['kode' => $x->kode, 'day' => $this->data->hari($x->tanggal), 'status' => $x->status, 'sebab' => (string) $x->gagal, 'biaya' => (float) $x->biaya_usd, 'model' => $x->model])->all(),
        ];
    }

    private function simpanProyeksi(array $ubah): void
    {
        $isi = json_encode(array_intersect_key($ubah + Setelan::ambil(), config('proyeksi.bawaan')));
        $this->rekam->baris('settings', ['key' => Setelan::KUNCI], fn () => Setting::setValue(Setelan::KUNCI, $isi, 'json'));
    }

    public function proyeksiAtur(Request $r): void
    {
        $v = $this->cek($r, ['cakupan' => 'required|in:'.implode(',', array_keys(Setelan::CAKUPAN)), 'model' => ['required', 'string', Rule::in([...array_keys(config('proyeksi.model')), Setelan::ambil()['model']])], 'batas_bulan' => 'required|numeric|min:0.1|max:500', 'batas_hari' => 'required|integer|min:1|max:1000', 'teks_premium' => 'required|boolean'],
            ['cakupan' => 'Cakupan', 'model' => 'Model', 'batas_bulan' => 'Batas biaya sebulan', 'batas_hari' => 'Batas proyeksi sehari', 'teks_premium' => 'Teks premium']);
        $this->simpanProyeksi(['cakupan' => $v['cakupan'], 'model' => $v['model'], 'batas_bulan' => (float) $v['batas_bulan'], 'batas_hari' => (int) $v['batas_hari'], 'teks_premium' => (bool) $v['teks_premium']]);
        $this->sasaran[] = $v['cakupan'].', '.$v['model'].', US$'.$v['batas_bulan'].' sebulan'.($v['teks_premium'] ? ', teks premium dikirim' : '');
    }

    public function proyeksiNyala(Request $r): void
    {
        $v = $this->cek($r, ['aktif' => 'required|boolean']);
        if ($v['aktif'] && ! app(OpenRouterService::class)->isConfigured()) {
            throw new Tolak('Kunci OpenRouter belum diisi, jadi agent-nya belum bisa dinyalakan.');
        }
        $this->simpanProyeksi(['aktif' => (bool) $v['aktif']]);
        $this->sasaran[] = $v['aktif'] ? 'dinyalakan' : 'dimatikan';
    }

    public function proyeksiJalan(Request $r): void
    {
        $r->merge(['kode' => is_string($r->input('kode')) ? strtoupper(trim($r->input('kode'))) : '']);
        $v = $this->cek($r, ['kode' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{2,20}$/', 'exists:master_stocks,code']], ['kode' => 'Kode emiten']);
        @set_time_limit(150);
        $p = app(AgenProyeksi::class)->jalankan($v['kode'], $r->user()->id);
        $this->sasaran[] = $p->kode.' '.$p->status;
        $this->balasan = ['kode' => $p->kode, 'status' => $p->status, 'sebab' => (string) $p->gagal, 'biaya' => (float) $p->biaya_usd];
    }
}
