<?php

namespace App\Services\Honor;

use App\Services\Cms\DasborData;
use App\Services\Cms\Tulisan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Membaca catatan honor buat dashboard admin dan halaman mitra. Mitra cuma menerima miliknya sendiri, tanpa nama atau angka mitra lain. */
class RekapHonor
{
    public const TAHAP = [
        'belum' => 'Belum dinilai', 'dinilai' => 'Sedang dinilai', 'revisi' => 'Revisi diminta', 'ditolak' => 'Ditolak', 'tayang' => 'Disetujui, belum tayang', 'hitung' => 'Menghitung pembaca',
        'saldo' => 'Masuk saldo', 'siap' => 'Siap ditransfer', 'dibayar' => 'Sudah dibayar',
    ];

    /** Target keputusan QC dalam hari kerja, pedoman halaman 9 */
    public const HARI_QC = 3;

    public function __construct(private HonorMitra $honor) {}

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
        $ada = $rows->pluck('id')->flip();
        foreach ($nilai as $k => $n) {
            if (! isset($ada[$k])) {
                $rows->push(['id' => $k, 'j' => $n->jenis, 'judul' => $n->judul, 'kunci' => $n->user_id, 'nama' => $n->nama_mitra, 'st' => 'hilang', 'url' => null, 'masuk' => (string) $n->diterima_at, 'tayang' => null]);
            }
        }

        return $rows->map(fn ($t) => $t + ['n' => $n = $nilai[$t['id']] ?? null, 'tahap' => $this->tahap($t, $n)])->sortByDesc('masuk')->values();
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

    /** Saldo satu mitra per jenis: yang sudah dihitung ambang, yang masih menunggu, dan yang sudah dibayar */
    public function saldo(Collection $tulisan): array
    {
        $o = [];
        foreach (['r', 'a'] as $j) {
            $l = $tulisan->where('j', $j);
            $jml = fn (string ...$t) => $l->whereIn('tahap', $t);
            [$n, $ambang] = AturanHonor::ambangSaldo($j, $jml('saldo')->pluck('n'), $this->semuaAturan ??= DB::table('honor_aturan')->get());
            $o[$j] = ['ambang' => $ambang, 'n' => $n, 'saldo' => (int) $jml('saldo')->sum(fn ($x) => $x['n']->honor), 'kurang' => max(0, $ambang - $n), 'nunggu' => $jml('tayang', 'hitung')->count(), 'belum' => $jml('belum', 'dinilai', 'revisi')->count(),
                'siap' => (int) $jml('siap')->sum(fn ($x) => $x['n']->honor), 'dibayar' => (int) $jml('dibayar')->sum(fn ($x) => $x['n']->honor), 'nDibayar' => $jml('dibayar')->count()];
        }

        return $o;
    }

    private ?Collection $aturan = null;

    private ?string $mulaiSistem = null;

    private ?Collection $semuaAturan = null;

    private function pada(string $jenis, $waktu): ?object
    {
        return AturanHonor::pada($jenis, $waktu, $this->aturan ??= AturanHonor::semua());
    }

    private function perkiraan(object $n): ?array
    {
        $a = $this->honor->aturan($n);
        if (! $n->terbit_at || ! AturanHonor::pakaiPembaca($a, (bool) $n->khusus)) {
            return null;
        }
        // Peringkat sementara membaca catatan tayangan semua tulisan pembandingnya, jadi hasilnya disimpan sepuluh menit
        $e = Cache::remember("honor:sementara:$n->id:$n->terbit_at:$n->pembaca_koreksi", 600, fn () => $this->honor->hitungPembaca($n, $a, true));

        return ['pembaca' => $e['pembaca'], 'link' => $e['pembaca_link'], 'peringkat' => $e['peringkat'], 'peserta' => $e['peserta'], 'skor' => $e['skor_pembaca'], 'hPembaca' => $e['honor_pembaca'], 'honor' => AturanHonor::total($a, (int) $n->honor_mutu, $e['honor_pembaca']), 'selesai' => Carbon::parse($n->terbit_at)->addDays((int) $a->hari)->toDateTimeString()];
    }

    private static function aturanRingkas(object $a): array
    {
        return ['id' => (int) $a->id, 'j' => $a->jenis, 'ambang' => (int) $a->ambang, 'tarif' => AturanHonor::tarif($a), 'khusus' => $a->khusus === null ? null : (int) $a->khusus, 'khususDihitung' => (bool) $a->khusus_dihitung, 'pembaca' => (int) $a->pembaca_maks, 'skor' => AturanHonor::skorPeringkat($a), 'minimal' => (int) $a->minimal, 'hari' => (int) $a->hari, 'jendela' => (int) $a->jendela, 'mesin' => [(int) $a->mesin_tulisan, (int) $a->mesin_menit], 'usulan' => (bool) $a->usulan];
    }

    /* ---------- Dashboard ---------- */

