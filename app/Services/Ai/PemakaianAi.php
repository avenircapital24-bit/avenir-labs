<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\CurrencyExchangeService;
use App\Services\MyAvenir\JatahAi;
use App\Services\OpenRouterService;
use App\Services\Proyeksi\AgenProyeksi;
use App\Services\Proyeksi\Setelan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Biaya, token, kegagalan, dan lama jawaban AI dari ai_usage_logs. Khusus admin, dan isi pertanyaan maupun jawabannya tidak pernah diambil.
 * Akun yang bukan admin digabung jadi "Member", jadi nama dan emailnya tidak ikut.
 */
class PemakaianAi
{
    public const RENTANG = ['7' => 7, '30' => 30, 'bulan' => null];

    private const SEKALI = 100;

    private const UNDUH = 10000;

    public function __construct(private DasborData $data) {}

    public function ringkas(string $rentang): array
    {
        $rentang = array_key_exists($rentang, self::RENTANG) ? $rentang : '30';
        [$dari, $n] = $this->rentang($rentang);
        $q = fn () => DB::table('ai_usage_logs')->where('created_at', '>=', $dari);
        $ukur = 'count(*) as minta, sum(prompt_tokens) as masuk, sum(completion_tokens) as keluar, sum(coalesce(cost_usd, 0)) as biaya, sum(case when status = \'ok\' then 0 else 1 end) as gagal, avg(case when status = \'ok\' and latency_ms > 0 then latency_ms end) as ms, sum(case when cost_usd is null and total_tokens > 0 then 1 else 0 end) as tanpa_biaya';
        $angka = fn ($x) => ['minta' => (int) $x->minta, 'masuk' => (int) $x->masuk, 'keluar' => (int) $x->keluar, 'biaya' => round((float) $x->biaya, 6), 'gagal' => (int) $x->gagal, 'ms' => (int) round((float) $x->ms), 'tanpaBiaya' => (int) $x->tanpa_biaya];

        $fitur = $q()->selectRaw("feature, $ukur")->groupBy('feature')->get()->map(fn ($x) => ['id' => (string) $x->feature, 'nama' => CatatanAi::nama((string) $x->feature)] + $angka($x));
        $admin = User::role('admin')->pluck('name', 'id');
        $orang = [];
        foreach ($q()->selectRaw("user_id, $ukur, sum(case when status = 'ok' and latency_ms > 0 then 1 else 0 end) as terukur")->groupBy('user_id')->get() as $x) {
            [$id, $nama] = $this->orang($x->user_id, $admin);
            $y = $angka($x) + ['terukur' => (int) $x->terukur];
            $lama = $orang[$id] ?? null;
            if ($lama) {
                $ms = $lama['terukur'] + $y['terukur'] ? (int) round(($lama['ms'] * $lama['terukur'] + $y['ms'] * $y['terukur']) / ($lama['terukur'] + $y['terukur'])) : 0;
                $y = ['ms' => $ms] + array_combine(array_keys($y), array_map(fn ($k) => $y[$k] + $lama[$k], array_keys($y)));
            }
            $orang[$id] = ['id' => $id, 'nama' => $nama] + $y;
        }
        $urut = fn ($l) => collect($l)->sortBy([['biaya', 'desc'], ['minta', 'desc']])->values()->all();

        return [
            'rentang' => $rentang, 'hari' => array_map(fn ($i) => $this->data->hari($dari->addDays($i)), range(0, $n - 1)), 'harian' => $this->harian($q(), $dari, $n),
            'fitur' => $urut($fitur), 'orang' => array_map(fn ($x) => array_diff_key($x, ['terukur' => 1]), $urut($orang)),
            'model' => $urut($q()->selectRaw("provider, model, $ukur")->groupBy('provider', 'model')->get()->map(fn ($x) => ['id' => $x->provider.'|'.$x->model, 'provider' => (string) $x->provider, 'model' => (string) $x->model] + $angka($x))),
            'gagal' => $this->gagal($q()), 'lama' => $this->lama($q()), 'bulan' => $this->bulan(), 'kurs' => $this->kurs(), 'log' => $this->log(new Request(['rentang' => $rentang])),
        ];
    }

