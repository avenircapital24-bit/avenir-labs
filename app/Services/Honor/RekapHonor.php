<?php

namespace App\Services\Honor;

use App\Services\Cms\DasborData;
use App\Services\Cms\Tulisan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Membaca catatan honor buat dashboard admin dan halaman mitra. Mitra cuma menerima miliknya sendiri, tanpa nama atau angka mitra lain. */
class RekapHonor
{
    public const TAHAP = [
        'belum' => 'Belum dinilai', 'dinilai' => 'Sedang dinilai', 'revisi' => 'Revisi diminta', 'ditolak' => 'Ditolak', 'tayang' => 'Disetujui, belum tayang', 'hitung' => 'Menunggu dikunci',
        'saldo' => 'Masuk saldo', 'siap' => 'Siap ditransfer', 'dibayar' => 'Sudah dibayar',
    ];

    /** Target keputusan QC dalam hari kerja, pedoman halaman 9 */
    public const HARI_QC = 3;

    public function __construct(private DanaPembaca $dana) {}

    /** Semua tulisan mitra yang sudah dikirim, dengan nilainya kalau ada. Baris yang tulisannya sudah dihapus tetap ikut. */
    public function tulisan(?string $userId = null): Collection
    {
        $nilai = DB::table('honor_nilai as n')->leftJoin('honor_batch as b', 'b.id', '=', 'n.batch_id')->when($userId, fn ($q) => $q->where('n.user_id', $userId))
            ->get(['n.*', 'b.status as batch_status', 'b.periode', 'b.tanggal_transfer'])->keyBy(fn ($n) => $n->jenis.$n->tulisan_id);
        $kirim = DB::table('honor_kirim')->get()->mapWithKeys(fn ($k) => [$k->jenis.$k->tulisan_id => (string) $k->dikirim_at]);
        $tim = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->whereIn('roles.name', ['admin', 'tim_internal'])->pluck('model_id')->flip();
        $status = ['published', 'scheduled', 'rejected', ...Tulisan::MENUNGGU];
        $rows = collect();
        foreach (['r' => ['research', 'author_id', 't.created_at'], 'a' => ['articles', 'user_id', 't.published_at']] as $j => [$tabel, $penulis, $tayang]) {
            $rows = $rows->concat(DB::table("$tabel as t")->join('partners as p', 'p.user_id', '=', "t.$penulis")->leftJoin('users as u', 'u.id', '=', "t.$penulis")->whereIn('t.status', $status)->when($userId, fn ($q) => $q->where("t.$penulis", $userId))
                ->selectRaw("t.id, t.title, t.slug, t.status, t.created_at, t.first_published_at, t.$penulis as penulis, u.name as nama, coalesce(t.first_published_at, $tayang, t.created_at) as tayang".($j === 'a' ? ', t.published_at' : ''))->distinct()->get()
                ->map(fn ($t) => ['id' => $j.$t->id, 'j' => $j, 'judul' => (string) $t->title, 'kunci' => $t->penulis, 'nama' => $t->nama ?: 'Mitra', 'st' => $t->status, 'url' => $t->status === 'published' ? ($j === 'a' ? '/artikel/' : '/katalog/').$t->slug : null, 'masuk' => HonorMitra::tanggalKirim($j, $t, $kirim[$j.$t->id] ?? ''), 'tim' => isset($tim[$t->penulis]), 'tayang' => $t->status === 'published' ? (string) $t->tayang : null]));
        }
        $bagi = DB::table('honor_dana_bagi as d')->leftJoin('honor_batch as b', 'b.id', '=', 'd.batch_id')->when($userId, fn ($q) => $q->where('d.user_id', $userId))->whereNotNull('d.honor')->orderByDesc('d.periode')
            ->get(['d.*', 'b.status as batch_status', 'b.periode as batch_periode'])->groupBy(fn ($d) => $d->jenis.$d->tulisan_id);
        $ada = $rows->pluck('id')->flip();
        // Yang tidak ada di daftar: sedang diturunkan jadi draf, atau sudah dihapus
        $masih = [];
        foreach ($nilai->keys()->concat($bagi->keys())->unique()->reject(fn ($k) => isset($ada[$k]))->groupBy(fn ($k) => $k[0]) as $j => $l) {
            $masih += DB::table(HonorMitra::KOLOM[$j]['tabel'])->whereIn('id', $l->map(fn ($k) => substr($k, 1)))->pluck('id')->mapWithKeys(fn ($id) => [$j.$id => true])->all();
        }
        foreach ($nilai as $k => $n) {
            if (! isset($ada[$k])) {
                $rows->push(['id' => $k, 'j' => $n->jenis, 'judul' => $n->judul, 'kunci' => $n->user_id, 'nama' => $n->nama_mitra, 'st' => 'hilang', 'url' => null, 'masuk' => (string) $n->diterima_at, 'tayang' => null, 'dihapus' => ! isset($masih[$k])]);
            }
        }

        foreach ($bagi as $k => $l) {
            if (! isset($ada[$k]) && ! isset($nilai[$k])) {
                $rows->push(['id' => $k, 'j' => $l[0]->jenis, 'judul' => $l[0]->judul, 'kunci' => $l[0]->user_id, 'nama' => $l[0]->nama_mitra, 'st' => 'hilang', 'url' => null, 'masuk' => null, 'tayang' => null, 'dihapus' => ! isset($masih[$k])]);
            }
        }

        return $rows->map(fn ($t) => $t + ['n' => $n = $nilai[$t['id']] ?? null, 'tahap' => $this->tahap($t, $n), 'dana' => $bagi[$t['id']] ?? collect()])->sortByDesc('masuk')->values();
    }