    /** Satu tulisan buat formulir nilai */
    public function kirim(array $t, DasborData $d): array
    {
        $n = $t['n'];
        $o = ['id' => $t['id'], 'j' => $t['j'], 'judul' => $t['judul'], 'kunci' => $t['kunci'], 'nama' => $t['nama'], 'st' => $t['st'], 'url' => $t['url'], 'masuk' => $d->hari($t['masuk']), 'tahap' => $t['tahap'], 'tayang' => $d->hari($n->terbit_at ?? $t['tayang'])];
        if ($t['masuk'] && in_array($t['st'], Tulisan::MENUNGGU) && in_array($t['tahap'], ['belum', 'dinilai'])) {
            $o['target'] = $d->hari(HonorMitra::hariKerja(Carbon::parse($t['masuk']), self::HARI_QC));
        }
        if (empty($t['tim']) && $t['st'] === 'published' && $t['tayang'] && in_array($t['tahap'], ['belum', 'dinilai', 'revisi']) && (string) $t['tayang'] >= ($this->mulaiSistem ??= (string) DB::table('honor_aturan')->min('created_at'))) {
            $o['tanpaNilai'] = true; // tayang lewat jalur yang tidak melewati penjaga nilai
        }
        if (! $n) {
            return $o + ['aturan' => ($a = $this->pada($t['j'], $t['masuk'])) ? (int) $a->id : null];
        }
        $kira = $t['tahap'] === 'hitung' ? $this->perkiraan($n) : null;

        return $o + [
            'no' => (int) $n->id, 'rev' => HonorMitra::rev($n), 'aturan' => (int) $n->aturan_id, 'aturanAsli' => $this->pada($n->jenis, $n->diterima_at)?->id, 'khusus' => (bool) $n->khusus, 'ketKhusus' => $n->khusus_catatan, 'akurasi' => $n->akurasi, 'analisis' => $n->analisis, 'originalitas' => $n->originalitas, 'penyajian' => $n->penyajian, 'kualitas' => $n->kualitas,
            'gate' => json_decode((string) $n->gate, true) ?: (object) [], 'kekuatan' => (string) $n->kekuatan, 'perbaikan' => (string) $n->perbaikan, 'catatan' => (string) $n->catatan, 'putaran' => (int) $n->putaran, 'final' => (bool) $n->perbaikan_final,
            'dikoreksi' => $n->pembaca_koreksi !== null, 'setuju' => $d->hari($n->disetujui_at), 'versi' => $n->versi_sha ? substr($n->versi_sha, 0, 12) : null, 'mutu' => $n->honor_mutu, 'pembaca' => $n->pembaca, 'link' => $n->pembaca_link, 'peringkat' => $n->peringkat, 'peserta' => $n->peserta, 'skor' => $n->skor_pembaca, 'hPembaca' => $n->honor_pembaca, 'honor' => $n->honor,
            'tanda' => json_decode((string) $n->tanda, true) ?: [], 'selesai' => $d->hari($n->final_at ?? $kira['selesai'] ?? null), 'kira' => $kira, 'batch' => $n->batch_id, 'periode' => $n->periode, 'transfer' => $d->hari($n->tanggal_transfer),
        ];
    }

    /** Nilai tiap tulisan mitra, ikut data utama dashboard supaya panel review langsung tahu keadaannya. Dibaca admin dan tim internal. */
    public function untukReview(DasborData $d): array
    {
        return [
            'nilai' => $this->tulisan()->map(fn ($t) => $this->kirim($t, $d))->keyBy('id')->all(),
            'aturan' => DB::table('honor_aturan')->orderBy('id')->get()->map(fn ($a) => self::aturanRingkas($a) + ['mulai' => $d->hari($a->berlaku_mulai), 'alasan' => (string) $a->alasan])->keyBy('id')->all(),
            'agen' => AgenNilai::keadaan(),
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
            'mitra' => $semua->groupBy('kunci')->map(fn ($l, $k) => ['id' => (string) $k, 'no' => $no[$k] ?? null, 'nama' => $l->first()['nama'], 'aktif' => (bool) ($aktif[$k] ?? false)] + $this->saldo($l))->sortBy('nama')->values()->all(),
            'batch' => $batch->map(fn ($b) => ['id' => (string) $b->id, 'j' => $b->jenis, 'kunci' => $b->user_id, 'nama' => $b->nama_mitra, 'periode' => $b->periode, 'jumlah' => (int) $b->jumlah, 'total' => (int) $b->total, 'ambang' => (int) $b->ambang, 'target' => $d->hari($b->target_transfer), 'dibuat' => $d->hari($b->created_at),
                'status' => $b->status, 'transfer' => $d->hari($b->tanggal_transfer), 'ref' => (string) $b->bukti_ref, 'bukti' => $b->bukti_path ? '/admin/cms/honor/bukti/'.$b->id : null])->all(),
            'catatan' => DB::table('honor_catatan')->orderByDesc('id')->limit(300)->get()->map(fn ($c) => ['id' => (string) $c->id, 'objek' => $c->objek, 'no' => (int) $c->objek_id, 'aksi' => $c->aksi, 'alasan' => (string) $c->alasan, 'siapa' => $c->nama_oleh ?: 'Sistem', 'hari' => $d->hari($c->created_at), 'jam' => DasborData::pukul($c->created_at)])->all(),
            'lama' => DB::table('pool_approvals')->orderByDesc('period_year')->orderByDesc('period_month')->get()->map(fn ($p) => ['id' => "$p->period_year-$p->period_month", 'th' => (int) $p->period_year, 'bl' => (int) $p->period_month, 'total' => (float) $p->total, 'rows' => json_decode($p->rows, true)])->all(),
        ];
    }

