<?php

namespace App\Services\Honor;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dana pembaca bulanan (pedoman v1.3). Admin mengisi nominalnya tiap bulan, lalu dibagi menurut porsi pembaca tiap tulisan mitra.
 * Bulan yang masih jalan cuma perkiraan. Setelah bulannya selesai, tutup() mengunci angkanya dan bagiannya masuk saldo mitra.
 * Pembagiannya sendiri ada di AturanHonor::bagi().
 */
class DanaPembaca
{
    /** Batas nominal sebulan, supaya salah ketik nol langsung ketahuan */
    public const MAKS = 1_000_000_000;

    /** Nominal bisa disiapkan paling jauh sekian bulan ke depan */
    public const DI_DEPAN = 12;

    /** Bukan pembaca: tim Avenir dan sesama mitra */
    private ?Collection $orangDalam = null;

    private array $ramai = [];

    public static function setelan(bool $kunci = false): object
    {
        return DB::table('honor_setelan')->orderBy('id')->when($kunci, fn ($q) => $q->lockForUpdate())->first();
    }

    public static function kini(): string
    {
        return now()->format('Y-m');
    }

    /** Dana pembacanya sudah jalan bulan ini */
    public static function jalan(?object $s = null): bool
    {
        $s ??= self::setelan();

        return $s->mulai !== null && $s->mulai <= self::kini();
    }

    private static function geser(string $periode, int $n = 1): string
    {
        return Carbon::parse($periode.'-01')->addMonths($n)->format('Y-m');
    }

    /* ---------- Hitungan ---------- */

    /**
     * Pembagian satu bulan menurut keadaan sekarang, tanpa menyimpan apa pun.
     *
     * @return array{periode: string, nominal: ?int, porsi: int, batas: int, r: array, a: array, tulisan: array}
     */
    public function hitung(string $periode, ?object $s = null): array
    {
        $s ??= self::setelan();
        $b = DB::table('honor_dana')->where('periode', $periode)->first();
        $lalu = DB::table('honor_dana')->where('periode', '<', $periode)->whereNotNull('ditutup_at')->orderByDesc('periode')->first();
        $nominal = $b?->nominal === null ? null : (int) $b->nominal;
        $riset = intdiv((int) $nominal * (int) $s->porsi_riset, 100);
        $o = ['periode' => $periode, 'nominal' => $nominal, 'porsi' => (int) $s->porsi_riset, 'batas' => (int) $s->batas_tulisan, 'tulisan' => []];
        foreach (['r' => $riset, 'a' => (int) $nominal - $riset] as $j => $baru) {
            $l = $this->pembaca($j, $periode, $s);
            $masuk = (int) ($lalu?->{"sisa_$j"} ?? 0);
            // Nominal kosong berarti bulan itu tidak ada honor pembaca, dan sisa bulan sebelumnya menunggu utuh
            [$bagi, $sisa] = $nominal === null ? [array_fill_keys(array_keys($l), 0), $masuk] : AturanHonor::bagi($masuk + $baru, (int) $s->batas_tulisan, array_column($l, 'pembaca', 'tulisan_id'));
            $o[$j] = ['masuk' => $masuk, 'baru' => $baru, 'dana' => $masuk + $baru, 'pembaca' => array_sum(array_column($l, 'pembaca')), 'dibagi' => array_sum($bagi), 'sisa' => $sisa];
            foreach ($l as $id => $x) {
                $o['tulisan'][] = $x + ['honor' => $bagi[$id]];
            }
        }

        return $o;
    }

    /** Perkiraan bulan yang sedang jalan. Membaca catatan tayangan sebulan, jadi hasilnya disimpan sepuluh menit. Null kalau dananya belum mulai. */
    public function perkiraan(): ?array
    {
        return self::jalan() ? Cache::remember('honor:dana:'.self::kini(), 600, fn () => $this->hitung(self::kini())) : null;
    }

    private static function lupa(): void
    {
        Cache::forget('honor:dana:'.self::kini());
    }

