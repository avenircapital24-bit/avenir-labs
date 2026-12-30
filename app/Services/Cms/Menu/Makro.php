<?php

namespace App\Services\Cms\Menu;

use App\Console\Commands\SyncMacroDailyCommand;
use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroCalendar;
use App\Models\Setting;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\KunciApi;
use App\Services\Makro\CatatanTarik;
use App\Services\Makro\IsianMassal;
use App\Services\Makro\Kesegaran;
use App\Services\Makro\Pengisi;
use App\Services\Makro\Simpanan;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Data Makro: angka bulanan dan kuartalan yang diisi tangan, kalender rilis, dan seri harian dari API.
 * Semuanya langsung dibaca halaman Dashboard Makro di situs. Angkanya disimpan lewat Makro\Pengisi, sama dengan isian agent lewat MCP. Kalendernya tetap lewat MacroController.
 */
class Makro extends Modul
{
    public const MENU = 'makro';

    public const AKSI = [
        'makro.save' => ['angka', true, true],
        'makro.banyak' => ['banyak', true, true],
        'makro.sync' => ['tarik', true, false],
        'makro.sumber' => ['sumber', false, true],
        'makrojadwal.create' => ['jadwal', true, true],
        'makrojadwal.update' => ['jadwal', true, true],
        'makrojadwal.delete' => ['jadwalHapus', true, false],
    ];

    private const TARIK = 'cms:makro:tarik';

    /** Detik. Jeda antar penarikan dari Admin, sekaligus batas lama satu penarikan. */
    private const JEDA_TARIK = 300;

    /** Sama dengan halaman lama: 100 jadwal terbaru */
    private const JADWAL = 100;

    public function __construct(private DasborData $dasbor) {}

    public function data(Request $request): array
    {
        $kunci = (string) $request->query('riwayat');
        if ($kunci !== '') {
            return ['riwayat' => $this->riwayat($kunci)];
        }
        if ($request->filled('periksa')) {
            return ['periksa' => $this->periksa((string) $request->query('periksa'))];
        }
        if ($request->has('tarik')) {
            return ['jalan' => Cache::has(self::TARIK.':jalan'), 'tarik' => CatatanTarik::semua()];
        }
        $isi = $this->terbaru();
        $asal = Pengisi::asal($isi);
        $jadwal = DB::table('macro_calendar')->orderByDesc('event_date')->orderByDesc('id')->limit(self::JADWAL + 1)->get();

        return [
            'manual' => collect(MacroController::manualCatalog())->map(fn ($k) => $this->baris($isi->get($k['series_key']), $k, $asal))->values()->all(),
            'harian' => $this->terbaru('daily')->sortBy(fn ($x) => $x->region.' '.$x->label)->map(fn ($x) => $this->baris($x, [], $asal))->values()->all(),
            'seri' => IsianMassal::daftar(),
            'maksIsian' => IsianMassal::MAKS,
            'jadwal' => $jadwal->take(self::JADWAL)->map(fn ($x) => $this->barisJadwal($x))->values()->all(),
            'jadwalPenuh' => $jadwal->count() > self::JADWAL,
            'fred' => KunciApi::nilai('fred') !== '',
            'tradingview' => SyncMacroDailyCommand::tradingViewNyala(),
            'tarik' => CatatanTarik::semua(),
            'jalan' => Cache::has(self::TARIK.':jalan'),
            'sumber' => $request->user()->hasRole('admin') ? $this->daftarSumber() : null,
        ];
    }

    /** Baris dengan tanggal paling baru per seri. Tabelnya bertambah tiap hari, jadi yang lama tidak ikut dibaca. */
    private function terbaru(?string $frekuensi = null): Collection
    {
        $saring = fn (Builder $q) => $q->when($frekuensi, fn ($q) => $q->where('frequency', $frekuensi));
        $akhir = $saring(DB::table('macro_series'))->selectRaw('series_key as kunci, max(as_of_date) as akhir')->groupBy('series_key');

        return $saring(DB::table('macro_series'))->joinSub($akhir, 'a', fn ($j) => $j->on('a.kunci', '=', 'macro_series.series_key')
            ->where(fn ($q) => $q->whereColumn('a.akhir', 'macro_series.as_of_date')->orWhere(fn ($q) => $q->whereNull('a.akhir')->whereNull('macro_series.as_of_date'))))
            ->orderByDesc('macro_series.id')->get(['macro_series.*'])->unique('series_key')->keyBy('series_key');
    }

