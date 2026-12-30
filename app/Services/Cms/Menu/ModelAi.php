<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Models\Setting;
use App\Services\Ai\DaftarModel;
use App\Services\Ai\FiturAi;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\MyAvenir\JatahAi;
use App\Services\OpenRouterService;
use App\Services\Proyeksi\Setelan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Web Settings, bagian Model AI: kunci OpenRouter, model tiap fitur, dan saklarnya. Khusus admin.
 * Kunci cuma ditulis. Tidak pernah ada di jawaban, log, atau catatan pembatalan, dan yang tampil cuma sudah diisi atau belum.
 */
class ModelAi extends Modul
{
    public const MENU = 'modelai';

    public const TIM = false;

    public const AKSI = [
        'ai.kunci' => ['kunci', false, false],
        'ai.kuncihapus' => ['kunciHapus', false, false],
        'ai.model' => ['model', false, true],
        'ai.saklar' => ['saklar', false, true],
    ];

    private const KUNCI = 'openrouter_api_key';

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->has('cek')) {
            return ['cek' => app(OpenRouterService::class)->cekKunci()];
        }
        $gagal = $request->has('segar') && ! Cache::lock('ai:daftar-model', 60)->get(fn () => DaftarModel::segarkan());
        $d = DaftarModel::ambil();
        $waktu = $d['waktu'] ? Carbon::parse($d['waktu'])->timezone(config('app.timezone')) : null;

        return [
            'kunci' => app(OpenRouterService::class)->isConfigured(), 'kunciHapus' => filled(Setting::where('key', self::KUNCI)->value('value')),
            'hari' => $this->data->hari($waktu), 'jam' => $waktu?->format('H.i'), 'basi' => DaftarModel::basi(), 'gagalMuat' => $gagal,
            'fitur' => collect(config('ai_fitur.fitur'))->map(fn ($f, $k) => ['id' => $k, 'nama' => $f['nama'], 'ket' => $f['ket'], 'syarat' => $f['syarat'], 'model' => FiturAi::id($k), 'nyala' => FiturAi::nyala($k)])->values()->all(),
            'bawaan' => array_map(FiturAi::bawaan(...), ['utama' => 'utama', 'cadangan' => 'cadangan']), 'saran' => config('ai_fitur.saran'),
            'model' => collect($d['model'])->map(fn ($m, $id) => ['id' => $id] + $m)->values()->all(),
        ];
    }

    public function kunci(Request $r): void
    {
        $x = OpenRouterService::bersihkan(is_string($r->input('isi')) ? $r->input('isi') : '');
        if (! OpenRouterService::bentukBenar($x)) {
            throw new Tolak($x === '' ? 'Kuncinya belum diisi.' : 'Itu bukan kunci OpenRouter. Kuncinya diawali sk-or-, salin utuh dari openrouter.ai.');
        }
        if (! OpenRouterService::simpanKunci($x)) {
            throw new Tolak('Kuncinya belum tersimpan, database-nya sedang sibuk. Coba lagi.');
        }
        $this->sasaran[] = self::KUNCI;
    }

    public function kunciHapus(Request $r): void
    {
        if (! Setting::where('key', self::KUNCI)->delete()) {
            throw new Tolak('Kuncinya memang belum diisi.');
        }
        Cache::forget('setting.'.self::KUNCI);
        $this->sasaran[] = self::KUNCI;
        $this->balasan['kunci'] = app(OpenRouterService::class)->isConfigured();
    }

    public function model(Request $r): void
    {
        $v = $this->cek($r, ['fitur' => 'required|string|in:'.implode(',', [...array_keys(config('ai_fitur.fitur')), ...array_keys(FiturAi::BAWAAN)]), 'model' => 'required|string|max:150'], ['fitur' => 'Fitur', 'model' => 'Model']);
        $m = DaftarModel::cari($v['model']) ?? throw new Tolak('Model itu nggak ada di daftar OpenRouter. Muat ulang daftarnya dulu.');
        $f = $v['fitur'];
        if (! DaftarModel::cocok($m, config("ai_fitur.fitur.$f.syarat", []))) {
            throw new Tolak("{$m['nama']} belum memenuhi syarat buat fitur ini. Pilih model lain.");
        }
        match (true) {
            isset(FiturAi::BAWAAN[$f]) => $this->simpan(FiturAi::BAWAAN[$f], $v['model']),
            $f === 'proyeksi' => $this->simpan(Setelan::KUNCI, json_encode(['model' => $v['model']] + Setelan::ambil()), 'json'),
            default => $this->fitur($f, ['model' => $v['model'], 'masuk' => $m['masuk'], 'keluar' => $m['keluar'], 'nalar' => $m['nalar']]),
        };
        $this->sasaran[] = "$f: {$v['model']}";
    }

    /** Saklar proyeksi harga tetap di menu AI Usage & Logs, karena di sana ada batas dan perkiraan biayanya */
    public function saklar(Request $r): void
    {
        $v = $this->cek($r, ['fitur' => 'required|in:my_avenir,desk_brief,profil_emiten', 'nyala' => 'required|boolean'], ['fitur' => 'Fitur']);
        if ($v['fitur'] === 'my_avenir' && $v['nyala'] && ! config('my_avenir.ai.aktif')) {
            throw new Tolak('AI My Avenir dimatikan di server.');
        }
        $v['fitur'] === 'my_avenir' ? $this->simpan(JatahAi::SAKLAR, $v['nyala'] ? '1' : '0') : $this->fitur($v['fitur'], ['nyala' => (bool) $v['nyala']]);
        $this->sasaran[] = $v['fitur'].' '.($v['nyala'] ? 'dinyalakan' : 'dimatikan');
    }

    private function fitur(string $f, array $ubah): void
    {
        $s = FiturAi::setelan();
        $s[$f] = $ubah + ($s[$f] ?? []);
        $this->simpan(FiturAi::KUNCI, json_encode($s), 'json');
    }

    private function simpan(string $kunci, string $isi, string $jenis = 'text'): void
    {
        $this->rekam->baris('settings', ['key' => $kunci], fn () => Setting::setValue($kunci, $isi, $jenis));
    }
}