    /**
     * Pembaca sah tiap tulisan mitra di bulan itu. Tulisan tanpa pembaca tidak ikut dikembalikan.
     *
     * @return array<int, array> nomor tulisan => rinciannya
     */
    private function pembaca(string $j, string $periode, object $s): array
    {
        $k = HonorMitra::KOLOM[$j];
        $dari = Carbon::parse($periode.'-01');
        $sampai = $dari->copy()->addMonth();
        $koreksi = DB::table('honor_dana_bagi')->where('periode', $periode)->where('jenis', $j)->whereNotNull('koreksi')->pluck('koreksi', 'tulisan_id');
        $o = [];
        foreach ($this->ikut($j, $sampai, $s)->chunk(500) as $l) {
            foreach ($this->orang($j, $l, $dari, $sampai, $s) as $id => $x) {
                $o[$id] = $x;
            }
            foreach ($l as $id => $t) {
                $x = $o[$id] ?? ['sistem' => 0, 'link' => 0, 'tanda' => []];
                unset($o[$id]);
                if ($x['sistem'] || isset($koreksi[$id])) {
                    $o[$id] = ['id' => $j.$id, 'jenis' => $j, 'tulisan_id' => $id, 'judul' => (string) $t->title, 'url' => $k['url'].$t->slug, 'kunci' => $t->penulis, 'nama' => $t->nama ?: 'Mitra', 'pembaca' => (int) ($koreksi[$id] ?? $x['sistem']), 'dikoreksi' => isset($koreksi[$id])] + $x;
                }
            }
        }

        return $o;
    }

    /**
     * Tulisan mitra yang ikut dana: sedang tayang, nilainya disetujui, atau sudah tayang sebelum dananya mulai dan tidak ditolak.
     * Brief khusus tidak ikut karena honornya tetap. Tulisan akun tim baru ikut kalau nilainya sudah disetujui orang lain.
     */
    private function ikut(string $j, Carbon $sampai, object $s): Collection
    {
        $k = HonorMitra::KOLOM[$j];
        $tayang = $j === 'a' ? 'coalesce(t.first_published_at, t.published_at, t.created_at)' : 'coalesce(t.first_published_at, t.created_at)';
        $tim = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->whereIn('roles.name', ['admin', 'tim_internal'])->pluck('model_id')->flip();
        $mulai = $s->mulai.'-01 00:00:00';

        return DB::table($k['tabel'].' as t')->leftJoin('users as u', 'u.id', '=', 't.'.$k['penulis'])->leftJoin('honor_nilai as h', fn ($q) => $q->on('h.tulisan_id', '=', 't.id')->where('h.jenis', $j))
            ->where('t.status', 'published')->whereExists(fn ($q) => $q->from('partners as p')->whereColumn('p.user_id', 't.'.$k['penulis'])->where(fn ($w) => $w->where('p.is_verified', true)->orWhereNotNull('p.revoked_at'))) // pelamar belum jadi mitra
            ->selectRaw("t.id, t.title, t.slug, t.{$k['penulis']} as penulis, u.name as nama, h.status as nilai, h.khusus, coalesce(h.terbit_at, $tayang) as tayang, h.terbit_at")->orderBy('t.id')->get()
            ->filter(fn ($t) => ! $t->khusus && (string) $t->tayang < $sampai->toDateTimeString() && match ($t->nilai) {
                'disetujui' => true, 'ditolak' => false, default => ! isset($tim[$t->penulis]) && (string) $t->tayang < $mulai,
            })->keyBy('id');
    }