    /** @return array{CarbonImmutable, int} awal rentangnya dan jumlah harinya, termasuk hari ini */
    private function rentang(string $x): array
    {
        $hari = CarbonImmutable::now()->startOfDay();
        $n = array_key_exists($x, self::RENTANG) ? self::RENTANG[$x] ?? $hari->day : 30;

        return [$hari->subDays($n - 1), $n];
    }

    /** @return array{string, string} */
    private function orang(?string $id, $admin): array
    {
        return match (true) {
            $id === null => ['otomatis', 'Otomatis atau tamu'], isset($admin[$id]) => [$id, (string) $admin[$id]], default => ['member', 'Member']
        };
    }

    /** Per fitur per hari. Hari tanpa catatan berisi nol. */
    private function harian(Builder $q, CarbonImmutable $dari, int $n): array
    {
        $kosong = array_fill(0, $n, 0);
        $isi = [];
        foreach ($q->selectRaw('feature, date(created_at) as hari, count(*) as minta, sum(total_tokens) as token, sum(coalesce(cost_usd, 0)) as biaya')->groupByRaw('feature, date(created_at)')->get() as $x) {
            $i = (int) $dari->diffInDays(CarbonImmutable::parse($x->hari), false);
            if ($i < 0 || $i >= $n) {
                continue;
            }
            $isi[$x->feature] ??= ['id' => (string) $x->feature, 'nama' => CatatanAi::nama((string) $x->feature), 'biaya' => $kosong, 'token' => $kosong, 'minta' => $kosong];
            [$isi[$x->feature]['biaya'][$i], $isi[$x->feature]['token'][$i], $isi[$x->feature]['minta'][$i]] = [round((float) $x->biaya, 6), (int) $x->token, (int) $x->minta];
        }

        return array_values($isi);
    }

    private function gagal(Builder $q): array
    {
        $isi = [];
        foreach ($q->where('status', '!=', 'ok')->orderByDesc('id')->limit(3000)->select('feature', 'status', 'sebab', 'created_at', DB::raw("case when sebab is null and feature = 'ai_screener' then substr(answer, 1, 300) end as pesan"))->cursor() as $x) {
            $sebab = $x->sebab ?: CatatanAi::dariPesan((string) $x->status, $x->pesan);
            $isi["$x->feature|$sebab"] ??= ['fitur' => CatatanAi::nama((string) $x->feature), 'sebab' => $sebab, 'n' => 0, 'day' => $this->data->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at)];
            $isi["$x->feature|$sebab"]['n']++;
        }