    /** Rekap satu bulan dengan semua catatan yang diwajibkan pedoman halaman 5, tanpa data rekening */
    public function bulan(string $periode): Collection
    {
        return DB::table('honor_batch as b')->join('honor_nilai as n', 'n.batch_id', '=', 'b.id')->where('b.periode', $periode)->orderBy('b.nama_mitra')->orderBy('b.jenis')->orderBy('n.final_at')
            ->get(['b.id as batch', 'b.jenis', 'b.nama_mitra', 'b.jumlah', 'b.total', 'b.status', 'b.target_transfer', 'b.tanggal_transfer', 'b.bukti_ref', 'b.bukti_path', DB::raw('(select min(p.id) from partners p where p.user_id = b.user_id) as mitra_id'), 'n.tulisan_id', 'n.judul', 'n.kualitas', 'n.honor_mutu', 'n.pembaca', 'n.peringkat', 'n.peserta', 'n.skor_pembaca', 'n.honor_pembaca', 'n.honor', 'n.disetujui_at', 'n.terbit_at', 'n.url', 'n.final_at']);
    }

    /* ---------- Halaman mitra ---------- */

    public function untukMitra(string $userId): array
    {
        $l = $this->tulisan($userId);
        $kode = HonorMitra::kode($userId);
        $dasar = rtrim((string) config('app.url'), '/');

        return [
            'saldo' => $this->saldo($l),
            'tulisan' => $l->map(function ($t) use ($kode, $dasar) {
                $n = $t['n'];
                $buka = $n && in_array($n->status, ['disetujui', 'revisi', 'ditolak']);
                $kira = $t['tahap'] === 'hitung' ? $this->perkiraan($n) : null;

                return [
                    'id' => $t['id'], 'jenis' => $t['j'], 'judul' => $t['judul'], 'url' => $t['url'], 'link' => $t['url'] ? $dasar.$t['url'].'?m='.$kode : null, 'tahap' => $t['tahap'], 'label' => self::TAHAP[$t['tahap']], 'masuk' => $t['masuk'], 'tayang' => $n->terbit_at ?? $t['tayang'], 'putaran' => (int) ($n->putaran ?? 0),
                ] + ($buka ? [
                    'kekuatan' => $n->kekuatan, 'perbaikan' => $n->perbaikan,
                    'alasan' => $n->status === 'ditolak' ? DB::table('honor_catatan')->where(['objek' => 'nilai', 'objek_id' => $n->id, 'aksi' => 'tolak'])->orderByDesc('id')->value('alasan') : null,
                ] : []) + ($n && $n->status === 'disetujui' ? [
                    'khusus' => (bool) $n->khusus, 'skor' => ['akurasi' => $n->akurasi, 'analisis' => $n->analisis, 'originalitas' => $n->originalitas, 'penyajian' => $n->penyajian], 'nilai' => $n->kualitas, 'disetujui' => $n->disetujui_at, 'versi' => substr((string) $n->versi_sha, 0, 12), 'honorMutu' => $n->honor_mutu, 'honorPembaca' => $n->honor_pembaca, 'honor' => $n->honor,
                    'pembaca' => $n->pembaca ?? $kira['pembaca'] ?? null, 'skorPembaca' => $n->skor_pembaca ?? $kira['skor'] ?? null, 'dariLink' => $n->pembaca_link ?? $kira['link'] ?? null, 'peringkat' => $n->peringkat ?? $kira['peringkat'] ?? null, 'peserta' => $n->peserta ?? $kira['peserta'] ?? null, 'selesai' => $n->final_at ?? $kira['selesai'] ?? null, 'kira' => $kira['honor'] ?? null, 'periode' => $n->periode, 'transfer' => $n->tanggal_transfer,
                ] : []);
            })->all(),
            'batch' => DB::table('honor_batch')->where('user_id', $userId)->orderByDesc('periode')->get()->map(fn ($b) => ['id' => $b->id, 'jenis' => $b->jenis, 'periode' => $b->periode, 'jumlah' => $b->jumlah, 'total' => (int) $b->total, 'status' => $b->status, 'target' => $b->target_transfer, 'transfer' => $b->tanggal_transfer, 'ref' => $b->bukti_ref])->all(),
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