    /** Pembaca unik: akun yang masuk ditambah tamu, masing-masing sekali berapa kali pun dibuka dalam sebulan */
    private function orang(string $j, Collection $tulisan, Carbon $dari, Carbon $sampai, object $s): array
    {
        $k = HonorMitra::KOLOM[$j];
        $this->orangDalam ??= DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->whereIn('roles.name', ['admin', 'superadmin', 'editor', 'tim_internal', 'mitra'])->pluck('model_id')
            ->merge(DB::table('partners')->whereNotNull('user_id')->pluck('user_id'))->flip();
        $dicabut = $this->dicabut($tulisan->pluck('penulis')->unique());
        $ramai = null; // jaringan => true kalau secepat mesin, false kalau cuma rajin
        $orang = [];
        foreach (DB::table($k['log'])->whereIn($k['log_id'], $tulisan->keys())->where('created_at', '>=', $dari)->where('created_at', '<', $sampai)->where('mesin', false)->select([$k['log_id'].' as id', 'user_id', 'ip_address', 'created_at', 'lewat_link'])->cursor() as $x) {
            $t = $tulisan[$x->id];
            $kapan = (string) $x->created_at;
            if ($t->terbit_at && $kapan < $t->terbit_at) {
                continue;
            }
            foreach ($dicabut[$t->penulis] ?? [] as [$cabut, $kembali]) {
                if ($kapan > $cabut && ($kembali === null || $kapan < $kembali)) {
                    continue 2;
                }
            }
            if ($x->user_id) {
                if ($x->user_id === $t->penulis || isset($this->orangDalam[$x->user_id])) {
                    continue;
                }
                $kunci = 'akun:'.$x->user_id;
            } else {
                if (! $x->ip_address) {
                    continue;
                }
                $ramai ??= $this->ramai($dari, $sampai, (int) $s->mesin_tulisan, (int) $s->mesin_menit);
                $jaringan = HonorMitra::jaringan($x->ip_address);
                if ($ramai[$jaringan] ?? false) {
                    continue;
                }
                $kunci = 'tamu:'.$jaringan;
            }
            $lama = $orang[$x->id][$kunci] ?? null;
            $orang[$x->id][$kunci] = ['awal' => $lama ? min($lama['awal'], $kapan) : $kapan, 'link' => ($lama['link'] ?? false) || $x->lewat_link, 'sekitar' => $x->user_id ? null : HonorMitra::lingkungan($x->ip_address), 'rajin' => ! $x->user_id && isset($ramai[$jaringan])];
        }

        return array_map(fn ($l) => ['sistem' => count($l), 'link' => count(array_filter(array_column($l, 'link'))), 'tanda' => $this->janggal($l, (int) $s->mesin_tulisan)], $orang);
    }

    /** Masa aksesnya dicabut. Tayangan sampai saat dicabut tetap dihitung, sesudahnya tidak, walaupun nanti aktif lagi. */
    private function dicabut(Collection $penulis): array
    {
        $aktif = DB::table('partners')->whereIn('user_id', $penulis)->where('is_verified', true)->pluck('user_id')->flip();
        $o = [];
        foreach (DB::table('partners')->whereIn('user_id', $penulis)->where('is_verified', false)->whereNotNull('revoked_at')->get(['user_id', 'revoked_at']) as $p) {
            isset($aktif[$p->user_id]) || $o[$p->user_id][] = [(string) $p->revoked_at, null];
        }
        foreach (DB::table('partner_access_gaps')->whereIn('user_id', $penulis)->get(['user_id', 'revoked_at', 'restored_at']) as $g) {
            $o[$g->user_id][] = [(string) $g->revoked_at, (string) $g->restored_at];
        }

        return $o;
    }

    /** Pola yang mirip klik buatan sendiri. Cuma penanda, tetap dihitung sampai admin mengoreksinya. */
    private function janggal(array $orang, int $banyak): array
    {
        $n = count($orang);
        $paling = fn (array $l) => $l ? max(array_count_values($l)) : 0;
        $tetangga = $paling(array_filter(array_column($orang, 'sekitar')));
        $sejam = $paling(array_map(fn ($x) => substr($x['awal'], 0, 13), $orang));
        $rajin = count(array_filter(array_column($orang, 'rajin')));

        return array_values(array_filter([
            $tetangga >= 5 && $tetangga * 10 >= $n * 3 ? "$tetangga dari $n pembaca datang dari jaringan internet yang sama" : null,
            $sejam >= 10 && $sejam * 2 >= $n ? "$sejam dari $n pembaca datang di jam yang sama" : null,
            $rajin ? "$rajin dari $n pembaca itu tamu yang membuka $banyak tulisan atau lebih bulan ini" : null,
        ]));
    }