    private function baris(?object $x, array $k = [], ?Collection $asal = null): array
    {
        $asal ??= $x ? Pengisi::asal([$x]) : collect();
        $isian = $x && $x->as_of_date ? $asal->get($x->series_key.'|'.substr((string) $x->as_of_date, 0, 10)) : null;
        $a = fn ($v) => $v === null ? null : (float) $v;

        return [
            'id' => $x->series_key ?? $k['series_key'], 'nama' => $k['label'] ?? $x->label, 'wilayah' => $k['region'] ?? $x->region, 'per' => $k['frequency'] ?? $x->frequency, 'satuan' => (string) ($x->unit ?? $k['unit'] ?? ''),
            'nilai' => $a($x->value ?? null), 'lalu' => $a($x->previous_value ?? null), 'periode' => (string) ($x->period_label ?? ''), 'day' => $this->dasbor->hari($x->as_of_date ?? null), 'sumber' => (string) ($x->source ?? $k['default_source'] ?? ''),
            'status' => ($x->status ?? 'unavailable') === 'unavailable' || ($x->value ?? null) === null ? 'kosong' : ($x->status === 'live' ? 'api' : 'manual'), 'opsional' => (bool) ($x->is_optional ?? false), 'catatan' => (string) ($x->notes ?? ''), 'ubah' => $this->dasbor->hari($x->updated_at ?? null),
            'batas' => Simpanan::TANGAN[$x->series_key ?? $k['series_key']] ?? null,
            'tautan' => $isian->tautan ?? Pengisi::tautanCatatan($x->notes ?? null), 'oleh' => $isian ? $isian->oleh.($isian->jalur === 'mcp' ? ' lewat MCP' : '') : null, 'diisi' => $this->dasbor->hari($isian->created_at ?? null),
        ];
    }

    private function barisJadwal(object $x): array
    {
        return [
            'id' => (string) $x->id, 'wilayah' => $x->region, 'day' => $this->dasbor->hari($x->event_date), 'jam' => (string) $x->time_wib, 'nama' => $x->event_name, 'periode' => (string) $x->period_label, 'dampak' => $x->impact,
            'aktual' => (string) $x->actual, 'perkiraan' => (string) $x->forecast, 'lalu' => (string) $x->previous, 'sumber' => (string) $x->source,
        ];
    }

    /** Angka satu seri dari yang lama ke yang baru, dibuka waktu panelnya dibuka */
    private function riwayat(string $kunci): array
    {
        $l = DB::table('macro_series')->where('series_key', mb_substr($kunci, 0, 64))->whereNotNull('as_of_date')->whereNotNull('value')->where('status', '!=', 'unavailable')
            ->orderByDesc('as_of_date')->limit(60)->get(['series_key', 'as_of_date', 'period_label', 'value', 'source', 'notes'])->reverse();
        $asal = Pengisi::asal($l);

        return $l->map(function ($x) use ($asal) {
            $i = $asal->get($x->series_key.'|'.substr((string) $x->as_of_date, 0, 10));

            return ['day' => $this->dasbor->hari($x->as_of_date), 'periode' => (string) $x->period_label, 'nilai' => (float) $x->value, 'sumber' => (string) $x->source, 'tautan' => $i->tautan ?? Pengisi::tautanCatatan($x->notes), 'oleh' => $i->oleh ?? null, 'diisi' => $this->dasbor->hari($i->created_at ?? null)];
        })->values()->all();
    }

    /* ---------- Angka yang diisi tangan ---------- */

