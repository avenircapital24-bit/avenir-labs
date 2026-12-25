<?php

namespace App\Services\Honor;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Models\User;
use App\Services\Cms\Tulisan;
use App\Services\ResearchPdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Honor mitra dari nilai editor sampai pencairan. Tidak pernah memindahkan uang: transfernya dilakukan orang, lalu dicatat di sini.
 *
 *   diterima -> dinilai editor -> disetujui (honor mutu dikunci) -> tayang (masuk saldo)
 *            -> akhir bulan masuk batch kalau tulisannya sudah cukup -> ditandai sudah ditransfer
 */
class HonorMitra
{
    public const KOLOM = ['r' => ['tabel' => 'research', 'penulis' => 'author_id', 'log' => 'research_view_logs', 'log_id' => 'research_id', 'url' => '/katalog/'],
        'a' => ['tabel' => 'articles', 'penulis' => 'user_id', 'log' => 'article_view_logs', 'log_id' => 'article_id', 'url' => '/artikel/']];

    public static function aktif(): bool
    {
        return (bool) config('cms.honor_pedoman');
    }

    public static function mitra(?string $userId): bool
    {
        return $userId && DB::table('partners')->where('user_id', $userId)->exists();
    }

    /** Akun tim yang juga punya baris mitra. Tulisannya boleh terbit seperti biasa, dan honornya baru ada kalau orang lain menilainya. */
    public static function tim(?string $userId): bool
    {
        return $userId && DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->where('model_id', $userId)->whereIn('roles.name', ['admin', 'tim_internal'])->exists();
    }

    /** 'r12' = riset nomor 12, 'a7' = artikel nomor 7 */
    public static function pecah(string $id): array
    {
        return preg_match('/^([ar])(\d{1,18})$/', $id, $m) ? [$m[1], (int) $m[2]] : throw new Tolak('Tulisannya nggak dikenal.');
    }

    /* ---------- Tulisan ---------- */

    public function tulisan(string $jenis, int $id): ?object
    {
        $k = self::KOLOM[$jenis];

        return DB::table($k['tabel'].' as t')->leftJoin('users as u', 'u.id', '=', 't.'.$k['penulis'])->where('t.id', $id)
            ->first(['t.id', 't.title', 't.slug', 't.status', 't.created_at', 't.updated_at', 't.first_published_at', 't.'.$k['penulis'].' as penulis', 'u.name as nama', ...($jenis === 'r' ? ['t.pdf_path', 't.date'] : ['t.content', 't.published_at'])]);
    }

    public static function catatKirim(string $jenis, int $id, $kapan): void
    {
        DB::table('honor_kirim')->insertOrIgnore(['jenis' => $jenis, 'tulisan_id' => $id, 'dikirim_at' => $kapan]);
    }

    /** Tanggal naskahnya pertama kali dikirim ($tercatat kosong berarti sudah dicari dan memang tidak ada). Yang tidak tercatat memakai tanggal tayang pertamanya, dan draf yang belum dikirim dianggap masuk sekarang. */
    public static function tanggalKirim(string $jenis, object $t, ?string $tercatat = null): string
    {
        $tercatat ??= DB::table('honor_kirim')->where('jenis', $jenis)->where('tulisan_id', $t->id)->value('dikirim_at');

        return (string) ($tercatat ?: $t->first_published_at ?: match (true) {
            $t->status === 'published' => ($jenis === 'a' ? $t->published_at ?? null : null) ?: $t->created_at,
            ! in_array($t->status, [null, 'draft'], true) => $t->created_at,
            default => now(),
        });
    }