    /**
     * Alamat tamu yang membuka banyak tulisan berbeda di rentang itu. Nilainya true kalau semuanya dibuka dalam hitungan menit seperti mesin,
     * false kalau pelan seperti orang yang memang rajin membaca, atau satu kantor yang memakai alamat yang sama.
     */
    private function ramai(Carbon $dari, Carbon $sampai, int $banyak, int $menit): array
    {
        return $this->ramai["$dari|$sampai|$banyak|$menit"] ??= (function () use ($dari, $sampai, $banyak, $menit) {
            $log = fn (string $j) => DB::table(HonorMitra::KOLOM[$j]['log'])->whereNull('user_id')->whereNotNull('ip_address')->where('created_at', '>=', $dari)->where('created_at', '<', $sampai);
            $kunci = fn (string $j, bool $v6) => $log($j)->where('ip_address', $v6 ? 'like' : 'not like', '%:%')->select('ip_address', HonorMitra::KOLOM[$j]['log_id'].' as tid')->selectRaw("'$j' as j");
            // IPv4 dihitung database. IPv6 dikelompokkan per jaringan dulu, karena satu HP atau perayap bisa berganti alamat tiap kali membuka.
            $ip = DB::query()->fromSub($kunci('a', false)->union($kunci('r', false)), 'x')->groupBy('ip_address')->havingRaw('count(*) >= ?', [$banyak])->pluck('ip_address')
                ->concat($kunci('a', true)->union($kunci('r', true))->get()->groupBy(fn ($x) => HonorMitra::jaringan($x->ip_address))->filter(fn ($l) => $l->unique(fn ($x) => $x->j.$x->tid)->count() >= $banyak)->flatten(1)->pluck('ip_address')->unique());
            $buka = fn (string $j) => $ip->chunk(500)->flatMap(fn ($l) => $log($j)->whereIn('ip_address', $l)->select('ip_address', 'created_at', HonorMitra::KOLOM[$j]['log_id'].' as tid')->get())->map(fn ($x) => [HonorMitra::jaringan($x->ip_address), strtotime($x->created_at), $j.$x->tid]);

            return $ip->isEmpty() ? [] : $buka('a')->concat($buka('r'))->groupBy(0)->map(fn ($l) => self::secepatMesin($l->sortBy(1)->values()->all(), $banyak, $menit * 60))->all();
        })();
    }

    /** @param array $l [alamat, detik, tulisan] urut waktu */
    private static function secepatMesin(array $l, int $banyak, int $detik): bool
    {
        $dalam = [];
        $awal = 0;
        foreach ($l as $x) {
            $dalam[$x[2]] = ($dalam[$x[2]] ?? 0) + 1;
            while ($detik < $x[1] - $l[$awal][1]) {
                if (! --$dalam[$l[$awal][2]]) {
                    unset($dalam[$l[$awal][2]]);
                }
                $awal++;
            }
            if (count($dalam) >= $banyak) {
                return true;
            }
        }

        return false;
    }

    /* ---------- Tutup bulan ---------- */