    private function tahap(array $t, ?object $n): string
    {
        if (! $n || $n->status === 'baru') {
            return 'belum';
        }
        if ($n->status !== 'disetujui') {
            return $n->status;
        }
        if ($n->batch_id) {
            return $n->batch_status === 'dibayar' ? 'dibayar' : 'siap';
        }

        return $t['st'] !== 'published' ? 'tayang' : ($n->final_at ? 'saldo' : 'hitung');
    }

    /** saldo, tahan (tulisannya sedang tidak tayang), hangus (tulisannya dihapus atau ditolak, jadi tidak akan dibayar), siap, atau dibayar */
    private static function keadaanDana(array $t, object $d): string
    {
        return match (true) {
            (bool) $d->batch_id => $d->batch_status === 'dibayar' ? 'dibayar' : 'siap',
            ! empty($t['dihapus']) || $t['tahap'] === 'ditolak' => 'hangus',
            $t['st'] !== 'published' => 'tahan',
            default => 'saldo',
        };
    }

    /** Bagian dana pembaca satu tulisan, dijumlah menurut keadaannya */
    private static function danaTulisan(array $t): array
    {
        $o = ['saldo' => 0, 'tahan' => 0, 'hangus' => 0, 'siap' => 0, 'dibayar' => 0];
        foreach ($t['dana'] as $d) {
            $o[self::keadaanDana($t, $d)] += (int) $d->honor;
        }

        return $o;
    }

    /** Saldo satu mitra per jenis: honor mutu dan bagian dana pembaca yang sudah terkunci, yang masih menunggu, dan yang sudah dibayar */
    public function saldo(Collection $tulisan): array
    {
        $o = [];
        foreach (['r', 'a'] as $j) {
            $l = $tulisan->where('j', $j);
            $jml = fn (string ...$t) => $l->whereIn('tahap', $t);
            $dana = $l->map(fn ($t) => self::danaTulisan($t) + ['no' => (int) substr($t['id'], 1)]);
            [$n, $ambang] = AturanHonor::ambangSaldo($j, $jml('saldo')->pluck('n'), $dana->where('saldo', '>', 0)->pluck('no'), $this->semuaAturan ??= DB::table('honor_aturan')->get());
            $mutu = fn (string $t) => (int) $jml($t)->sum(fn ($x) => $x['n']->honor);
            $o[$j] = ['ambang' => $ambang, 'n' => $n, 'saldo' => $mutu('saldo') + $dana->sum('saldo'), 'pembaca' => $dana->sum('saldo'), 'tahan' => $dana->sum('tahan'), 'kurang' => max(0, $ambang - $n), 'nunggu' => $jml('tayang', 'hitung')->filter(fn ($t) => empty($t['dihapus']))->count(), 'belum' => $jml('belum', 'dinilai', 'revisi')->count(),
                'siap' => $mutu('siap') + $dana->sum('siap'), 'dibayar' => $mutu('dibayar') + $dana->sum('dibayar'), 'nDibayar' => $l->filter(fn ($t) => $t['tahap'] === 'dibayar')->count()];
        }

        return $o;
    }