    /** Nama, wilayah, dan satuannya diambil dari daftar di server. Tanggal berlaku yang sama menimpa baris lama, yang baru menambah baris. */
    public function angka(Request $r): void
    {
        $id = (string) $r->input('id');
        $batas = Simpanan::TANGAN[$id] ?? null;
        $v = $this->cek($r, ['id' => 'required|string|max:64', 'nilai' => $batas ? 'required|numeric|between:'.implode(',', $batas) : 'nullable|numeric', 'lalu' => 'nullable|numeric', 'periode' => ($batas ? 'nullable' : 'required').'|string|max:48', 'tanggal' => 'required|date_format:Y-m-d', 'sumber' => 'required|string|max:120', 'tautan' => 'required_with:nilai|nullable|string|max:'.Pengisi::MAKS_TAUTAN, 'catatan' => 'nullable|string|max:255'], ['nilai' => 'Nilai', 'tautan' => 'Tautan sumber', 'lalu' => 'Angka sebelumnya', 'periode' => 'Periode', 'sumber' => 'Sumber', 'catatan' => 'Catatan']);
        if (isset($v['tautan']) && $galat = Pengisi::galatTautan($v['tautan'])) {
            throw new Tolak($galat);
        }
        $k = $batas ? array_combine(['label', 'region', 'unit', 'frequency'], Simpanan::keterangan($id)) + ['series_key' => $id] : collect(MacroController::manualCatalog())->firstWhere('series_key', $v['id']) ?? throw new Tolak('Indikator ini nggak ada di daftar.');
        $satuan = DB::table('macro_series')->where('series_key', $k['series_key'])->orderByDesc('as_of_date')->orderByDesc('id')->value('unit') ?: $k['unit'];

        if ($batas) {
            // Harga pasar cuma ada di hari kerja yang sudah lewat, dan angka sebelumnya selalu dari tanggal sebelumnya.
            if ($v['tanggal'] < Simpanan::TANGAN_SEJAK) {
                throw new Tolak('Tanggalnya terlalu lama, cek lagi tahunnya.');
            }
            if ($v['tanggal'] > now('Asia/Jakarta')->toDateString() || date('N', strtotime($v['tanggal'])) > 5) {
                throw new Tolak('Tanggalnya harus hari kerja dan nggak boleh lewat dari hari ini.');
            }
            $v['periode'] = $v['tanggal'];
            $v['lalu'] = DB::table('macro_series')->where('series_key', $id)->whereNotNull('value')->whereDate('as_of_date', '<', $v['tanggal'])->orderByDesc('as_of_date')->value('value');
        }

        // Bulanan dan kuartalan disimpan di akhir periodenya. Tanggal yang diketik jadi tanggal rilis di catatan.
        try {
            [$v['periode'], $v['tanggal'], $v['catatan']] = Simpanan::rapikan($k['series_key'], $k['frequency'], $v['periode'], $v['tanggal'], $v['catatan'] ?? null);
        } catch (\InvalidArgumentException $e) {
            throw new Tolak($e->getMessage());
        }
        $lama = DB::table('macro_series')->where('series_key', $k['series_key'])->whereDate('as_of_date', $v['tanggal'])->value('value');
        $isi = ['nilai' => isset($v['nilai']) ? (float) $v['nilai'] : null, 'periode' => trim($v['periode']), 'tanggal' => $v['tanggal'], 'lalu' => isset($v['lalu']) ? (float) $v['lalu'] : null, 'sumber' => trim($v['sumber']), 'tautan' => trim((string) ($v['tautan'] ?? '')), 'catatan' => trim((string) ($v['catatan'] ?? '')) ?: null];
        Pengisi::tulis(['unit' => $satuan] + array_intersect_key($k, array_flip(['series_key', 'label', 'region', 'frequency'])), $isi, $this->rekam, (string) $r->user()->id);
        Pengisi::catat([['id' => $k['series_key'], 'lama' => $lama] + $isi], $this->rekam, $this->siapa($r));
        $this->sasaran[] = $k['series_key'].' '.$v['tanggal'];
        // Yang tampil di situs selalu baris dengan tanggal terbaru, jadi layarnya membaca ulang barisnya dari sini
        $this->balasan['baris'] = $this->baris($this->terbaru()->get($k['series_key']), $k);
    }

