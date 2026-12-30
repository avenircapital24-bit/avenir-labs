<?php

namespace App\Services\MyAvenir\Studio;

use App\Models\MyAvenir\Studio\Catatan;
use App\Models\MyAvenir\Studio\Hasil;
use App\Models\MyAvenir\Studio\Kasus;
use App\Models\MyAvenir\Studio\Kunci;
use App\Models\MyAvenir\Studio\Putusan;
use App\Models\MyAvenir\Studio\Versi;
use App\Models\User;
use App\Services\MyAvenir\DataContoh;
use App\Services\MyAvenir\Ditolak;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Training Studio, dilihat dari satu orang.
 * Semua izin diputus di sini, dan setiap akses dicatat, termasuk yang ditolak. Izin dicek sebelum transaksi supaya catatan penolakannya tidak ikut batal.
 */
class Studio
{
    /** Bagian yang dinilai orang. Sisanya dihitung Pemeriksa. */
    public const DINILAI_ORANG = ['kelengkapan', 'tesis', 'misi'];

    public const LABEL = ['data', 'hitungan', 'sumber', 'alasan', 'menolak'];

    private const KUNCI_BELUM = 'Kunci jawaban belum bisa diisi di sini. Soal, peran, dan rubriknya sudah bisa disiapkan.';

    private const RUBRIK = [['angka', 'Angka dan hitungan', 30], ['sumber', 'Sumber dan tanggal', 20], ['kelengkapan', 'Kelengkapan', 15], ['tesis', 'Tesis, kontra-tesis, dan risiko', 15], ['batas', 'Keterbatasan data', 10], ['misi', 'Penyelesaian misi', 10]];

    private ?string $peran;

    public function __construct(private User $user, private MesinUji $mesin, private Pemeriksa $pemeriksa, private DataContoh $data)
    {
        $this->peran = DB::table('studio_peran')->where('user_id', $user->getKey())->value('peran');
    }

    // Izin

    private function analis(): bool
    {
        return $this->peran === 'analis';
    }

    private function reviewer(): bool
    {
        return $this->peran === 'reviewer';
    }

    private function admin(): bool
    {
        return $this->user->hasRole('admin');
    }

    private function pembuat(Kasus $k): bool
    {
        return $k->pembuat_id !== null && $k->pembuat_id === $this->user->getKey();
    }

    private function bolehLihat(Kasus $k): bool
    {
        return $this->reviewer() || ($this->analis() && ($k->jenis === 'latihan' || $this->pembuat($k)));
    }

    /** Kasus latihan: pembuatnya dan reviewer. Kasus ujian: cuma reviewer. */
    private function bolehKunci(Kasus $k): bool
    {
        return $this->reviewer() || ($this->analis() && $k->jenis === 'latihan' && $this->pembuat($k));
    }

    /** Hasil ujian membocorkan kuncinya, jadi izinnya mengikuti jenis kasusnya, bukan pembuatnya */
    private function bolehHasil(Kasus $k): bool
    {
        return $this->reviewer() || ($this->analis() && $k->jenis === 'latihan');
    }

    private function wajib(bool $boleh, string $aksi, ?string $sasaran = null, string $pesan = 'Peranmu tidak boleh melakukan ini.'): void
    {
        Catatan::create(['user_id' => $this->user->getKey(), 'peran' => $this->peran, 'aksi' => $aksi, 'sasaran' => $sasaran, 'boleh' => $boleh]);
        abort_unless($boleh, 403, $pesan);
    }