    /** Masih ada honor yang bisa atau akan dibayar. Yang tulisannya sudah dihapus atau ditolak tidak ikut. */
    public function belumLunas(string $userId): bool
    {
        return collect($this->saldo($this->tulisan($userId)))->contains(fn ($s) => $s['saldo'] || $s['siap'] || $s['tahan'] || $s['nunggu']);
    }

    private ?Collection $aturan = null;

    private ?string $mulaiSistem = null;

    private ?Collection $semuaAturan = null;

    private function pada(string $jenis, $waktu): ?object
    {
        return AturanHonor::pada($jenis, $waktu, $this->aturan ??= AturanHonor::semua());
    }

    private ?array $perkiraan = null;

    /** Perkiraan bulan ini, dibaca sekali per permintaan. Kosong kalau dana pembacanya belum mulai. 'per' = rincian per tulisan. */
    private function perkiraan(): array
    {
        return $this->perkiraan ??= ($p = $this->dana->perkiraan()) ? $p + ['per' => array_column($p['tulisan'], null, 'id')] : ['per' => [], 'nominal' => null];
    }

    private function kini(string $id): ?array
    {
        $p = $this->perkiraan();
        $x = $p['per'][$id] ?? null;

        return $x ? ['pembaca' => $x['pembaca'], 'sistem' => $x['sistem'], 'link' => $x['link'], 'dikoreksi' => $x['dikoreksi'], 'tanda' => $x['tanda'], 'honor' => $p['nominal'] === null ? null : $x['honor']] : null;
    }

    private static function aturanRingkas(object $a): array
    {
        return ['id' => (int) $a->id, 'j' => $a->jenis, 'ambang' => (int) $a->ambang, 'tarif' => AturanHonor::tarif($a), 'khusus' => $a->khusus === null ? null : (int) $a->khusus, 'khususDihitung' => (bool) $a->khusus_dihitung, 'minimal' => (int) $a->minimal, 'usulan' => (bool) $a->usulan];
    }

    /* ---------- Dashboard ---------- */

    /** Satu tulisan buat formulir nilai */
    public function kirim(array $t, DasborData $d): array
    {
        $n = $t['n'];
        $o = ['id' => $t['id'], 'j' => $t['j'], 'judul' => $t['judul'], 'kunci' => $t['kunci'], 'nama' => $t['nama'], 'st' => $t['st'], 'url' => $t['url'], 'masuk' => $d->hari($t['masuk']), 'tahap' => $t['tahap'], 'tayang' => $d->hari($n->terbit_at ?? $t['tayang'])];
        if ($k = $this->kini($t['id'])) {
            $o['kini'] = $k;
        }
        if ($t['dana']->isNotEmpty()) {
            $o['dana'] = $t['dana']->map(fn ($x) => ['periode' => $x->periode, 'pembaca' => (int) ($x->koreksi ?? $x->pembaca), 'honor' => (int) $x->honor, 'batch' => $x->batch_id, 'cair' => $x->batch_periode, 'k' => self::keadaanDana($t, $x)])->all();
        }
        if ($t['masuk'] && in_array($t['st'], Tulisan::MENUNGGU) && in_array($t['tahap'], ['belum', 'dinilai'])) {
            $o['target'] = $d->hari(HonorMitra::hariKerja(Carbon::parse($t['masuk']), self::HARI_QC));
        }
        if (empty($t['tim']) && $t['st'] === 'published' && $t['tayang'] && in_array($t['tahap'], ['belum', 'dinilai', 'revisi']) && (string) $t['tayang'] >= ($this->mulaiSistem ??= (string) DB::table('honor_aturan')->min('created_at'))) {
            $o['tanpaNilai'] = true; // tayang lewat jalur yang tidak melewati penjaga nilai
        }
        if (! $n) {
            return $o + ['aturan' => ($a = $this->pada($t['j'], $t['masuk'])) ? (int) $a->id : null];
        }

        return $o + [
            'no' => (int) $n->id, 'rev' => HonorMitra::rev($n), 'aturan' => (int) $n->aturan_id, 'aturanAsli' => $this->pada($n->jenis, $n->diterima_at)?->id, 'khusus' => (bool) $n->khusus, 'ketKhusus' => $n->khusus_catatan, 'akurasi' => $n->akurasi, 'analisis' => $n->analisis, 'originalitas' => $n->originalitas, 'penyajian' => $n->penyajian, 'kualitas' => $n->kualitas,
            'gate' => json_decode((string) $n->gate, true) ?: (object) [], 'kekuatan' => (string) $n->kekuatan, 'perbaikan' => (string) $n->perbaikan, 'catatan' => (string) $n->catatan, 'putaran' => (int) $n->putaran, 'final' => (bool) $n->perbaikan_final,
            'setuju' => $d->hari($n->disetujui_at), 'versi' => $n->versi_sha ? substr($n->versi_sha, 0, 12) : null, 'mutu' => $n->honor_mutu, 'honor' => $n->honor, 'selesai' => $d->hari($n->final_at), 'batch' => $n->batch_id, 'periode' => $n->periode, 'transfer' => $d->hari($n->tanggal_transfer),
        ];
    }