        return collect($isi)->sortByDesc('n')->values()->all();
    }

    /** Lama jawaban yang berhasil: nilai tengah, dan batas yang cuma dilewati 5% terlama */
    private function lama(Builder $q): array
    {
        $q->where('status', 'ok')->where('latency_ms', '>', 0);
        $n = (clone $q)->count();
        $ke = fn (float $p) => $n ? (int) (clone $q)->orderBy('latency_ms')->offset((int) min($n - 1, floor($p * $n)))->value('latency_ms') : 0;

        return ['n' => $n, 'tengah' => $ke(0.5), 'lambat' => $ke(0.95)];
    }

    /**
     * Bulan berjalan. Perkiraan akhir bulannya: yang sudah terpakai, ditambah rata-rata tujuh hari penuh terakhir untuk tiap hari yang tersisa.
     */
    private function bulan(): array
    {
        $kini = CarbonImmutable::now();
        $sisa = $kini->daysInMonth - $kini->day;
        $pekan = DB::table('ai_usage_logs')->whereBetween('created_at', [$kini->startOfDay()->subDays(7), $kini->startOfDay()->subSecond()])->selectRaw('feature, sum(coalesce(cost_usd, 0)) as biaya')->groupBy('feature')->pluck('biaya', 'feature')->map(fn ($x) => (float) $x / 7);
        $pakai = DB::table('ai_usage_logs')->where('created_at', '>=', $kini->startOfMonth())->selectRaw('feature, sum(coalesce(cost_usd, 0)) as biaya')->groupBy('feature')->pluck('biaya', 'feature')->map(fn ($x) => (float) $x);
        $baris = fn (string $nama, float $terpakai, ?float $batas, float $rata) => ['nama' => $nama, 'terpakai' => round($terpakai, 6), 'batas' => $batas, 'perkiraan' => round($terpakai + $rata * $sisa, 6)];
        $proyeksi = AgenProyeksi::terpakai();
        $lain = $pakai->except([JatahAi::FITUR, 'proyeksi_harga']);

        return [
            'sisa' => $sisa,
            'semua' => $baris('Semua fitur', $pakai->except('proyeksi_harga')->sum() + $proyeksi, null, $pekan->sum()),
            'batas' => [
                $baris('My Avenir', $pakai[JatahAi::FITUR] ?? 0, (float) config('my_avenir.ai.batas_bulan'), $pekan[JatahAi::FITUR] ?? 0),
                $baris('Proyeksi harga', $proyeksi, (float) Setelan::ambil()['batas_bulan'], $pekan['proyeksi_harga'] ?? 0),
                $baris('Fitur lain', $lain->sum(), null, $pekan->except([JatahAi::FITUR, 'proyeksi_harga'])->sum()),
            ],
        ];
    }

    /** Kurs penutupan kuartal terakhir di menu Kurs, dipakai buat setara rupiahnya */
    private function kurs(): ?array
    {
        $x = DB::table('exchange_rates')->where('currency', 'USD')->where('target_currency', 'IDR')->orderByDesc('year')->orderByDesc('quarter')->first(['year', 'quarter']);
        $n = $x ? CurrencyExchangeService::getQuarterRates((int) $x->year, 'Q'.$x->quarter)['closing'] : 0;

        return $n > 0 ? ['n' => $n, 'per' => $x->quarter.'Q'.substr((string) $x->year, 2)] : null;
    }

    /** Dari OpenRouter langsung, jadi diminta terpisah supaya halamannya tidak menunggu */
    public function saldo(): array
    {
        return Cache::get('cms.ai.saldo') ?? tap(app(OpenRouterService::class)->pemakaian(), fn ($x) => $x['pesan'] === null && Cache::put('cms.ai.saldo', $x, 300));
    }

    /** Satu lembar catatan, dari yang terbaru. unduh: semua yang cocok, paling banyak 10.000 baris. */
    public function log(Request $r): array
    {
        $teks = fn (string $k) => is_string($x = $r->query($k)) ? trim($x) : '';
        $q = DB::table('ai_usage_logs')->where('created_at', '>=', $this->rentang($teks('rentang'))[0])->orderByDesc('id');
        foreach (['fitur' => 'feature', 'model' => 'model', 'status' => 'status'] as $k => $kolom) {
            $q->when($teks($k) !== '', fn ($q) => $q->where($kolom, $teks($k)));
        }
        $admin = User::role('admin')->pluck('name', 'id');
        if (($o = $teks('orang')) !== '') {
            $o === 'otomatis' ? $q->whereNull('user_id') : ($o === 'member' ? $q->whereNotNull('user_id')->whereNotIn('user_id', $admin->keys()) : $q->where('user_id', $o));
        }
        if (($cari = mb_substr($teks('q'), 0, 100)) !== '') {
            $pola = '%'.addcslashes($cari, '%_\\').'%';
            $q->where(fn ($q) => $q->where('model', 'like', $pola)->orWhere('feature', 'like', $pola)->orWhere('sebab', 'like', $pola));
        }
        $q->when((int) $teks('sebelum'), fn ($q, $x) => $q->where('id', '<', $x));
        $sekali = $r->has('unduh') ? self::UNDUH : self::SEKALI;
        $l = $q->limit($sekali + 1)->get(['id', 'user_id', 'feature', 'provider', 'model', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'cost_usd', 'latency_ms', 'status', 'sebab', 'created_at']);
        $lagi = $l->count() > $sekali;
        $l = $l->take($sekali);

        return ['batas' => $lagi ? (string) $l->last()->id : null, 'rows' => $l->map(fn ($x) => [
            'id' => (string) $x->id, 'fitur' => (string) $x->feature, 'nama' => CatatanAi::nama((string) $x->feature), 'provider' => (string) $x->provider, 'model' => (string) $x->model, 'status' => (string) $x->status, 'sebab' => (string) $x->sebab,
            'ke' => $this->orang($x->user_id, $admin)[0], 'orang' => $this->orang($x->user_id, $admin)[1], 'masuk' => (int) $x->prompt_tokens, 'keluar' => (int) $x->completion_tokens, 'token' => (int) $x->total_tokens,
            'biaya' => $x->cost_usd === null ? null : (float) $x->cost_usd, 'ms' => (int) $x->latency_ms, 'day' => $this->data->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at),
        ])->all()];
    }
}
