<?php

namespace App\Services\Cms\Menu;

use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\DataduniaAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pertanyaan member ke Analis AI, pemakaian token per model, dan log audit model (khusus admin).
 * Jawaban lengkap satu baris diambil waktu dibuka, jadi daftarnya tetap ringan.
 */
class Ai extends Modul
{
    public const MENU = 'ai';

    private const SEKALI = 100;

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->query('bagian') === 'audit') {
            abort_unless($request->user()->hasRole('admin'), 403);

            return $request->has('id') ? $this->auditSatu((int) $request->query('id')) : $this->audit($request);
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
        ] + ($request->user()->hasRole('admin') ? ['audit' => $this->audit($request)] : []);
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
}
