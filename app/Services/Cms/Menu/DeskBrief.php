<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\DeskBriefController;
use App\Services\Ai\FiturAi;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\OpenRouterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Desk Brief: unggahan data harian, daftar brief, rincian skor, dan narasinya.
 * Semua yang mengubah data tetap lewat DeskBriefController, jadi hitungan skor dan alur unggahnya sama persis.
 */
class DeskBrief extends Modul
{
    public const MENU = 'deskbrief';

    public const AKSI = [
        'brief.update' => ['ubah', true, true],
        'brief.publish' => ['terbitkan', true, true],
        'deskbrief.delete' => ['hapus', true, false],
        'brief.ringkasan' => ['unggahRingkasan', true, false, true],
        'brief.flow' => ['unggahFlow', true, false, true],
        'brief.master' => ['unggahMaster', true, false, true],
        'brief.ihsg' => ['unggahIhsg', true, false, true],
        'brief.pdf' => ['unggahPdf', true, false, true],
        'brief.makro' => ['unggahMakro', true, false, true],
    ];

    /** Baris yang dikirim sekali jalan. Yang lebih lama lewat tombol muat lagi atau pencarian. */
    private const BANYAK = 60;

    private const NARASI = ['title', 'market_read', 'so_what', 'what_to_do'];

    /** Komponen skor regime, lalu isian Panel 4 yang boleh kosong */
    private const SKOR = ['m' => 'momentum_score', 'b' => 'breadth_score', 'f' => 'foreign_score', 's' => 'sector_score', 'v' => 'rupiah_score'];

    private const PANEL = ['fm' => 'flow_momentum_v2_score', 'fe' => 'flow_exhaustion_score', 'rp' => 'reversal_probability', 'ms' => 'market_stress_composite', 'mk' => 'macro_stress', 'fi' => 'flow_internal_stress'];

    private const MAKRO = ['GROWTH_INDONESIA', 'INFLATION_INDONESIA', 'LIQUIDITY_M2', 'FX_FLOW'];

    /** Brief dibaca dari cache publik, jadi dikosongkan tiap ada yang berubah, juga waktu dibatalkan */
    public bool $segarkan = true;

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($id = (int) $request->query('id')) {
            $x = $this->daftar()->where('desk_briefs.id', $id)->first() ?? abort(404);

            return ['row' => $this->baris($x), 'isi' => $this->isi($id)];
        }

        /* Hitung ulang skor satu tanggal dan tampilkan bahannya. Cuma membaca, briefnya nggak berubah. */
        if ($request->filled('simulasi')) {
            $this->cek($request, ['simulasi' => 'required|date_format:Y-m-d|before_or_equal:today']);
            try {
                return array_diff_key($this->lama(DeskBriefController::class, 'runTester', ['date' => $request->query('simulasi')]), ['pesan' => 1]);
            } catch (Tolak $e) {
                report($e);
                abort(422, 'Skor tanggal itu belum bisa dihitung. Biasanya karena data harganya belum lengkap.');
            }
        }

        $cari = trim((string) $request->query('q'));
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';