    /* ---------- Banyak seri sekaligus ---------- */

    /** Isinya kunci*tanggal*nilai berulang. Cuma membaca, jadi lewat GET dan nggak masuk log. */
    private function periksa(string $isi): array
    {
        $baris = array_map(fn ($b) => ['id' => $b[0], 'per' => $b[1] ?? '', 'nilai' => $b[2] ?? ''], array_chunk(explode('*', $isi), 3));
        if (count($baris) > IsianMassal::MAKS) {
            abort(422, 'Kebanyakan baris.');
        }

        return IsianMassal::periksa($baris);
    }

    /**
     * Diperiksa ulang di server dengan aturan yang sama seperti pratinjaunya. Satu baris bermasalah membatalkan semuanya, jadi nggak pernah tersimpan separuh.
     * Baris yang menimpa angka otomatis atau meloncat jauh harus dikirim dengan yakin = true.
     */
    public function banyak(Request $r): void
    {
        $v = $this->cek($r, ['baris' => 'required|array|min:1|max:'.IsianMassal::MAKS, 'baris.*.id' => 'required|string|max:64', 'baris.*.per' => 'required|string|max:48', 'baris.*.nilai' => 'required|numeric', 'baris.*.sumber' => 'required|string|max:120', 'baris.*.tautan' => 'required|string|max:'.Pengisi::MAKS_TAUTAN, 'baris.*.catatan' => 'nullable|string|max:255', 'baris.*.yakin' => 'nullable|boolean'],
            ['baris' => 'Barisnya', 'baris.*.id' => 'Seri', 'baris.*.per' => 'Tanggal', 'baris.*.nilai' => 'Nilai', 'baris.*.sumber' => 'Sumber', 'baris.*.tautan' => 'Tautan sumber', 'baris.*.catatan' => 'Catatan']);
        try {
            $hasil = Pengisi::simpan($v['baris'], $this->rekam, $this->siapa($r));
        } catch (\InvalidArgumentException $e) {
            throw new Tolak($e->getMessage());
        }
        array_push($this->sasaran, ...array_map(fn ($x) => $x['id'].' '.$x['per'], $hasil['baris']));
        $this->balasan['jumlah'] = $hasil['jumlah'];
    }

    private function siapa(Request $r): array
    {
        return ['jalur' => 'cms', 'oleh' => (string) $r->user()->name, 'user_id' => (string) $r->user()->id, 'ip' => $r->ip()];
    }

    /**
     * Berjalan sesudah jawabannya terkirim, jadi layarnya nggak menunggu dan bisa menanyakan hasilnya lewat ?tarik=1.
     * Sekali jalan memanggil belasan alamat luar, jadi tombolnya dikunci lima menit, juga buat admin lain.
     */
    public function tarik(): void
    {
        if (! Cache::add(self::TARIK, now()->timestamp, self::JEDA_TARIK)) {
            $sisa = max(1, (int) ceil((Cache::get(self::TARIK) + self::JEDA_TARIK - now()->timestamp) / 60));
            throw new Tolak("Baru saja ditarik. Bisa ditarik lagi sekitar {$sisa} menit lagi.");
        }
        $mulai = now()->timestamp;
        Cache::put(self::TARIK.':jalan', $mulai, self::JEDA_TARIK);
        dispatch(static function () {
            @set_time_limit(self::JEDA_TARIK);
            ignore_user_abort(true);
            try {
                Artisan::call('macro:sync-daily', ['--history' => 30]);
            } catch (\Throwable $e) {
                Log::warning('Data makro gagal ditarik dari Admin: '.mb_substr(KunciApi::samarkan($e->getMessage()), 0, 200));
            } finally {
                Cache::forget(self::TARIK.':jalan');
            }
        })->afterResponse();
        $this->balasan['mulai'] = $mulai;
        $this->sasaran[] = 'semua sumber';
    }