    /** Nilai tiap tulisan mitra, ikut data utama dashboard supaya panel review langsung tahu keadaannya. Dibaca admin dan tim internal. */
    public function untukReview(DasborData $d): array
    {
        return [
            'nilai' => $this->tulisan()->map(fn ($t) => $this->kirim($t, $d))->keyBy('id')->all(),
            'aturan' => DB::table('honor_aturan')->orderBy('id')->get()->map(fn ($a) => self::aturanRingkas($a) + ['mulai' => $d->hari($a->berlaku_mulai), 'alasan' => (string) $a->alasan])->keyBy('id')->all(),
            'agen' => AgenNilai::keadaan(),
            'dana' => ['mulai' => ($s = DanaPembaca::setelan())->mulai, 'bulan' => DanaPembaca::kini(), 'jalan' => DanaPembaca::jalan($s), 'kosong' => $s->mulai !== null && DB::table('honor_dana')->where('periode', max($s->mulai, DanaPembaca::kini()))->value('nominal') === null],
            'aturanKini' => array_map(fn ($j) => AturanHonor::pada($j, now())?->id, ['r' => 'r', 'a' => 'a']),
            'aturanNanti' => array_map(fn ($j) => AturanHonor::menunggu($j)?->id, ['r' => 'r', 'a' => 'a']),
        ];
    }

    /** Halaman Honor Mitra, khusus admin */
    public function halaman(DasborData $d): array
    {
        $semua = $this->tulisan();
        $aktif = DB::table('partners')->whereNotNull('user_id')->pluck('is_verified', 'user_id');
        $no = DB::table('partners')->whereNotNull('user_id')->pluck('id', 'user_id');
        $batch = DB::table('honor_batch')->orderByDesc('periode')->orderBy('nama_mitra')->get();

        return [
            'dana' => $this->danaAdmin($d),
            'mitra' => $semua->groupBy('kunci')->map(fn ($l, $k) => ['id' => (string) $k, 'no' => $no[$k] ?? null, 'nama' => $l->first()['nama'], 'aktif' => (bool) ($aktif[$k] ?? false)] + $this->saldo($l))->sortBy('nama')->values()->all(),
            'batch' => $batch->map(fn ($b) => ['id' => (string) $b->id, 'j' => $b->jenis, 'kunci' => $b->user_id, 'nama' => $b->nama_mitra, 'periode' => $b->periode, 'jumlah' => (int) $b->jumlah, 'total' => (int) $b->total, 'dana' => (int) $b->dana, 'ambang' => (int) $b->ambang, 'target' => $d->hari($b->target_transfer), 'dibuat' => $d->hari($b->created_at),
                'status' => $b->status, 'transfer' => $d->hari($b->tanggal_transfer), 'ref' => (string) $b->bukti_ref, 'bukti' => $b->bukti_path ? '/admin/cms/honor/bukti/'.$b->id : null])->all(),
            'catatan' => DB::table('honor_catatan')->orderByDesc('id')->limit(300)->get()->map(fn ($c) => ['id' => (string) $c->id, 'objek' => $c->objek, 'no' => (int) $c->objek_id, 'aksi' => $c->aksi, 'tulisan' => $c->aksi === 'dana.koreksi' ? json_decode((string) $c->sesudah, true)['tulisan'] ?? null : null, 'alasan' => (string) $c->alasan, 'siapa' => $c->nama_oleh ?: 'Sistem', 'hari' => $d->hari($c->created_at), 'jam' => DasborData::pukul($c->created_at)])->all(),
            'lama' => DB::table('pool_approvals')->orderByDesc('period_year')->orderByDesc('period_month')->get()->map(fn ($p) => ['id' => "$p->period_year-$p->period_month", 'th' => (int) $p->period_year, 'bl' => (int) $p->period_month, 'total' => (float) $p->total, 'rows' => json_decode($p->rows, true)])->all(),
        ];
    }