            return ['rows' => $this->daftar()->where(fn ($q) => $q->where('title', 'like', $pola)->orWhere('st.label', 'like', $pola)->orWhere('desk_briefs.date', 'like', $pola))->limit(100)->get()->map(fn ($x) => $this->baris($x))->all()];
        }

        $q = $this->daftar();
        $sebelum = preg_match('/^(\d{4}-\d\d-\d\d)\.(\d+)$/', (string) $request->query('sebelum'), $m) ? $m : null;
        if ($sebelum) {
            $q->where(fn ($q) => $q->whereDate('desk_briefs.date', '<', $m[1])->orWhere(fn ($q) => $q->whereDate('desk_briefs.date', $m[1])->where('desk_briefs.id', '<', (int) $m[2])));
        }
        $rows = $q->limit(self::BANYAK + 1)->get();
        $batas = null;
        if ($rows->count() > self::BANYAK) {
            $rows->pop();
            $batas = substr((string) $rows->last()->date, 0, 10).'.'.$rows->last()->id;
        }
        $hasil = ['rows' => $rows->map(fn ($x) => $this->baris($x))->all(), 'batas' => $batas];
        if ($sebelum) {
            return $hasil;
        }
        $n = DB::table('desk_briefs')->selectRaw("count(*) as semua, sum(status = 'published') as terbit")->first();

        return $hasil + ['jumlah' => ['semua' => (int) $n->semua, 'terbit' => (int) $n->terbit], 'sumber' => (object) $this->sumber(), 'kini' => now()->hour * 60 + now()->minute,
            'narasiAi' => FiturAi::nyala('desk_brief') && app(OpenRouterService::class)->isConfigured()];
    }

    private function daftar()
    {
        return DB::table('desk_briefs')->leftJoin('market_stance_daily as st', 'st.id', '=', 'desk_briefs.market_stance_id')
            ->orderByDesc('desk_briefs.date')->orderByDesc('desk_briefs.id')
            ->select(['desk_briefs.id', 'desk_briefs.date', 'desk_briefs.title', 'desk_briefs.status', 'desk_briefs.published_at', 'st.id as stance', 'st.score', 'st.label', ...array_map(fn ($k) => 'st.'.$k, [...array_values(self::SKOR), ...array_values(self::PANEL)])]);
    }

    private function baris(object $x): array
    {
        $r = [
            'id' => (string) $x->id, 'day' => $this->data->hari($x->date), 'judul' => (string) $x->title, 'status' => $x->status === 'published' ? 'published' : 'draft',
            'terbit' => $this->data->hari($x->published_at), 'jam' => DasborData::pukul($x->published_at), 'skor' => $x->stance ? (int) $x->score : null, 'label' => (string) $x->label,
        ];
        foreach (self::SKOR as $k => $kolom) {
            $r[$k] = $x->{$kolom} === null ? null : (int) $x->{$kolom};
        }
        foreach (self::PANEL as $k => $kolom) {
            $r[$k] = $x->{$kolom} === null ? null : (float) $x->{$kolom};
        }

        return $r;
    }

    private function isi(int $id): array
    {
        return array_map('strval', (array) DB::table('desk_briefs')->where('id', $id)->first(array_diff(self::NARASI, ['title'])));
    }

    /** Kapan tiap jenis file terakhir masuk. Dibaca sekali jalan lalu disimpan sebentar, dan ikut kosong tiap ada unggahan. */
    private function sumber(): array
    {
        return Cache::remember('cms.deskbrief.sumber.'.now()->toDateString(), now()->addMinutes(5), function () {
            $nama = ['ringkasan_saham' => 'ringkasan', 'foreign_flow_excel' => 'flow', 'csv_upload' => 'ihsg', 'pdf_upload' => 'pdf', 'excel_macro_upload' => 'makro'];
            $hasil = [];
            foreach (DB::table('market_snapshots')->whereIn('source', array_keys($nama))->groupBy('source')->selectRaw('source, max(date) as hari, max(updated_at) as ubah')->get() as $x) {
                $hasil[$nama[$x->source]] = ['day' => $this->data->hari($x->hari), 'ubah' => $this->data->hari($x->ubah), 'jam' => DasborData::pukul($x->ubah)];
            }
            if ($x = DB::table('market_snapshots')->where('symbol_or_metric', 'MASTERLIST_PATH')->orderByDesc('date')->first(['updated_at'])) {
                $hasil['master'] = ['day' => null, 'ubah' => $this->data->hari($x->updated_at), 'jam' => DasborData::pukul($x->updated_at)];
            }
            if (isset($hasil['makro'])) {
                $hasil['makro']['n'] = DB::table('market_snapshots')->whereIn('symbol_or_metric', self::MAKRO)->where('source', 'excel_macro_upload')->count();
            }

            return $hasil;
        });
    }

    /* ---------- Brief ---------- */

    private function brief(int $id): object
    {
        $x = DB::table('desk_briefs')->where('id', $id)->lockForUpdate()->first() ?: throw new Tolak('Briefnya sudah nggak ada. Muat ulang data buat lihat yang terbaru.');
        $this->sasaran[] = 'brief #'.$id.' '.substr((string) $x->date, 0, 10);

        return $x;
    }

    public function ubah(Request $r): void
    {
        $angka = 'nullable|numeric|min:0|max:100';
        $v = $this->cek($r, ['id' => 'required|integer', 'title' => 'nullable|string|max:255', 'market_read' => 'nullable|string', 'so_what' => 'nullable|string', 'what_to_do' => 'nullable|string']
            + array_fill_keys([...array_values(self::SKOR), ...array_values(self::PANEL)], $angka), ['title' => 'Headline'] + array_fill_keys([...array_values(self::SKOR), ...array_values(self::PANEL)], 'Skornya'));
        $b = $this->brief((int) $v['id']);
        $simpan = fn () => $this->lama(DeskBriefController::class, 'update', array_diff_key($v, ['id' => 0]), ['id' => $b->id], [], 'PUT');
        $this->rekam->baris('desk_briefs', ['id' => $b->id], $b->market_stance_id
            ? fn () => $this->rekam->baris('market_stance_daily', ['id' => $b->market_stance_id], $simpan)
            : $simpan);
        $this->balasan = ['row' => $this->baris($this->daftar()->where('desk_briefs.id', $b->id)->first()), 'isi' => $this->isi((int) $b->id)];
    }

    public function terbitkan(Request $r): void
    {
        $b = $this->brief((int) $this->cek($r, ['id' => 'required|integer'])['id']);
        if ($b->status === 'published') {
            throw new Tolak('Brief ini sudah terbit.');
        }
        $this->rekam->baris('desk_briefs', ['id' => $b->id], fn () => $this->lama(DeskBriefController::class, 'publish', [], ['id' => $b->id]));
    }

    public function hapus(Request $r): void
    {
        foreach ($this->cek($r, ['ids' => 'required|array|max:50', 'ids.*' => 'integer'])['ids'] as $id) {
            $b = $this->brief((int) $id);
            $this->lama(DeskBriefController::class, 'destroy', [], ['id' => $b->id], [], 'DELETE');
        }
    }

    /* ---------- Unggahan ---------- */

    /** Isiannya diperiksa dulu di sini supaya pesannya jelas, lalu diproses controller lama. */
    private function unggah(Request $r, string $metode, string $kolom, string $aturan, bool $tanggal = false): void
    {
        $v = $this->cek($r, ['file' => 'required|file|'.$aturan] + ($tanggal ? ['tanggal' => 'required|date_format:Y-m-d'] : []), ['file' => 'File', 'tanggal' => 'Tanggal data']);
        $pesan = (string) $this->lama(DeskBriefController::class, $metode, $tanggal ? ['date' => $v['tanggal']] : [], [], [$kolom => $r->file('file')])['pesan'];
        /* Ringkasan hasil hitungan yang dulu tampil di jendela kecil. Diambil sekali, supaya nggak tertinggal di sesi. */
        $s = $r->session();
        $ringkas = array_filter(['ihsg' => $s->pull('ihsg_trend_summary'), 'breadth' => $s->pull('market_breadth_summary')]);
        $this->balasan = ['hasil' => $pesan, 'ringkas' => (object) $ringkas];
        if (in_array($metode, ['uploadPdf', 'uploadForeignFlow', 'uploadRingkasanSaham'])) {
            $hari = $v['tanggal'] ?? (preg_match('/\d{4}-\d\d-\d\d/', $pesan, $m) ? $m[0] : null);
            $b = $hari ? DB::table('desk_briefs')->whereDate('date', $hari)->orderByDesc('id')->first(['id', 'status', 'so_what', 'what_to_do']) : null;
            $this->balasan['brief'] = ['id' => $b ? (string) $b->id : null, 'day' => $this->data->hari($hari), 'status' => $b?->status, 'kosong' => $b && ! trim(strip_tags($b->so_what.$b->what_to_do))];
        }
        $this->sasaran[] = mb_substr($r->file('file')->getClientOriginalName(), 0, 80).($tanggal ? ' '.$v['tanggal'] : '');
    }

    public function unggahRingkasan(Request $r): void
    {
        $this->unggah($r, 'uploadRingkasanSaham', 'ringkasan_saham', 'mimes:xlsx,xls,csv|max:51200', true);
    }

    public function unggahFlow(Request $r): void
    {
        $this->unggah($r, 'uploadForeignFlow', 'foreign_flow', 'extensions:xlsx,xls|max:51200', true);
    }

    public function unggahMaster(Request $r): void
    {
        $this->unggah($r, 'uploadMasterlist', 'excel_file', 'extensions:xlsx,xls,csv|max:51200');
    }

    public function unggahIhsg(Request $r): void
    {
        $this->unggah($r, 'uploadIhsgCsv', 'csv_file', 'mimes:csv,txt|max:10240');
    }

    public function unggahPdf(Request $r): void
    {
        $this->unggah($r, 'uploadPdf', 'pdf_file', 'mimes:pdf|max:10240');
    }

    public function unggahMakro(Request $r): void
    {
        $this->unggah($r, 'uploadDataMakro', 'file_makro', 'mimes:xlsx,xls,csv|max:20480');
    }
}