    /** Sumber yang butuh izin pemiliknya. Pilihannya menggantikan MAKRO_IZIN begitu pernah disimpan. */
    public function sumber(Request $r): void
    {
        $v = $this->cek($r, ['nyala' => 'present|array|max:20', 'nyala.*' => 'string|in:'.implode(',', array_keys(Kesegaran::PILIHAN))], ['nyala.*' => 'Sumber']);
        $isi = implode(',', array_values(array_intersect(array_keys(Kesegaran::PILIHAN), $v['nyala'])));
        $this->rekam->baris('settings', ['key' => Kesegaran::SETELAN], fn () => Setting::setValue(Kesegaran::SETELAN, $isi));
        $this->sasaran[] = 'nyala: '.($isi ?: 'tidak ada');
        $this->balasan['sumber'] = $this->daftarSumber();
    }

    private function daftarSumber(): array
    {
        $nyala = Kesegaran::izin();

        return collect(Kesegaran::PILIHAN)->map(fn ($x, $id) => ['id' => $id, 'nama' => $x[0], 'isi' => $x[1], 'nyala' => in_array($id, $nyala, true), 'kunci' => $x[2] ? KunciApi::nilai($x[2]) !== '' : null])->values()->all();
    }

    /* ---------- Kalender ---------- */

    public function jadwal(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'nullable|integer', 'wilayah' => 'required|in:domestik,global', 'tanggal' => 'required|date_format:Y-m-d', 'jam' => 'nullable|string|max:16', 'nama' => 'required|string|max:160', 'periode' => 'nullable|string|max:48', 'dampak' => 'required|in:high,med,low', 'aktual' => 'nullable|string|max:48', 'perkiraan' => 'nullable|string|max:48', 'lalu' => 'nullable|string|max:48', 'sumber' => 'required|string|max:120'],
            ['nama' => 'Nama rilis', 'sumber' => 'Sumber', 'wilayah' => 'Wilayah', 'dampak' => 'Dampak', 'jam' => 'Jam', 'periode' => 'Periode', 'aktual' => 'Hasil', 'perkiraan' => 'Perkiraan', 'lalu' => 'Angka sebelumnya']);
        $isi = ['region' => $v['wilayah'], 'event_date' => $v['tanggal'], 'time_wib' => $v['jam'] ?? null, 'event_name' => $v['nama'], 'period_label' => $v['periode'] ?? null, 'impact' => $v['dampak'], 'actual' => $v['aktual'] ?? null, 'forecast' => $v['perkiraan'] ?? null, 'previous' => $v['lalu'] ?? null, 'source' => $v['sumber']];
        if (! empty($v['id'])) {
            $x = $this->satuJadwal((int) $v['id']);
            $this->rekam->baris('macro_calendar', ['id' => $x->id], fn () => $this->lama(MacroController::class, 'updateCalendar', $isi, ['calendar' => $x], [], 'PUT'));
            $id = $x->id;
        } else {
            $this->lama(MacroController::class, 'storeCalendar', $isi);
            $id = (int) DB::getPdo()->lastInsertId();
            $this->rekam->catatan[] = ['t' => 'macro_calendar', 'w' => ['id' => $id], 'lama' => null, 'baru' => ['event_name' => $v['nama']]];
        }
        $this->sasaran[] = 'jadwal '.$id;
        $this->balasan['baris'] = $this->barisJadwal(DB::table('macro_calendar')->where('id', $id)->first());
    }

    public function jadwalHapus(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer']);
        foreach ($v['ids'] as $id) {
            $this->lama(MacroController::class, 'destroyCalendar', [], ['calendar' => $this->satuJadwal((int) $id)], [], 'DELETE');
            $this->sasaran[] = 'jadwal '.$id;
        }
    }

    private function satuJadwal(int $id): MacroCalendar
    {
        return MacroCalendar::query()->lockForUpdate()->find($id) ?? throw new Tolak('Jadwalnya nggak ketemu. Muat ulang data dulu.');
    }
}