    /** Dana pembaca: setelan, bulan yang jalan, bulan yang sudah ditutup, dan usulan nominalnya */
    private function danaAdmin(DasborData $d): array
    {
        $s = DanaPembaca::setelan();
        $kini = DanaPembaca::kini();
        $bagian = fn (object $b, string $j) => ['masuk' => (int) $b->{"masuk_$j"}, 'dibagi' => (int) $b->{"dibagi_$j"}, 'sisa' => (int) $b->{"sisa_$j"}, 'pembaca' => (int) $b->{"pembaca_$j"}, 'dana' => (int) $b->{"dibagi_$j"} + (int) $b->{"sisa_$j"}];
        $isi = DB::table('honor_dana')->orderByDesc('periode')->get();
        $awal = max($s->mulai ?? $kini, $kini);

        return [
            'setelan' => ['mulai' => $s->mulai, 'porsi' => (int) $s->porsi_riset, 'batas' => (int) $s->batas_tulisan, 'persen' => (int) $s->persen_usulan, 'mesin' => [(int) $s->mesin_tulisan, (int) $s->mesin_menit]],
            'jalan' => DanaPembaca::jalan($s), 'awal' => $awal, 'maks' => DanaPembaca::MAKS, 'depan' => DanaPembaca::DI_DEPAN,
            'kini' => $this->dana->perkiraan(),
            'nanti' => $isi->whereNull('ditutup_at')->sortBy('periode')->map(fn ($b) => ['periode' => $b->periode, 'nominal' => $b->nominal === null ? null : (int) $b->nominal])->values()->all(),
            'lalu' => $isi->whereNotNull('ditutup_at')->map(fn ($b) => ['id' => $b->periode, 'nominal' => $b->nominal === null ? null : (int) $b->nominal, 'porsi' => (int) $b->porsi_riset, 'batas' => (int) $b->batas_tulisan, 'ditutup' => $d->hari($b->ditutup_at), 'r' => $bagian($b, 'r'), 'a' => $bagian($b, 'a')])->values()->all(),
            'usulan' => DanaPembaca::usulan($kini, $s),
        ];
    }