    /** Baris nilai dibuat waktu tulisannya pertama kali disentuh editor. Aturan yang dipakai dikunci dari tanggal tulisannya diterima. */
    public function baris(string $jenis, int $id, ?object $aturan = null): object
    {
        $n = DB::table('honor_nilai')->where('jenis', $jenis)->where('tulisan_id', $id)->lockForUpdate()->first();
        if ($n) {
            return $n;
        }
        $t = $this->tulisan($jenis, $id) ?? throw new Tolak('Tulisannya sudah nggak ada.');
        if (! self::mitra($t->penulis)) {
            throw new Tolak('Ini bukan tulisan mitra, jadi nggak ada honornya.');
        }
        $masuk = self::tanggalKirim($jenis, $t);
        $aturan ??= AturanHonor::pada($jenis, $masuk) ?? throw new Tolak('Artikel ini dikirim sebelum aturan honor artikel berlaku, jadi belum bisa dinilai.');
        DB::table('honor_nilai')->insertOrIgnore([
            'jenis' => $jenis, 'tulisan_id' => $id, 'user_id' => $t->penulis, 'nama_mitra' => Str::limit($t->nama ?: 'Mitra', 250, ''), 'judul' => Str::limit($t->title, 250, ''),
            'diterima_at' => $masuk, 'aturan_id' => $aturan->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('honor_nilai')->where('jenis', $jenis)->where('tulisan_id', $id)->lockForUpdate()->first();
    }

    /** Tulisan mitra yang belum pernah tayang baru boleh terbit setelah nilainya disetujui, pedoman halaman 4 */
    public function bolehTerbit(string $jenis, object $row): bool
    {
        if (! self::aktif() || $row->status === 'published' || $row->first_published_at || ! self::mitra($row->{self::KOLOM[$jenis]['penulis']})) {
            return true;
        }
        if (self::tim($row->{self::KOLOM[$jenis]['penulis']}) || ! AturanHonor::pada($jenis, self::tanggalKirim($jenis, $row))) {
            return true; // yang tidak punya aturan tetap muncul ke admin sebagai "Terbit tanpa honor"
        }

        return DB::table('honor_nilai')->where('jenis', $jenis)->where('tulisan_id', $row->id)->where('status', 'disetujui')->exists();
    }

    /* ---------- Penilaian editor ---------- */

    /** @param array $v isian yang sudah divalidasi */
    public function simpan(User $u, string $id, array $v): object
    {
        [$jenis, $no] = self::pecah($id);
        $n = $this->baris($jenis, $no);
        $this->bukanPenulis($u, $n);
        if (in_array($n->status, ['disetujui', 'ditolak'])) {
            throw new Tolak($n->status === 'disetujui' ? 'Nilainya sudah dikunci. Perbaikannya lewat koreksi admin.' : 'Tulisan ini sudah ditolak.');
        }
        $this->cekVersi($n, $v['rev'] ?? null);

        $skor = array_map(fn ($k) => isset($v[$k]) ? (int) $v[$k] : null, array_combine(array_keys(AturanHonor::BOBOT), array_keys(AturanHonor::BOBOT)));
        $lengkap = ! in_array(null, $skor, true);
        $lama = array_intersect_key((array) $n, $skor);
        $alasan = trim((string) ($v['alasan'] ?? ''));
        if (! in_array(null, $lama, true) && array_map('intval', $lama) !== $skor && $alasan === '') {
            throw new Tolak('Tulis alasannya, karena skor yang sudah disimpan diubah.');
        }
        $data = $skor + [
            'kualitas' => $lengkap ? AturanHonor::kualitas($skor) : null,
            'gate' => json_encode(array_map(fn ($k) => (bool) ($v['gate'][$k] ?? false), array_combine(array_keys(AturanHonor::GATE), array_keys(AturanHonor::GATE)))),
            'kekuatan' => trim((string) ($v['kekuatan'] ?? '')) ?: null, 'perbaikan' => trim((string) ($v['perbaikan'] ?? '')) ?: null, 'catatan' => trim((string) ($v['catatan'] ?? '')) ?: null,
            'perbaikan_final' => (bool) ($v['perbaikan_final'] ?? false), 'status' => 'dinilai', 'dinilai_oleh' => $u->id, 'dinilai_at' => now(),
        ];

        return $this->ubah($n, $data, 'simpan', $alasan, $u);
    }

    /** Skor lengkap dan catatan yang memuat satu kekuatan dan satu perbaikan wajib ada sebelum keputusan apa pun */
    private function siapDiputuskan(object $n): void
    {
        if ($n->kualitas === null) {
            throw new Tolak('Isi keempat skornya dulu.');
        }
        if (! $n->kekuatan || ! $n->perbaikan) {
            throw new Tolak('Catatan editor wajib memuat minimal satu kekuatan dan satu perbaikan.');
        }
    }

    public function setujui(User $u, object $n): object
    {
        $this->bukanPenulis($u, $n);
        $this->siapDiputuskan($n);
        $gate = json_decode((string) $n->gate, true) ?: [];
        foreach (AturanHonor::GATE as $k => $label) {
            if (empty($gate[$k])) {
                throw new Tolak('Belum bisa disetujui. Yang belum dicek atau belum aman: '.lcfirst($label).'.');
            }
        }
        if (! AturanHonor::lolos($n->jenis, $n->kualitas)) {
            throw new Tolak('Nilainya '.$n->kualitas.'. Riset di bawah '.AturanHonor::RISET_LULUS.' belum bisa diterima, minta revisi atau tolak.');
        }
        if ($n->jenis === 'r' && $n->kualitas < AturanHonor::RISET_TANPA_PERBAIKAN && ! $n->perbaikan_final) {
            throw new Tolak('Nilai 60 sampai 69 wajib perbaikan final dulu. Centang kalau perbaikannya sudah masuk.');
        }
        $t = $this->tulisan($n->jenis, $n->tulisan_id) ?? throw new Tolak('Tulisannya sudah nggak ada.');
        $versi = $this->kunciVersi($n, $t);
        $tayang = $t->status === 'published';

        $this->ubah($n, $versi + [
            'status' => 'disetujui', 'honor_mutu' => AturanHonor::mutu($this->aturan($n), $n->kualitas, (bool) $n->khusus), 'disetujui_oleh' => $u->id, 'disetujui_at' => now(), 'judul' => Str::limit($t->title, 250, ''),
            'terbit_at' => $tayang ? $this->tanggalTayang($n->jenis, $t) : null, 'url' => $tayang ? self::KOLOM[$n->jenis]['url'].$t->slug : null,
        ], 'setujui', '', $u);
        $this->finalkan($n->id);

        return $this->ambil($n->id);
    }

    /** Versi yang dinilai disimpan sidik jarinya, dan PDF riset disalin, supaya penggantian file setelah disetujui kelihatan */
    private function kunciVersi(object $n, object $t): array
    {
        if ($n->jenis === 'a') {
            return ['versi_sha' => hash('sha256', $t->title."\n".$t->content)];
        }
        if (! $t->pdf_path) {
            throw new Tolak('Laporan ini belum punya PDF, jadi versinya nggak bisa dikunci.');
        }
        $asal = ResearchPdf::resolve($t->pdf_path) ?? throw new Tolak('File PDF laporan ini nggak ketemu di server. Unggah ulang lewat editor, lalu setujui lagi.');
        $ke = 'honor/versi/riset-'.$t->id.'-'.substr($sha = hash_file('sha256', $asal), 0, 12).'.pdf';
        $tujuan = storage_path('app/private/'.$ke);
        if (! is_file($tujuan)) {
            is_dir(dirname($tujuan)) || mkdir(dirname($tujuan), 0755, true);
            if (! copy($asal, $tujuan)) {
                throw new Tolak('Salinan PDF-nya gagal disimpan. Coba lagi.');
            }
        }

        return ['versi_path' => $ke, 'versi_sha' => $sha];
    }

    public function mintaRevisi(User $u, object $n): object
    {
        $this->bukanPenulis($u, $n);
        $this->siapDiputuskan($n);
        if ($n->putaran >= AturanHonor::MAKS_REVISI) {
            throw new Tolak('Revisinya sudah '.AturanHonor::MAKS_REVISI.' putaran. Sekarang tinggal disetujui atau ditolak.');
        }

        return $this->ubah($n, ['status' => 'revisi', 'putaran' => $n->putaran + 1], 'revisi', '', $u);
    }

    public function tolak(User $u, object $n, string $alasan): object
    {
        $this->bukanPenulis($u, $n);

        return $this->ubah($n, ['status' => 'ditolak'], 'tolak', $alasan, $u);
    }

    /** Tarif khusus cuma buat brief yang disepakati dari awal: tanggal sepakatnya nggak boleh sesudah naskahnya masuk, dan nggak bisa dipasang setelah ada skor */
    public function khusus(User $u, string $id, bool $pasang, ?string $tanggal, string $catatan): object
    {
        [$jenis, $no] = self::pecah($id);
        $n = $this->baris($jenis, $no);
        $this->bukanPenulis($u, $n);
        if ($jenis !== 'r') {
            throw new Tolak('Tarif khusus cuma buat riset.');
        }
        if (in_array($n->status, ['disetujui', 'ditolak'])) {
            throw new Tolak('Tarifnya sudah dikunci.');
        }
        if ($pasang && ($n->status !== 'baru' || $n->akurasi !== null)) {
            throw new Tolak('Tarif khusus nggak bisa dipasang setelah laporannya mulai dinilai.');
        }
        if ($pasang && (! $tanggal || $tanggal > substr($n->diterima_at, 0, 10))) {
            throw new Tolak('Tarif khusus harus disepakati sebelum naskahnya dikirim, paling lambat '.Carbon::parse($n->diterima_at)->format('d/m/Y').'.');
        }

        return $this->ubah($n, ['khusus' => $pasang, 'khusus_catatan' => $pasang ? 'Disepakati '.Carbon::parse($tanggal)->format('d/m/Y').'. '.$catatan : null], $pasang ? 'khusus' : 'khusus.lepas', $catatan, $u);
    }

    /**
     * Pekerjaan yang dimulai sebelum aturan baru berlaku tetap memakai aturan sebelumnya, walaupun naskahnya baru dikirim sesudahnya (pedoman v1.2 halaman 2).
     * Sistem cuma tahu tanggal naskahnya masuk, jadi editor yang menandainya.
     */
    public function penugasanLama(User $u, string $id, bool $lama, string $alasan): object
    {
        [$jenis, $no] = self::pecah($id);
        $n = $this->baris($jenis, $no);
        $this->bukanPenulis($u, $n);
        if ($jenis !== 'r') {
            throw new Tolak('Cuma buat riset, karena artikel belum diatur di pedoman sebelumnya.');
        }
        if (in_array($n->status, ['disetujui', 'ditolak'])) {
            throw new Tolak('Aturannya sudah dikunci.');
        }
        $a = AturanHonor::pada($jenis, $n->diterima_at);
        if ($lama) {
            $a = AturanHonor::sebelum($a) ?? throw new Tolak('Nggak ada aturan yang lebih lama dari yang dipakai sekarang.');
        }

        return $this->ubah($n, ['aturan_id' => $a->id], $lama ? 'penugasan.lama' : 'penugasan.baru', $alasan, $u);
    }

    /** Artikel yang dikirim sebelum aturannya berlaku tidak punya honor, kecuali admin memutuskan ikut */
    public function ikutkan(User $u, string $id, string $alasan): object
    {
        [$jenis, $no] = self::pecah($id);
        if (DB::table('honor_nilai')->where('jenis', $jenis)->where('tulisan_id', $no)->exists()) {
            throw new Tolak('Tulisan ini sudah punya aturan honor.');
        }
        $a = AturanHonor::pada($jenis, now()) ?? throw new Tolak('Aturan honor artikel belum berlaku. Isi tanggal mulainya dulu.');
        $n = $this->baris($jenis, $no, $a);
        $this->bukanPenulis($u, $n);
        $this->catat('nilai', $n->id, 'ikutkan', $alasan, null, ['aturan_id' => $a->id], $u);

        return $n;
    }

    /** Setelah disetujui, nilai cuma bisa berubah lewat koreksi administrasi yang tercatat */
    public function koreksi(User $u, int $idNilai, array $v): object
    {
        $n = $this->ambil($idNilai, true);
        $this->bukanPenulis($u, $n);
        if ($n->status !== 'disetujui') {
            throw new Tolak('Nilainya belum dikunci, jadi ubah lewat formulir nilai saja.');
        }
        if ($n->batch_id) {
            throw new Tolak('Tulisan ini sudah masuk batch pencairan, jadi angkanya nggak bisa diubah lagi.');
        }
        $skor = array_map(fn ($k) => (int) ($v[$k] ?? $n->$k), array_combine(array_keys(AturanHonor::BOBOT), array_keys(AturanHonor::BOBOT)));
        $data = $skor + ['kualitas' => AturanHonor::kualitas($skor)];
        if (! AturanHonor::lolos($n->jenis, $data['kualitas'])) {
            throw new Tolak('Koreksi nggak boleh membuat laporan yang sudah disetujui jadi di bawah '.AturanHonor::RISET_LULUS.'.');
        }
        if (! empty($v['terbit'])) {
            if (! $n->terbit_at) {
                throw new Tolak('Tulisannya belum tayang, jadi tanggalnya belum bisa dikoreksi.');
            }
            if ($v['terbit'] !== substr($n->terbit_at, 0, 10)) {
                if ($v['terbit'] > now()->toDateString()) {
                    throw new Tolak('Tanggal tayangnya belum lewat.');
                }
                $data['terbit_at'] = $v['terbit'].' 00:00:00';
            }
        }
        $data['honor_mutu'] = AturanHonor::mutu($this->aturan($n), $data['kualitas'], (bool) $n->khusus);
        $n = $this->ubah($n, $data + ['final_at' => null], 'koreksi', $v['alasan'], $u);
        $this->finalkan($n->id);

        return $this->ambil($n->id);
    }

    /** Penolakan yang keliru dibuka lagi oleh admin, dengan alasan */
    public function bukaLagi(User $u, int $idNilai, string $alasan): object
    {
        $n = $this->ambil($idNilai, true);
        $this->bukanPenulis($u, $n);
        if ($n->status !== 'ditolak') {
            throw new Tolak('Tulisan ini nggak sedang ditolak.');
        }

        return $this->ubah($n, ['status' => $n->kualitas === null ? 'baru' : 'dinilai'], 'buka', $alasan, $u);
    }

    /* ---------- Tayang ---------- */

    private function tanggalTayang(string $jenis, object $t): string
    {
        if ($t->first_published_at) {
            return (string) $t->first_published_at;
        }
        if ($jenis === 'a') {
            return (string) ($t->published_at ?: $t->created_at);
        }
        try {
            return $t->date ? min(Carbon::parse($t->date), now())->toDateTimeString() : (string) $t->created_at;
        } catch (\Throwable) {
            return (string) $t->created_at; // kolom date riset berupa teks bebas
        }
    }

    /**
     * Mencocokkan tanggal tayang dengan status tulisannya, lalu mengunci honor mutu yang tulisannya sudah tayang.
     * Dipanggil begitu tulisannya terbit, tiap malam, dan waktu halaman honor dibuka, jadi tidak bergantung pada satu jadwal saja.
     */
    public function selaraskan(?string $jenis = null, ?int $id = null, bool $barusan = false): void
    {
        $jenis || app(DanaPembaca::class)->tutup();
        $ids = DB::table('honor_nilai')->where('status', 'disetujui')->whereNull('final_at')->when($jenis, fn ($q) => $q->where('jenis', $jenis)->where('tulisan_id', $id))->pluck('id');
        foreach ($ids as $no) {
            DB::transaction(function () use ($no, $barusan) {
                $n = $this->ambil($no, true); // halaman yang dibuka bersamaan antre di sini, supaya catatannya tidak dobel
                if ($n->final_at) {
                    return;
                }
                $t = $this->tulisan($n->jenis, $n->tulisan_id);
                $tayang = $t && $t->status === 'published';
                if ($tayang && ! $n->terbit_at) {
                    $this->ubah($n, ['terbit_at' => $this->tayangPertama($n, $t, $barusan), 'url' => self::KOLOM[$n->jenis]['url'].$t->slug, 'judul' => Str::limit($t->title, 250, '')], 'tayang');
                } elseif (! $tayang && $n->url) {
                    $this->ubah($n, ['url' => null], 'turun'); // tanggal tayangnya tetap, cuma pencairannya yang menunggu tayang lagi
                } elseif ($tayang && ! $n->url) {
                    $this->ubah($n, ['url' => self::KOLOM[$n->jenis]['url'].$t->slug], 'tayang.lagi');
                }
                $this->finalkan($n->id);
            });
        }
    }

    /** Penerbitan yang diurungkan dalam satu jam dianggap salah tekan, jadi belum pernah tayang. Lewat dari itu tanggal tayangnya tetap. */
    public function batalTayang(string $jenis, int $id): void
    {
        $n = DB::table('honor_nilai')->where('jenis', $jenis)->where('tulisan_id', $id)->where('status', 'disetujui')->whereNull('batch_id')->first();
        if ($n && $n->terbit_at && Carbon::parse($n->terbit_at)->gt(now()->subHour())) {
            $this->ubah($n, ['terbit_at' => null, 'url' => null, 'honor' => null, 'final_at' => null], 'tayang.batal');
        }
    }

    /**
     * Jam tayang pertama tulisan yang disetujui sebelum tayang. Yang baru saja diterbitkan lewat aplikasi: sekarang.
     * Yang diterbitkan langsung di database baru ketahuan belakangan, jadi dicari dari tanggal terbitnya, lalu perubahan terakhirnya, dan tidak pernah lebih lambat dari pembaca pertamanya.
     */
    private function tayangPertama(object $n, object $t, bool $barusan): string
    {
        if ($t->first_published_at || $barusan) {
            return (string) ($t->first_published_at ?? now());
        }
        $k = self::KOLOM[$n->jenis];
        $awal = (string) $n->disetujui_at;
        $kapan = collect([$t->published_at ?? null, $t->updated_at])->first(fn ($x) => $x && $x >= $awal) ?? now()->toDateTimeString();
        $pembaca = DB::table($k['log'])->where($k['log_id'], $t->id)->where('created_at', '>=', $awal)->min('created_at');

        return (string) min(array_filter([$kapan, $pembaca, now()->toDateTimeString()]));
    }

    public function aturan(object $n): object
    {
        return DB::table('honor_aturan')->find($n->aturan_id);
    }

    /** Honor mutu masuk saldo begitu tulisannya tayang. Bagian dana pembacanya dihitung terpisah tiap bulan, lihat DanaPembaca. */
    private function finalkan(int $idNilai): void
    {
        $n = $this->ambil($idNilai, true);
        if ($n->status !== 'disetujui' || ! $n->terbit_at || $n->final_at || Carbon::parse($n->terbit_at)->isFuture()) {
            return;
        }
        $this->ubah($n, ['honor' => AturanHonor::total($this->aturan($n), $n->honor_mutu, (bool) $n->khusus), 'final_at' => max(Carbon::parse($n->terbit_at), Carbon::parse($n->disetujui_at))->toDateTimeString()], 'final');
    }

    /* ---------- Alamat pembaca ---------- */

    /** Satu HP dengan IPv6 berganti-ganti alamat di jaringan yang sama, jadi yang dihitung jaringannya (/64) */
    public static function jaringan(string $ip): string
    {
        $b = str_contains($ip, ':') ? @inet_pton($ip) : false;

        return $b && strlen($b) === 16 ? bin2hex(substr($b, 0, 8)) : $ip;
    }

    /** Lingkungan jaringan yang lebih luas: /24 buat IPv4, /48 buat IPv6 */
    public static function lingkungan(string $ip): string
    {
        $b = @inet_pton($ip);

        return $b ? bin2hex(substr($b, 0, strlen($b) === 16 ? 6 : 3)) : $ip;
    }

    /* ---------- Link mitra ---------- */

    /** Kode acak yang tidak memuat data apa pun tentang mitranya */
    public static function kode(string $userId): string
    {
        while (! ($k = DB::table('honor_kode')->where('user_id', $userId)->value('kode'))) {
            DB::table('honor_kode')->insertOrIgnore(['user_id' => $userId, 'kode' => Str::lower(Str::random(7)), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $k;
    }

    /** Nama browser yang terang-terangan mesin: perayap, alat unduh, dan pembuat pratinjau link. Yang menyamar tidak ketahuan dari sini. */
    public static function mesin(?string $browser): bool
    {
        return trim((string) $browser) === '' || (bool) preg_match('/(?<!cu)bot\\b|bot[\/_-]|crawl|spider|slurp|scrap|headless|phantomjs|lighthouse|inspectiontool|googleother|mediapartners|feedfetcher|facebookexternalhit|meta-external|^whatsapp\/|curl\/|wget|python|java\/|go-http|okhttp|axios|node-fetch|undici|libwww|httpclient|guzzle|postman|uptime|pingdom|monitor/i', $browser);
    }

    /** Cuma dihitung kalau kodenya memang milik penulis tulisan itu */
    public static function lewatLink(string $jenis, int $id): bool
    {
        $kode = request()->query('m');
        if (! is_string($kode) || ! preg_match('/^[a-z0-9]{7}$/', $kode) || ! self::aktif()) {
            return false;
        }
        $k = self::KOLOM[$jenis];

        return DB::table($k['tabel'].' as t')->join('honor_kode as h', 'h.user_id', '=', 't.'.$k['penulis'])->where('t.id', $id)->where('h.kode', $kode)->exists();
    }

    /* ---------- Batch pencairan ---------- */

    /** Yang boleh masuk batch: honornya sudah final sampai akhir bulan itu, belum pernah masuk batch, dan tulisannya masih tayang */
    private function siapCair(Carbon $sampai): Collection
    {
        return DB::table('honor_nilai')->where('status', 'disetujui')->whereNull('batch_id')->whereNotNull('final_at')->where('final_at', '<=', $sampai)->orderBy('final_at')->lockForUpdate()->get()
            ->filter(fn ($n) => $this->tulisan($n->jenis, $n->tulisan_id)?->status === 'published');
    }

    /**
     * Bulan yang sudah selesai ditutup berurutan dari yang paling lama, supaya tidak ada bulan yang terlewat. Aman dijalankan berulang.
     * Dana pembacanya dikunci dulu, jadi bagian bulan itu bisa ikut cair bersama honor mutunya. Riset dan artikel tidak pernah dicampur.
     */
    public function tutup(?User $u = null): int
    {
        return DB::transaction(function () use ($u) {
            $dana = app(DanaPembaca::class);
            $dana->tutup($u);
            $this->selaraskan();
            $batas = now()->startOfMonth();
            $awal = collect([DB::table('honor_nilai')->where('status', 'disetujui')->whereNull('batch_id')->whereNotNull('final_at')->min('final_at'), DB::table('honor_dana_bagi')->where('honor', '>', 0)->whereNull('batch_id')->min('periode')])->filter()->map(fn ($x) => substr($x, 0, 7).'-01')->min();
            $n = 0;
            for ($b = $awal ? Carbon::parse($awal)->startOfMonth() : $batas; $b->lt($batas); $b = $b->copy()->addMonth()) {
                $akhir = $b->copy()->endOfMonth();
                $milik = fn ($x) => $x->jenis.'|'.$x->user_id;
                $mutu = $this->siapCair($akhir)->groupBy($milik);
                $pembaca = $dana->siapCair($b->format('Y-m'))->groupBy($milik);
                foreach ($mutu->keys()->concat($pembaca->keys())->unique() as $kunci) {
                    [$jenis, $mitra] = explode('|', $kunci);
                    [$l, $d] = [$mutu[$kunci] ?? collect(), $pembaca[$kunci] ?? collect()];
                    [$jumlah, $ambang] = AturanHonor::ambangSaldo($jenis, $l, $d->pluck('tulisan_id'));
                    if ($jumlah < $ambang || DB::table('honor_batch')->where(['jenis' => $jenis, 'user_id' => $mitra, 'periode' => $b->format('Y-m')])->exists()) {
                        continue;
                    }
                    $isi = ['jumlah' => $l->pluck('tulisan_id')->concat($d->pluck('tulisan_id'))->map(fn ($i) => (int) $i)->unique()->count(), 'total' => (int) $l->sum('honor') + (int) $d->sum('honor'), 'dana' => (int) $d->sum('honor')];
                    $id = DB::table('honor_batch')->insertGetId($isi + [
                        'jenis' => $jenis, 'user_id' => $mitra, 'nama_mitra' => DB::table('users')->where('id', $mitra)->value('name') ?: $l->concat($d)->last()->nama_mitra, 'periode' => $b->format('Y-m'), 'ambang' => $ambang,
                        'target_transfer' => self::hariKerja($akhir, 7), 'ditutup_oleh' => $u?->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('honor_nilai')->whereIn('id', $l->pluck('id'))->update(['batch_id' => $id, 'updated_at' => now()]);
                    DB::table('honor_dana_bagi')->whereIn('id', $d->pluck('id'))->update(['batch_id' => $id, 'updated_at' => now()]);
                    $this->catat('batch', $id, 'tutup', null, null, $isi + ['periode' => $b->format('Y-m')], $u);
                    $n++;
                }
            }

            return $n;
        });
    }

    /** Hari kerja ke-n setelah tanggal itu. Libur nasional belum dihitung, jadi targetnya bisa lebih awal, tidak pernah lebih lambat. */
    public static function hariKerja(Carbon $dari, int $n): string
    {
        $d = $dari->copy()->startOfDay();
        while ($n > 0) {
            $d->addDay();
            $n -= $d->isWeekday() ? 1 : 0;
        }

        return $d->toDateString();
    }

    public function bayar(User $u, int $id, string $tanggal, ?string $ref, ?string $bukti): object
    {
        $b = DB::table('honor_batch')->lockForUpdate()->find($id) ?? throw new Tolak('Batchnya nggak ketemu.');
        if ($b->status !== 'siap') {
            throw new Tolak('Batch ini sudah ditandai dibayar.');
        }
        if (! $ref && ! $bukti) {
            throw new Tolak('Lampirkan bukti transfer atau tulis nomor referensinya.');
        }
        if ($tanggal > now()->toDateString() || $tanggal <= $b->periode.'-01') {
            throw new Tolak('Tanggal transfernya belum benar.');
        }
        DB::table('honor_batch')->where('id', $id)->update($s = ['status' => 'dibayar', 'tanggal_transfer' => $tanggal, 'bukti_ref' => $ref, 'bukti_path' => $bukti, 'dibayar_oleh' => $u->id, 'updated_at' => now()]);
        $this->catat('batch', $id, 'bayar', null, ['status' => 'siap'], $s, $u);

        return DB::table('honor_batch')->find($id);
    }

    /** Tanda bayar yang keliru dicabut. Isi batch dan angkanya tetap. */
    public function batalBayar(User $u, int $id, string $alasan): void
    {
        $b = DB::table('honor_batch')->lockForUpdate()->find($id);
        if (! $b || $b->status !== 'dibayar') {
            throw new Tolak('Batch ini belum ditandai dibayar.');
        }
        DB::table('honor_batch')->where('id', $id)->update(['status' => 'siap', 'tanggal_transfer' => null, 'bukti_ref' => null, 'bukti_path' => null, 'dibayar_oleh' => null, 'updated_at' => now()]);
        $this->catat('batch', $id, 'batal.bayar', $alasan, array_intersect_key((array) $b, array_flip(['status', 'tanggal_transfer', 'bukti_ref', 'bukti_path', 'dibayar_oleh'])), ['status' => 'siap'], $u);
    }

    /**
     * Aturan yang sudah berlaku tidak pernah ditimpa: perubahannya jadi baris baru buat tulisan yang diterima sejak tanggal mulainya.
     * Aturan yang belum berlaku boleh diubah langsung, karena belum ada tulisan yang memakainya.
     */
    public function ubahAturan(User $u, array $v): object
    {
        $nanti = AturanHonor::menunggu($v['jenis']);
        $kini = $nanti ?? AturanHonor::pada($v['jenis'], now());
        $tarif = [];
        foreach (AturanHonor::tarif($kini) as $i => $p) {
            $tarif[] = ['min' => $p['min'], 'honor' => (int) $v['tarif'][$i]];
        }
        for ($i = 1; $i < count($tarif); $i++) {
            if ($tarif[$i]['honor'] > $tarif[$i - 1]['honor']) {
                throw new Tolak('Honor nilai yang lebih rendah nggak boleh lebih besar.');
            }
        }
        [$bawah, $atas] = AturanHonor::BATAS[$v['jenis']];
        if ($tarif[0]['honor'] > $atas || $v['minimal'] < $bawah || $v['minimal'] > $atas) {
            throw new Tolak('Honor mutu '.AturanHonor::JENIS[$v['jenis']].' harus antara Rp'.number_format($bawah, 0, ',', '.').' dan Rp'.number_format($atas, 0, ',', '.').' per tulisan.');
        }
        $data = ['ambang' => $v['ambang'], 'tarif' => json_encode($tarif), 'khusus' => $v['jenis'] === 'r' ? $v['khusus'] : null, 'khusus_dihitung' => (bool) ($v['khusus_dihitung'] ?? true), 'minimal' => $v['minimal'], 'usulan' => false, 'alasan' => $v['alasan'], 'oleh' => $u->id, 'updated_at' => now()];
        if ($nanti) {
            DB::table('honor_aturan')->where('id', $id = $nanti->id)->update($data);
        } else {
            if (empty($v['mulai'])) {
                throw new Tolak('Isi tanggal mulainya.');
            }
            $id = DB::table('honor_aturan')->insertGetId($data + ['jenis' => $v['jenis'], 'berlaku_mulai' => self::mulai($v['mulai']), 'created_at' => now()]);
        }
        $baru = DB::table('honor_aturan')->find($id);
        $this->catat('aturan', $id, 'aturan', $v['alasan'], (array) $kini, (array) $baru, $u);

        return $baru;
    }

    /** Hari ini berarti mulai sekarang, jadi tulisan yang masuk tadi pagi tetap memakai aturan lama */
    private static function mulai(string $tanggal): string
    {
        if ($tanggal < now()->toDateString()) {
            throw new Tolak('Tanggal mulainya nggak boleh mundur, karena aturan baru cuma berlaku ke depan.');
        }

        return $tanggal > now()->toDateString() ? $tanggal.' 00:00:00' : now()->toDateTimeString();
    }

    /* ---------- Bantuan ---------- */

    public function ambil(int $id, bool $kunci = false): object
    {
        return DB::table('honor_nilai')->where('id', $id)->when($kunci, fn ($q) => $q->lockForUpdate())->first() ?? throw new Tolak('Nilainya nggak ketemu.');
    }

    private function bukanPenulis(User $u, object $n): void
    {
        if ($u->id === $n->user_id) {
            throw new Tolak('Kamu penulisnya, jadi yang menilai harus editor lain.');
        }
    }

    /** Dua editor yang membuka formulir yang sama tidak saling menimpa */
    private function cekVersi(object $n, ?string $rev): void
    {
        if ($rev !== null && $rev !== '' && $rev !== self::rev($n)) {
            throw new Tolak('Nilainya baru saja diubah editor lain. Muat ulang data dulu.');
        }
    }

    public static function rev(object $n): string
    {
        return substr(sha1(json_encode([$n->status, $n->akurasi, $n->analisis, $n->originalitas, $n->penyajian, $n->gate ? json_decode($n->gate, true) : null, $n->kekuatan, $n->perbaikan, $n->catatan, (int) $n->putaran, (int) $n->khusus, $n->dinilai_at])), 0, 12);
    }

    private function ubah(object $n, array $data, string $aksi, ?string $alasan = null, ?User $u = null): object
    {
        DB::table('honor_nilai')->where('id', $n->id)->update($data + ['updated_at' => now()]);
        $baru = $this->ambil($n->id);
        $beda = array_keys(array_filter($data, fn ($v, $k) => (string) $baru->$k !== (string) $n->$k, ARRAY_FILTER_USE_BOTH));
        if ($beda) {
            $this->catat('nilai', $n->id, $aksi, $alasan, array_intersect_key((array) $n, array_flip($beda)), array_intersect_key((array) $baru, array_flip($beda)), $u);
        }

        return $baru;
    }

    public function catat(string $objek, int $id, string $aksi, ?string $alasan, ?array $sebelum, ?array $sesudah, ?User $u = null): void
    {
        DB::table('honor_catatan')->insert(['objek' => $objek, 'objek_id' => $id, 'aksi' => $aksi, 'alasan' => $alasan ?: null, 'sebelum' => $sebelum ? json_encode($sebelum) : null, 'sesudah' => $sesudah ? json_encode($sesudah) : null, 'oleh' => $u?->id, 'nama_oleh' => $u?->name, 'created_at' => now()]);
    }
}