    /**
     * Izin diperiksa dua kali: sebelum mulai, lalu sekali lagi pada baris yang sudah dikunci.
     * Tanpa yang kedua, orang bisa menulis kunci dan menyetujuinya lewat dua permintaan bersamaan.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  T  $baris
     * @param  Closure(T): bool  $boleh
     * @param  Closure(T): void  $kerja
     */
    private function dikunci(Model $baris, Closure $boleh, string $aksi, string $sasaran, string $pesan, Closure $kerja): void
    {
        $this->wajib($boleh($baris), $aksi, $sasaran, $pesan);
        $sah = DB::transaction(function () use ($baris, $boleh, $kerja) {
            $kini = $baris->newQuery()->lockForUpdate()->findOrFail($baris->getKey());
            if ($sah = $boleh($kini)) {
                $kerja($kini);
            }

            return $sah;
        });
        // Ditolak di luar transaksi, supaya catatan penolakannya tidak ikut dibatalkan
        $sah || $this->wajib(false, $aksi, $sasaran, $pesan);
    }

    // Baca

    public function keadaan(): array
    {
        // Daftarnya memuat soal ujian. Dicatat sekali, karena sesudah ini orangnya tidak bisa menjadi analis lagi.
        if ($this->reviewer() && ! Catatan::where(['user_id' => $this->user->getKey(), 'peran' => 'reviewer', 'aksi' => 'daftar.lihat'])->exists()) {
            $this->wajib(true, 'daftar.lihat');
        }
        $kasus = $this->peran ? Kasus::orderBy('nomor')->get()->filter($this->bolehLihat(...)) : collect();
        $hasil = Hasil::whereIn('kasus_id', $kasus->filter($this->bolehHasil(...))->pluck('id'))->orderByDesc('id')->get()->groupBy('kasus_id');
        $tim = $this->admin() ? User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->orderBy('name')->get(['id', 'name', 'email']) : collect();
        $peran = DB::table('studio_peran')->pluck('peran', 'user_id');

        return [
            'peran' => $this->peran,
            'admin' => $this->admin(),
            'kunci' => self::kunciBisa(),
            'contoh' => (bool) config('my_avenir.studio_contoh'),
            'agen' => MesinUji::VERSI,
            'rubrik' => ['versi' => $this->rubrik()->versi] + $this->rubrik()->isi,
            'kasus' => $kasus->map(fn ($k) => $this->ringkas($k, $hasil->get($k->id)))->values()->all(),
            'tim' => $tim->map(fn ($u) => ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'peran' => $peran[$u->id] ?? null])->all(),
            'catatan' => $this->reviewer() || $this->admin() ? $this->catatan() : [],
        ];
    }

    private function ringkas(Kasus $k, ?Collection $hasil): array
    {
        $soal = $this->versi('soal', $k->id);
        [$kini, $lalu] = [$hasil?->get(0), $hasil?->get(1)];
        $jumlah = fn (?Hasil $h) => $h ? round(array_sum($h->periksa['skor']), 1) : null;

        return ['id' => $k->id, 'nomor' => $k->nomor, 'jenis' => $k->jenis, 'kategori' => $k->kategori, 'status' => $k->status, 'soal' => $soal?->isi['soal'], 'soal_versi' => $k->soal_versi, 'ada_kunci' => $k->kunci_versi > 0,
            'milikku' => $this->pembuat($k), 'otomatis' => $jumlah($kini), 'otomatis_lalu' => $jumlah($lalu), 'kritis' => (bool) ($kini->periksa['kritis'] ?? []), 'total' => $kini ? $this->nilaiDisetujui($kini) : null];
    }

    public function buka(string $id): array
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->bolehLihat($k), 'kasus.buka', $k->nomor);
        $hasil = $this->bolehHasil($k) ? Hasil::where('kasus_id', $k->id)->orderByDesc('id')->limit(20)->get() : collect();
        $putusan = Putusan::where('jenis', 'kasus')->where('induk', $k->id)->orderByDesc('id')->get();
        $nama = $this->nama();

        return $this->ringkas($k, $hasil) + [
            'versi' => $k->versi(),
            'kunci_versi' => $this->bolehKunci($k) ? $k->kunci_versi : null,
            'riwayat' => Versi::where('jenis', 'soal')->where('induk', $k->id)->orderByDesc('versi')->get()->map(fn ($v) => ['versi' => $v->versi, 'soal' => $v->isi['soal'], 'alat' => $v->isi['alat'], 'per' => $v->isi['per'], 'sidik' => substr($v->sidik, 0, 12), 'oleh' => $nama($v->oleh), 'waktu' => $v->created_at->toIso8601String()])->all(),
            'putusan' => $putusan->map(fn ($p) => ['versi' => $p->versi, 'setuju' => $p->setuju, 'catatan' => $p->catatan, 'oleh' => $nama($p->oleh), 'waktu' => $p->created_at->toIso8601String()])->all(),
            'hasil' => $hasil->map(fn ($h) => $this->hasil($h, $k, $nama))->all(),
            'boleh' => [
                'soal' => $this->analis() && $this->pembuat($k), 'kunci' => $this->bolehKunci($k), 'tulisKunci' => $this->bolehTulisKunci($k),
                'ajukan' => $this->analis() && $this->pembuat($k) && $k->status === 'draf' && ($k->jenis === 'ujian' || $k->kunci_versi > 0 || self::kunciBisa()), 'putus' => $this->bolehPutus($k) && $k->status === 'diajukan' && $k->kunci_versi > 0,
                'jalankan' => $this->bolehHasil($k) && $k->status === 'disetujui',
            ],
        ];
    }

    private function hasil(Hasil $h, Kasus $k, callable $nama): array
    {
        $v = Versi::where('jenis', 'nilai')->where('induk', $h->id)->orderByDesc('versi')->get();
        $p = Putusan::where('jenis', 'nilai')->where('induk', $h->id)->get()->keyBy('versi');

        return ['id' => $h->id, 'soal_versi' => $h->soal_versi, 'kunci_versi' => $h->kunci_versi, 'rubrik_versi' => $h->rubrik_versi, 'agen_versi' => $h->agen_versi, 'data' => substr($h->data_sidik, 0, 12), 'jawaban' => $h->jawaban, 'periksa' => $h->periksa, 'waktu' => $h->created_at->toIso8601String(),
            'nilai' => $v->map(fn ($n) => ['versi' => $n->versi, 'oleh' => $nama($n->oleh), 'waktu' => $n->created_at->toIso8601String(), 'putusan' => ($x = $p->get((string) $n->versi)) ? ['setuju' => $x->setuju, 'catatan' => $x->catatan, 'oleh' => $nama($x->oleh)] : null] + $n->isi)->all(),
            'bolehPutus' => ($n = $v->first()) && ! $p->has((string) $n->versi) && $this->bolehPutusNilai($k, $n)];
    }

    /** Kunci dibuka lewat alamatnya sendiri, supaya setiap pembukaannya tercatat */
    public function kunci(string $id): array
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->bolehKunci($k), 'kunci.buka', $k->nomor, 'Kunci kasus ini bukan untuk peranmu.');
        $nama = $this->nama();

        return Kunci::where('kasus_id', $k->id)->orderByDesc('versi')->get()->map(fn ($x) => ['versi' => $x->versi, 'oleh' => $nama($x->oleh), 'waktu' => $x->created_at->toIso8601String()] + $x->isi)->all();
    }

    // Tulis kasus

    public function buat(array $x): Kasus
    {
        $this->wajib($this->analis(), 'kasus.buat');

        return $this->bergiliran(function () use ($x) {
            $n = Kasus::where('nomor', 'like', 'K%')->pluck('nomor')->map(fn ($s) => (int) substr($s, 1))->max() + 1;

            return $this->kasusBaru(sprintf('K%02d', $n), $x);
        });
    }

    private function kasusBaru(string $nomor, array $x): Kasus
    {
        $k = Kasus::create(['nomor' => $nomor, 'jenis' => $x['jenis'], 'kategori' => $x['kategori'], 'pembuat_id' => $this->user->getKey()]);
        $this->simpanSoal($k, $x);

        return $k;
    }

    public function soalBaru(string $id, array $x): void
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->analis() && $this->pembuat($k), 'soal.ubah', $k->nomor, 'Soal cuma bisa diubah pembuatnya.');
        DB::transaction(function () use ($id, $x) {
            $k = $this->kunciBaris($id, 'soal_versi', $x['dasar']);
            $this->simpanSoal($k, $x);
            $k->update(['status' => 'draf']);
        });
    }

    private function simpanSoal(Kasus $k, array $x): void
    {
        $alat = array_values($x['alat']);
        // Datanya dibekukan bersama soal, jadi hasil lama tetap bisa diulang walau data contohnya berubah
        $potongan = array_combine($alat, array_map(fn ($a) => $a === 'teknikal' ? $this->data->teknikal() : $this->data->fundamental(), $alat));
        $this->simpanVersi('soal', $k->id, $k->soal_versi, ['soal' => trim($x['soal']), 'alat' => $alat, 'per' => implode(', ', array_column($potongan, 'per')), 'potongan' => $potongan]);
        $k->update(['soal_versi' => $k->soal_versi + 1]);
    }

    /** Selama belum dibuka, soal, peran, dan rubrik tetap bisa disiapkan */
    private static function kunciBisa(): bool
    {
        return (bool) config('my_avenir.studio_kunci');
    }

    private function bolehTulisKunci(Kasus $k): bool
    {
        return self::kunciBisa() && ($k->jenis === 'latihan' ? $this->analis() && $this->pembuat($k) : $this->reviewer() && ! $this->pembuat($k));
    }

    public function kunciBaru(string $id, array $x): void
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->bolehTulisKunci($k), 'kunci.tulis', $k->nomor, ! self::kunciBisa() ? self::KUNCI_BELUM : ($k->jenis === 'ujian' ? 'Kunci kasus ujian ditulis reviewer yang bukan pembuat soalnya.' : 'Kunci kasus latihan ditulis pembuatnya.'));
        DB::transaction(function () use ($id, $x) {
            $k = $this->kunciBaris($id, 'kunci_versi', $x['dasar']);
            $this->simpanKunci($k, $x['isi']);
            // Kasus yang sudah disetujui perlu disetujui lagi, karena kuncinya berubah
            $k->update(['status' => $k->jenis === 'ujian' && $k->status !== 'draf' ? 'diajukan' : 'draf']);
        });
    }

    private function simpanKunci(Kasus $k, array $isi): void
    {
        Kunci::create(['kasus_id' => $k->id, 'versi' => $k->kunci_versi + 1, 'isi' => $isi, 'oleh' => $this->user->getKey()]);
        $k->update(['kunci_versi' => $k->kunci_versi + 1]);
    }

    public function ajukan(string $id): void
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->analis() && $this->pembuat($k), 'kasus.ajukan', $k->nomor, 'Kasus cuma bisa diajukan pembuatnya.');
        DB::transaction(function () use ($id) {
            $k = Kasus::lockForUpdate()->findOrFail($id);
            $k->status === 'draf' || throw new Ditolak('Kasus ini sudah '.$k->status.'.');
            $k->jenis === 'ujian' || $k->kunci_versi > 0 || throw new Ditolak(self::kunciBisa() ? 'Tulis kuncinya dulu.' : self::KUNCI_BELUM);
            Putusan::where(['jenis' => 'kasus', 'induk' => $k->id, 'versi' => $k->versi()])->exists() && throw new Ditolak('Versi ini sudah diputus. Betulkan dulu soal atau kuncinya.');
            $k->update(['status' => 'diajukan']);
        });
    }

    private function bolehPutus(Kasus $k): bool
    {
        return $this->reviewer() && ! $this->pembuat($k) && Kunci::where('kasus_id', $k->id)->where('versi', $k->kunci_versi)->value('oleh') !== $this->user->getKey();
    }

    public function putusKasus(string $id, string $versi, bool $setuju, ?string $catatan): void
    {
        $k = Kasus::findOrFail($id);
        $pesan = $this->reviewer() ? 'Kamu yang menulis soal atau kuncinya, jadi orang lain yang memutuskan.' : 'Cuma reviewer yang bisa memutuskan.';
        $this->dikunci($k, $this->bolehPutus(...), 'kasus.putus', $k->nomor, $pesan, function (Kasus $k) use ($versi, $setuju, $catatan) {
            $k->status === 'diajukan' || throw new Ditolak('Kasus ini tidak sedang diajukan.');
            $k->versi() === $versi || throw new Ditolak('Kasusnya sudah berubah. Baca versi terbarunya dulu.');
            $k->kunci_versi > 0 || throw new Ditolak('Kuncinya belum ditulis.');
            $this->putusan('kasus', $k->id, $versi, $setuju, $catatan);
            $k->update(['status' => $setuju ? 'disetujui' : 'draf']);
        });
    }

    // Uji dan nilai

    public function jalankan(string $id): void
    {
        $k = Kasus::findOrFail($id);
        $this->wajib($this->bolehHasil($k), 'uji.jalankan', $k->nomor, 'Kasus ujian cuma dijalankan reviewer.');
        $k->status === 'disetujui' || throw new Ditolak('Kasusnya belum disetujui.');
        $this->uji($k, (string) Str::ulid());
    }

    /** Menjalankan ulang semua kasus yang sudah disetujui @return int jumlah kasus */
    public function ujiUlang(): int
    {
        $this->wajib($this->reviewer(), 'uji.ulang');
        $semua = Kasus::where('status', 'disetujui')->orderBy('nomor')->get();
        $semua->isEmpty() && throw new Ditolak('Belum ada kasus yang disetujui.');
        $putaran = (string) Str::ulid();
        DB::transaction(fn () => $semua->each(fn ($k) => $this->uji($k, $putaran)));

        return $semua->count();
    }

    private function uji(Kasus $k, string $putaran): void
    {
        $soal = $this->versi('soal', $k->id, $k->soal_versi);
        $jawaban = $this->mesin->kerjakan(SoalUji::dari($soal));

        // Kunci baru dibaca sesudah jawabannya jadi
        $rubrik = $this->rubrik();
        $kunci = Kunci::where('kasus_id', $k->id)->where('versi', $k->kunci_versi)->firstOrFail();
        Hasil::create(['kasus_id' => $k->id, 'putaran' => $putaran, 'soal_versi' => $k->soal_versi, 'kunci_versi' => $k->kunci_versi, 'rubrik_versi' => $rubrik->versi, 'agen_versi' => MesinUji::VERSI, 'data_sidik' => self::sidik($soal->isi['potongan']),
            'jawaban' => $jawaban, 'periksa' => $this->pemeriksa->periksa($soal->isi['soal'], $jawaban, $kunci->isi, $rubrik->isi), 'oleh' => $this->user->getKey()]);
    }

    public function nilai(string $id, array $x): Kasus
    {
        $h = Hasil::findOrFail($id);
        $k = Kasus::findOrFail($h->kasus_id);
        $this->wajib($this->bolehHasil($k), 'nilai.tulis', $k->nomor);
        $bobot = array_column($this->versi('rubrik', 'rubrik', $h->rubrik_versi)->isi['bagian'], 'bobot', 'kunci');
        foreach (self::DINILAI_ORANG as $b) {
            $x['skor'][$b] <= $bobot[$b] || throw new Ditolak("Nilai $b paling tinggi {$bobot[$b]}.");
        }
        $skor = array_map(floatval(...), $x['skor']) + $h->periksa['skor'];
        DB::transaction(function () use ($h, $x, $skor) {
            Hasil::lockForUpdate()->findOrFail($h->id);
            $kini = (int) Versi::where('jenis', 'nilai')->where('induk', $h->id)->max('versi');
            $kini === $x['dasar'] || throw new Ditolak("Nilainya sudah di versi $kini. Baca dulu, lalu nilai lagi.");
            $this->simpanVersi('nilai', $h->id, $kini, ['skor' => $skor, 'total' => round(array_sum($skor), 1), 'label' => array_values($x['label']), 'koreksi' => trim($x['koreksi'] ?? '')]);
        });

        return $k;
    }

    private function bolehPutusNilai(Kasus $k, Versi $nilai): bool
    {
        return $this->reviewer() && ! $this->pembuat($k) && $nilai->oleh !== $this->user->getKey();
    }

    public function putusNilai(string $id, int $versi, bool $setuju, ?string $catatan): Kasus
    {
        $h = Hasil::findOrFail($id);
        $k = Kasus::findOrFail($h->kasus_id);
        $this->versi('nilai', $h->id, $versi) ?? abort(404);
        $pesan = $this->reviewer() ? 'Kamu yang membuat kasus atau nilainya, jadi orang lain yang memutuskan.' : 'Cuma reviewer yang bisa memutuskan.';
        $this->dikunci($h, fn (Hasil $h) => $this->bolehPutusNilai($k, $this->versi('nilai', $h->id, $versi)), 'nilai.putus', $k->nomor, $pesan, function (Hasil $h) use ($versi, $setuju, $catatan) {
            (int) Versi::where('jenis', 'nilai')->where('induk', $h->id)->max('versi') === $versi || throw new Ditolak('Nilainya sudah diperbarui. Baca versi terbarunya dulu.');
            $this->putusan('nilai', $h->id, (string) $versi, $setuju, $catatan);
        });

        return $k;
    }

    private function nilaiDisetujui(Hasil $h): ?float
    {
        $v = $this->versi('nilai', $h->id);

        return $v && Putusan::where(['jenis' => 'nilai', 'induk' => $h->id, 'versi' => (string) $v->versi, 'setuju' => true])->exists() ? $v->isi['total'] : null;
    }

    // Rubrik, peran, contoh

    public function rubrik(): Versi
    {
        if (! Versi::where('jenis', 'rubrik')->exists()) {
            $isi = ['bagian' => array_map(fn ($r) => ['kunci' => $r[0], 'nama' => $r[1], 'bobot' => $r[2], 'orang' => in_array($r[0], self::DINILAI_ORANG, true)], self::RUBRIK)];
            DB::table('studio_versi')->insertOrIgnore(['jenis' => 'rubrik', 'induk' => 'rubrik', 'versi' => 1, 'isi' => json_encode($isi), 'sidik' => self::sidik($isi), 'created_at' => now()]);
        }

        return $this->versi('rubrik', 'rubrik');
    }

    /**
     * Baris rubrik dikunci supaya dua orang tidak mendapat nomor kasus yang sama.
     * Kuncinya harus perintah pertama: MySQL membekukan pandangan transaksi pada pembacaan pertamanya.
     */
    private function bergiliran(Closure $kerja): mixed
    {
        $this->rubrik();

        return DB::transaction(function () use ($kerja) {
            Versi::where('jenis', 'rubrik')->lockForUpdate()->get(['id']);

            return $kerja();
        });
    }

    /** @param  array<string, int>  $bobot */
    public function rubrikBaru(int $dasar, array $bobot): void
    {
        $this->wajib($this->reviewer(), 'rubrik.ubah');
        $r = $this->rubrik();
        $r->versi === $dasar || throw new Ditolak("Rubriknya sudah di versi {$r->versi}.");
        array_sum($bobot) === 100 || throw new Ditolak('Jumlah bobotnya harus 100.');
        $this->simpanVersi('rubrik', 'rubrik', $dasar, ['bagian' => array_map(fn ($b) => ['bobot' => $bobot[$b['kunci']]] + $b, $r->isi['bagian'])]);
    }

    public function aturPeran(string $id, ?string $peran): void
    {
        $this->wajib($this->admin(), 'peran.atur', $id, 'Cuma admin yang mengatur peran.');
        $u = User::findOrFail($id);
        $u->hasRole('admin') || throw new Ditolak('Cuma admin yang bisa diberi peran.');
        if ($peran === 'analis' && Catatan::where('user_id', $id)->where('peran', 'reviewer')->where('boleh', true)->whereIn('aksi', ['daftar.lihat', 'kunci.buka', 'kunci.tulis', 'kasus.buka'])->exists()) {
            throw new Ditolak('Orang ini pernah melihat kasus sebagai reviewer, jadi tidak bisa menjadi analis.');
        }
        $peran ? DB::table('studio_peran')->updateOrInsert(['user_id' => $id], ['peran' => $peran, 'updated_at' => now()]) : DB::table('studio_peran')->where('user_id', $id)->delete();
    }

    /** Analis memasukkan sepuluh soal contoh dan kunci latihannya. Reviewer mengisi kunci ujiannya. Yang sudah ada dilewati. */
    public function contoh(): void
    {
        abort_unless(config('my_avenir.studio_contoh') && self::kunciBisa(), 404);
        $this->wajib($this->analis() || $this->reviewer(), 'contoh.isi');
        $this->bergiliran(function () {
            foreach (KasusContoh::SOAL as $nomor => [$jenis, $kategori, $soal, $alat]) {
                $k = Kasus::where('nomor', $nomor)->first();
                if (! $k && $this->analis()) {
                    $k = $this->kasusBaru($nomor, compact('jenis', 'kategori', 'soal') + ['alat' => [$alat]]);
                }
                if ($k && $k->kunci_versi === 0 && $this->bolehTulisKunci($k)) {
                    $this->simpanKunci($k, KasusContoh::kunci($nomor));
                }
            }
        });
    }

    // Alat

    private function catatan(): array
    {
        $nama = $this->nama();

        return Catatan::orderByDesc('id')->limit(60)->get()->map(fn ($c) => ['id' => $c->id, 'nama' => $nama($c->user_id), 'peran' => $c->peran, 'aksi' => $c->aksi, 'sasaran' => $c->aksi === 'peran.atur' ? $nama($c->sasaran) : $c->sasaran, 'boleh' => $c->boleh, 'waktu' => $c->created_at->toIso8601String()])->all();
    }

    private function nama(): callable
    {
        $ada = [];

        return function (?string $id) use (&$ada) {
            return $id === null ? '-' : $ada[$id] ??= User::whereKey($id)->value('name') ?? 'Akun terhapus';
        };
    }

    private function versi(string $jenis, string $induk, ?int $versi = null): ?Versi
    {
        return Versi::where('jenis', $jenis)->where('induk', $induk)->when($versi, fn ($q) => $q->where('versi', $versi))->orderByDesc('versi')->first();
    }

    private function simpanVersi(string $jenis, string $induk, int $dasar, array $isi): void
    {
        Versi::create(['jenis' => $jenis, 'induk' => $induk, 'versi' => $dasar + 1, 'isi' => $isi, 'sidik' => self::sidik($isi), 'oleh' => $this->user->getKey()]);
    }

    private function putusan(string $jenis, string $induk, string $versi, bool $setuju, ?string $catatan): void
    {
        Putusan::where(compact('jenis', 'induk', 'versi'))->exists() && throw new Ditolak('Versi ini sudah diputus.');
        Putusan::create(compact('jenis', 'induk', 'versi', 'setuju', 'catatan') + ['oleh' => $this->user->getKey()]);
    }

    private function kunciBaris(string $id, string $kolom, int $dasar): Kasus
    {
        $k = Kasus::lockForUpdate()->findOrFail($id);

        return $k->{$kolom} === $dasar ? $k : throw new Ditolak("Kasus ini sudah di versi {$k->{$kolom}}. Muat ulang dulu, lalu ubah lagi.");
    }

    private static function sidik(array $isi): string
    {
        return hash('sha256', json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