    /** Rekap satu bulan dengan semua catatan yang diwajibkan pedoman halaman 5, tanpa data rekening. Honor mutu dan bagian dana pembaca satu tulisan digabung jadi satu baris. */
    public function bulan(string $periode): Collection
    {
        $dana = DB::table('honor_dana_bagi as d')->join('honor_batch as b', 'b.id', '=', 'd.batch_id')->where('b.periode', $periode)->orderBy('d.periode')->get(['d.*'])->groupBy(fn ($d) => $d->batch_id.$d->jenis.$d->tulisan_id);
        $mutu = DB::table('honor_nilai')->whereNotNull('batch_id')->get()->keyBy(fn ($n) => $n->batch_id.$n->jenis.$n->tulisan_id);
        $o = collect();
        foreach (DB::table('honor_batch as b')->where('periode', $periode)->orderBy('nama_mitra')->orderBy('jenis')->get(['b.*', DB::raw('(select min(p.id) from partners p where p.user_id = b.user_id) as mitra_id')]) as $b) {
            $baris = $mutu->where('batch_id', $b->id)->keys()->concat($dana->keys()->filter(fn ($k) => (int) $dana[$k][0]->batch_id === (int) $b->id))->unique();
            $url = $this->alamat($b->jenis, $dana->flatten(1)->where('batch_id', $b->id)->pluck('tulisan_id')->unique());
            foreach ($baris as $k) {
                [$n, $l] = [$mutu[$k] ?? null, $dana[$k] ?? collect()];
                $honor = (int) ($n->honor ?? 0);
                $o->push((object) ['batch' => $b->id, 'jenis' => $b->jenis, 'nama_mitra' => $b->nama_mitra, 'jumlah' => $b->jumlah, 'total' => $b->total, 'status' => $b->status, 'target_transfer' => $b->target_transfer, 'tanggal_transfer' => $b->tanggal_transfer, 'bukti_ref' => $b->bukti_ref, 'bukti_path' => $b->bukti_path, 'mitra_id' => $b->mitra_id,
                    'judul' => $n->judul ?? $l->last()->judul, 'url' => $n->url ?? $url[(int) ($l->last()->tulisan_id ?? 0)] ?? null, 'kualitas' => $n->kualitas ?? null, 'disetujui_at' => $n->disetujui_at ?? null, 'terbit_at' => $n->terbit_at ?? null, 'honor_mutu' => $n ? $honor : null,
                    'pembaca' => $l->map(fn ($x) => ['periode' => $x->periode, 'pembaca' => (int) ($x->koreksi ?? $x->pembaca), 'honor' => (int) $x->honor])->all(), 'honor_pembaca' => (int) $l->sum('honor'), 'honor' => $honor + (int) $l->sum('honor')]);
            }
        }

        return $o;
    }

    private function alamat(string $jenis, Collection $ids): array
    {
        $k = HonorMitra::KOLOM[$jenis];

        return DB::table($k['tabel'])->whereIn('id', $ids)->where('status', 'published')->pluck('slug', 'id')->map(fn ($s) => $k['url'].$s)->all();
    }

    /* ---------- Halaman mitra ---------- */