    /** Bulan yang sudah selesai dikunci berurutan, karena sisanya pindah ke bulan berikutnya. Aman dijalankan berulang: bulan yang sudah ditutup dilewati. */
    public function tutup(?User $u = null): int
    {
        $s = self::setelan();
        $lalu = self::geser(self::kini(), -1);
        if (! $s->mulai || $s->mulai > $lalu || DB::table('honor_dana')->where('periode', $lalu)->whereNotNull('ditutup_at')->exists()) {
            return 0;
        }

        return DB::transaction(function () use ($u, $lalu) {
            $s = self::setelan(true); // yang menutup bersamaan antre di sini
            $n = 0;
            for ($p = $s->mulai; $p <= $lalu; $p = self::geser($p)) {
                if (DB::table('honor_dana')->where('periode', $p)->lockForUpdate()->value('ditutup_at')) {
                    continue;
                }
                $h = $this->hitung($p, $s);
                foreach ($h['tulisan'] as $x) {
                    DB::table('honor_dana_bagi')->updateOrInsert(['periode' => $p, 'jenis' => $x['jenis'], 'tulisan_id' => $x['tulisan_id']], [
                        'user_id' => $x['kunci'], 'nama_mitra' => Str::limit($x['nama'], 250, ''), 'judul' => Str::limit($x['judul'], 250, ''), 'pembaca' => $x['sistem'], 'pembaca_link' => $x['link'],
                        'tanda' => $x['tanda'] ? json_encode($x['tanda']) : null, 'honor' => $x['honor'], 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $data = ['nominal' => $h['nominal'], 'porsi_riset' => $h['porsi'], 'batas_tulisan' => $h['batas'], 'ditutup_at' => now(), 'updated_at' => now()];
                foreach (['r', 'a'] as $j) {
                    $data += ["masuk_$j" => $h[$j]['masuk'], "dibagi_$j" => $h[$j]['dibagi'], "sisa_$j" => $h[$j]['sisa'], "pembaca_$j" => $h[$j]['pembaca']];
                }
                DB::table('honor_dana')->insertOrIgnore(['periode' => $p, 'created_at' => now()]);
                DB::table('honor_dana')->where('periode', $p)->update($data);
                $this->catat($p, 'dana.tutup', null, null, ['periode' => $p] + $data, $u);
                $n++;
            }

            return $n;
        });
    }

    /** Bagian yang sudah terkunci sampai bulan itu, belum pernah dicairkan, dan tulisannya masih tayang */
    public function siapCair(string $sampai): Collection
    {
        $l = DB::table('honor_dana_bagi')->where('honor', '>', 0)->whereNull('batch_id')->where('periode', '<=', $sampai)->orderBy('id')->lockForUpdate()->get();
        $boleh = [];
        foreach ($l->groupBy('jenis') as $j => $x) {
            $boleh += self::boleh($j, $x->pluck('tulisan_id')->unique());
        }

        return $l->filter(fn ($x) => isset($boleh[$x->jenis.$x->tulisan_id]))->values();
    }

    /** Bagian dari tulisan yang sedang diturunkan atau ditolak ditahan, sampai tulisannya tayang lagi */
    private static function boleh(string $j, Collection $ids): array
    {
        $o = [];
        foreach ($ids->chunk(500) as $l) {
            $o += DB::table(HonorMitra::KOLOM[$j]['tabel'].' as t')->whereIn('t.id', $l)->where('t.status', 'published')
                ->whereNotExists(fn ($q) => $q->from('honor_nilai as h')->whereColumn('h.tulisan_id', 't.id')->where('h.jenis', $j)->where('h.status', 'ditolak'))->pluck('t.id')->mapWithKeys(fn ($id) => [$j.$id => true])->all();
        }

        return $o;
    }

    /** Usulan nominal satu bulan: sekian persen dari langganan yang benar-benar dibayar di bulan sebelumnya */
    public static function usulan(string $periode, ?object $s = null): array
    {
        $s ??= self::setelan();
        $lalu = Carbon::parse($periode.'-01')->subMonth();
        $kapan = DB::raw('coalesce(verified_at, submitted_at, created_at)');
        $masuk = (int) DB::table('payment_submissions')->where('status', 'verified')->where('nominal', '>', 0)->where('paket', '!=', 'trial')->where($kapan, '>=', $lalu->toDateTimeString())->where($kapan, '<', $lalu->copy()->addMonth()->toDateTimeString())->sum('nominal');

        return ['bulan' => $lalu->format('Y-m'), 'masuk' => $masuk, 'persen' => (int) $s->persen_usulan, 'nominal' => intdiv($masuk * (int) $s->persen_usulan, 100)];
    }

    /* ---------- Setelan admin ---------- */

    /** Nominal satu bulan. Bulan yang sudah lewat selalu terkunci. Kosong berarti bulan itu tidak ada honor pembaca. */
    public function isi(User $u, string $periode, ?int $nominal, ?string $alasan): void
    {
        $this->tutup($u);
        $s = self::setelan(true);
        if (! $s->mulai) {
            throw new Tolak('Isi dulu bulan mulainya.');
        }
        $awal = max($s->mulai, self::kini());
        if ($periode < $awal) {
            throw new Tolak($periode < $s->mulai ? 'Bulan itu sebelum dana pembacanya mulai.' : 'Bulan itu sudah selesai, jadi dananya nggak bisa diubah lagi.');
        }
        if ($periode > self::geser($awal, self::DI_DEPAN)) {
            throw new Tolak('Paling jauh '.self::DI_DEPAN.' bulan ke depan.');
        }
        $lama = DB::table('honor_dana')->where('periode', $periode)->lockForUpdate()->first();
        if ($lama && $lama->nominal !== null && ! trim((string) $alasan)) {
            throw new Tolak('Tulis alasannya, karena dana yang sudah diisi diubah.');
        }
        DB::table('honor_dana')->updateOrInsert(['periode' => $periode], ['nominal' => $nominal, 'oleh' => $u->id, 'updated_at' => now()] + ($lama ? [] : ['created_at' => now()]));
        $this->catat($periode, 'dana.isi', $alasan, ['nominal' => $lama?->nominal], ['nominal' => $nominal], $u);
        self::lupa();
    }

    /** Pembagian, batas, dan saringan mesin. Berlaku mulai bulan yang sedang jalan; bulan yang sudah selesai ditutup dulu memakai setelan lama. */
    public function ubahSetelan(User $u, array $v): void
    {
        $this->tutup($u);
        $lama = self::setelan(true);
        $data = array_intersect_key($v, array_flip(['porsi_riset', 'batas_tulisan', 'persen_usulan', 'mesin_tulisan', 'mesin_menit']));
        DB::table('honor_setelan')->where('id', $lama->id)->update($data + ['updated_at' => now()]);
        app(HonorMitra::class)->catat('setelan', $lama->id, 'dana.setelan', $v['alasan'], array_intersect_key((array) $lama, $data), $data, $u);
        self::lupa();
    }

    /** Bulan mulai dana pembaca dan honor mutu yang baru, selalu dari tanggal 1. Bisa diganti atau dikosongkan lagi selama belum berjalan. */
    public function mulai(User $u, ?string $periode): void
    {
        $s = self::setelan(true);
        if (self::jalan($s)) {
            throw new Tolak('Dana pembacanya sudah berjalan, jadi bulan mulainya nggak bisa diganti.');
        }
        if ($periode !== null && $periode <= self::kini()) {
            throw new Tolak('Pilih bulan depan atau sesudahnya, supaya bulan pertamanya penuh.');
        }
        DB::table('honor_setelan')->where('id', $s->id)->update(['mulai' => $periode, 'updated_at' => now()]);
        // Nominal yang disiapkan buat bulan sebelum mulainya yang baru tidak akan pernah dibagi, jadi dibuang dan nilainya dicatat
        foreach ($periode ? DB::table('honor_dana')->where('periode', '<', $periode)->whereNull('ditutup_at')->get() : [] as $b) {
            DB::table('honor_dana')->where('id', $b->id)->delete();
            $this->catat($b->periode, 'dana.batal', 'Bulan mulainya dimundurkan', ['nominal' => $b->nominal], ['nominal' => null], $u);
        }
        app(HonorMitra::class)->catat('setelan', $s->id, 'mulai', null, ['mulai' => $s->mulai], ['mulai' => $periode], $u);
        $mulai = $periode ? $periode.'-01 00:00:00' : null;
        foreach (array_filter([AturanHonor::menunggu('r'), AturanHonor::menunggu('a')]) as $a) {
            DB::table('honor_aturan')->where('id', $a->id)->update(['berlaku_mulai' => $mulai, 'oleh' => $u->id, 'updated_at' => now()]);
            app(HonorMitra::class)->catat('aturan', $a->id, 'mulai', null, ['berlaku_mulai' => $a->berlaku_mulai], ['berlaku_mulai' => $mulai], $u);
        }
        self::lupa();
    }

    /** Jumlah pembaca satu tulisan di bulan yang sedang jalan. Null mengembalikannya ke hitungan sistem. */
    public function koreksi(User $u, string $id, ?int $pembaca, string $alasan): void
    {
        [$j, $no] = HonorMitra::pecah($id);
        $s = self::setelan(true);
        if (! self::jalan($s)) {
            throw new Tolak('Dana pembacanya belum berjalan.');
        }
        $t = $this->ikut($j, now()->addMonthNoOverflow()->startOfMonth(), $s)[$no] ?? throw new Tolak('Tulisan ini nggak ikut dana pembaca.');
        if ($t->penulis === $u->id) {
            throw new Tolak('Kamu penulisnya, jadi yang mengoreksi harus orang lain.');
        }
        $kunci = ['periode' => self::kini(), 'jenis' => $j, 'tulisan_id' => $no];
        $lama = DB::table('honor_dana_bagi')->where($kunci)->lockForUpdate()->first();
        if ($pembaca === null) {
            DB::table('honor_dana_bagi')->where($kunci)->delete();
        } else {
            DB::table('honor_dana_bagi')->updateOrInsert($kunci, ['user_id' => $t->penulis, 'nama_mitra' => Str::limit($t->nama ?: 'Mitra', 250, ''), 'judul' => Str::limit($t->title, 250, ''), 'koreksi' => $pembaca, 'updated_at' => now()] + ($lama ? [] : ['created_at' => now()]));
        }
        $this->catat(self::kini(), 'dana.koreksi', $alasan, ['tulisan' => $id, 'koreksi' => $lama?->koreksi], ['tulisan' => $id, 'koreksi' => $pembaca], $u);
        self::lupa();
    }

    private function catat(string $periode, string $aksi, ?string $alasan, ?array $sebelum, ?array $sesudah, ?User $u): void
    {
        app(HonorMitra::class)->catat('dana', (int) str_replace('-', '', $periode), $aksi, $alasan, $sebelum, $sesudah, $u);
    }
}