    public function untukMitra(string $userId): array
    {
        $l = $this->tulisan($userId);
        $kode = HonorMitra::kode($userId);
        $dasar = rtrim((string) config('app.url'), '/');

        $p = $this->perkiraan();
        $s = DanaPembaca::setelan();

        return [
            'saldo' => $this->saldo($l),
            // Nominal dananya tidak dikirim ke mitra, cuma bagian miliknya sendiri
            'dana' => ['mulai' => $s->mulai, 'jalan' => DanaPembaca::jalan($s), 'bulan' => DanaPembaca::kini(), 'ada' => $p['nominal'] !== null, 'batas' => (int) $s->batas_tulisan,
                'kira' => (int) $l->sum(fn ($t) => $p['per'][$t['id']]['honor'] ?? 0), 'pembaca' => (int) $l->sum(fn ($t) => $p['per'][$t['id']]['pembaca'] ?? 0)],
            'tulisan' => $l->map(function ($t) use ($kode, $dasar) {
                $n = $t['n'];
                $buka = $n && in_array($n->status, ['disetujui', 'revisi', 'ditolak']);
                $k = $this->kini($t['id']);

                return [
                    'id' => $t['id'], 'jenis' => $t['j'], 'judul' => $t['judul'], 'url' => $t['url'], 'link' => $t['url'] ? $dasar.$t['url'].'?m='.$kode : null, 'tahap' => $t['tahap'], 'label' => self::TAHAP[$t['tahap']], 'masuk' => $t['masuk'], 'tayang' => $n->terbit_at ?? $t['tayang'], 'putaran' => (int) ($n->putaran ?? 0),
                    'kini' => $k ? ['pembaca' => $k['pembaca'], 'link' => $k['link'], 'honor' => $k['honor']] : null,
                    'dana' => $t['dana']->map(fn ($x) => ['periode' => $x->periode, 'pembaca' => (int) ($x->koreksi ?? $x->pembaca), 'link' => (int) $x->pembaca_link, 'honor' => (int) $x->honor, 'cair' => $x->batch_periode, 'k' => self::keadaanDana($t, $x)])->all(),
                ] + ($buka ? [
                    'kekuatan' => $n->kekuatan, 'perbaikan' => $n->perbaikan,
                    'alasan' => $n->status === 'ditolak' ? DB::table('honor_catatan')->where(['objek' => 'nilai', 'objek_id' => $n->id, 'aksi' => 'tolak'])->orderByDesc('id')->value('alasan') : null,
                ] : []) + ($n && $n->status === 'disetujui' ? [
                    'khusus' => (bool) $n->khusus, 'skor' => ['akurasi' => $n->akurasi, 'analisis' => $n->analisis, 'originalitas' => $n->originalitas, 'penyajian' => $n->penyajian], 'nilai' => $n->kualitas, 'disetujui' => $n->disetujui_at, 'versi' => substr((string) $n->versi_sha, 0, 12), 'honorMutu' => $n->honor_mutu, 'honor' => $n->honor, 'periode' => $n->periode, 'transfer' => $n->tanggal_transfer,
                ] : []);
            })->all(),
            'batch' => DB::table('honor_batch')->where('user_id', $userId)->orderByDesc('periode')->get()->map(fn ($b) => ['id' => $b->id, 'jenis' => $b->jenis, 'periode' => $b->periode, 'jumlah' => $b->jumlah, 'total' => (int) $b->total, 'dana' => (int) $b->dana, 'status' => $b->status, 'target' => $b->target_transfer, 'transfer' => $b->tanggal_transfer, 'ref' => $b->bukti_ref])->all(),
            'aturan' => array_map(fn ($j) => ($a = AturanHonor::pada($j, now())) ? self::aturanRingkas($a) : null, ['r' => 'r', 'a' => 'a']),
            'nanti' => array_map(fn ($j) => ($a = AturanHonor::menunggu($j)) && $a->berlaku_mulai ? self::aturanRingkas($a) + ['mulai' => $a->berlaku_mulai] : null, ['r' => 'r', 'a' => 'a']),
            'lama' => $this->lama($userId),
        ];
    }

    /** Honor dari pembagian lama yang sudah disetujui, dari dua tabel yang dulu tidak saling tahu. Cuma baris milik mitra ini. */
    private function lama(string $userId): array
    {
        $pool = DB::table('pool_approvals')->get()->map(function ($p) use ($userId) {
            $x = collect(json_decode($p->rows, true))->firstWhere('kunci', $userId);

            return $x ? ['periode' => sprintf('%04d-%02d', $p->period_year, $p->period_month), 'honor' => (int) round($p->total * ($x['persen'] ?? 0))] : null;
        })->filter(fn ($x) => $x && $x['honor'] > 0);
        $payout = DB::table('partner_payouts as o')->join('partner_profiles as f', 'f.id', '=', 'o.partner_id')->join('partner_payout_periods as d', 'd.id', '=', 'o.payout_period_id')->where('f.user_id', $userId)->where('o.payout_amount', '>', 0)
            ->get(['d.period_month', 'o.payout_amount'])->map(fn ($x) => ['periode' => substr((string) $x->period_month, 0, 7), 'honor' => (int) round($x->payout_amount)]);

        return $pool->concat($payout)->sortByDesc('periode')->values()->all();
    }

    /** Dua kartu pendapatan di dashboard mitra: saldo yang belum dibayar dan yang sudah dibayar */
    public function kartu(string $userId): array
    {
        $s = $this->saldo($this->tulisan($userId));

        return [
            'saldo' => $s['r']['saldo'] + $s['a']['saldo'] + $s['r']['siap'] + $s['a']['siap'],
            'dibayar' => $s['r']['dibayar'] + $s['a']['dibayar'] + array_sum(array_column($this->lama($userId), 'honor')),
            'riset' => $s['r'], 'artikel' => $s['a'],
        ];
    }
}
