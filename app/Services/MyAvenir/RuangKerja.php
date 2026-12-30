<?php

namespace App\Services\MyAvenir;

use App\Models\MyAvenir\Agen;
use App\Models\MyAvenir\Kejadian;
use App\Models\MyAvenir\Misi;
use App\Models\MyAvenir\Pesan;
use App\Models\MyAvenir\Tesis;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Semua yang dimiliki satu akun di My Avenir. Pemiliknya ditentukan sekali di sini, dari sesi masuk, dan tidak pernah dari isi permintaan.
 * Yang ditulis selama akunnya boleh membaca data Avenir ditandai `asli`. Begitu haknya dicabut, isi itu disembunyikan, tidak dihapus, dan terlihat lagi kalau haknya kembali.
 */
class RuangKerja
{
    private readonly bool $asli;

    /** Kenapa jawaban berikutnya dari aturan tetap, bukan AI. Ikut ditulis di pesannya. */
    public ?string $sebabAturan = null;

    public function __construct(public readonly User $user)
    {
        $this->asli = DataAvenir::boleh($user);
    }

    public function misiTerlihat(): Builder
    {
        return $this->asli ? Misi::milik($this->user) : $this->misiContoh();
    }

    public function tesisTerlihat(): Builder
    {
        return Tesis::milik($this->user)->unless($this->asli, fn ($q) => $q->where('kode', DataContoh::KODE)
            ->whereDoesntHave('riwayat', fn ($v) => $v->whereIn('kejadian_id', Kejadian::milik($this->user)->whereNotNull('misi_id')->whereNotIn('misi_id', $this->misiContoh()->select('id'))->select('id'))));
    }

    public function kejadianTerlihat(): Builder
    {
        return Kejadian::milik($this->user)->unless($this->asli, fn ($q) => $q->whereNull('rincian->asli')->where($this->bukanMisiAsli(...)));
    }

    private function pesanTerlihat(): Builder
    {
        return Pesan::milik($this->user)->unless($this->asli, fn ($q) => $q->whereNull('lampiran->asli')->where($this->bukanMisiAsli(...)));
    }

    /** Misi emiten contoh yang batasnya tidak memakai angka makro sungguhan */
    private function misiContoh(): Builder
    {
        return Misi::milik($this->user)->where('kode', DataContoh::KODE)->where('pemicu', 'not like', '%"seri"%');
    }

    private function bukanMisiAsli(Builder $q): void
    {
        $q->whereNull('misi_id')->orWhereIn('misi_id', $this->misiContoh()->select('id'));
    }

    public function agen(): Agen
    {
        // insertOrIgnore: dua tab yang dibuka bersamaan tetap menghasilkan satu agent
        DB::table('agen')->insertOrIgnore(['user_id' => $this->user->getKey(), 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);

        return Agen::milik($this->user)->firstOrFail();
    }

    public function misi(string $id): Misi
    {
        return $this->misiTerlihat()->findOrFail($id);
    }

    public function tesis(string $id): Tesis
    {
        return $this->tesisTerlihat()->findOrFail($id);
    }

    public function kejadian(int $id): Kejadian
    {
        return $this->kejadianTerlihat()->findOrFail($id);
    }

    public function pesan(string $peran, string $isi, ?array $lampiran = null, ?Misi $misi = null): Pesan
    {
        if ($this->sebabAturan && $peran === 'agen') {
            $lampiran = ($lampiran ?? []) + ['sebab' => $this->sebabAturan];
        }

        return Pesan::buatUntuk($this->user, ['peran' => $peran, 'isi' => $isi, 'lampiran' => $this->asli ? ($lampiran ?? []) + ['asli' => true] : $lampiran, 'misi_id' => $misi?->id]);
    }

    /** @return list<Pesan> pesan terakhir yang boleh dilihat akun ini, yang terlama di depan */
    public function riwayat(int $n): array
    {
        return $this->pesanTerlihat()->orderByDesc('id')->limit($n)->get()->reverse()->values()->all();
    }

    /** Mencatat satu kejadian. Dengan kunci yang sudah pernah dipakai hasilnya null: kejadian yang sama tidak dicatat dua kali. */
    public function catat(string $jenis, string $judul, array $rincian = [], ?Misi $misi = null, bool $alert = false, ?string $kunci = null): ?Kejadian
    {
        $baris = ['user_id' => $this->user->getKey(), 'misi_id' => $misi?->id, 'jenis' => $jenis, 'judul' => mb_substr($judul, 0, 200), 'rincian' => json_encode($rincian + ($this->asli ? ['asli' => true] : []), JSON_UNESCAPED_UNICODE), 'alert' => $alert, 'kunci' => $kunci === null ? null : hash('sha256', $kunci), 'created_at' => now()];
        if ($kunci === null) {
            return Kejadian::milik($this->user)->findOrFail(DB::table('agen_kejadian')->insertGetId($baris));
        }

        return DB::table('agen_kejadian')->insertOrIgnore($baris) ? Kejadian::milik($this->user)->where('kunci', $baris['kunci'])->firstOrFail() : null;
    }

    public function pindahkan(Misi $misi, string $ke): void
    {
        DB::transaction(function () use ($misi, $ke) {
            $m = Misi::milik($this->user)->lockForUpdate()->findOrFail($misi->id);
            if (! in_array($ke, Misi::PINDAH[$m->status], true)) {
                throw new Ditolak('Misi ini sudah '.self::STATUS[$m->status].', jadi tidak bisa diubah begitu.');
            }
            $baru = $m->status === 'usulan' && $ke === 'berjalan';
            $m->update(['status' => $ke] + ($baru ? ['dikonfirmasi_at' => now()] : []));
            $this->catat('misi', ($baru ? 'Misi dimulai: ' : ['berjalan' => 'Misi dilanjutkan: ', 'jeda' => 'Misi dijeda: ', 'dihentikan' => 'Misi dihentikan: '][$ke]).$m->tujuan, [], $m);
            if ($baru && ! Tesis::milik($this->user)->where('kode', $m->kode)->exists()) {
                $this->versiBaru(Tesis::buatUntuk($this->user, ['kode' => $m->kode]), 0, [
                    'ringkas' => 'Tulis alasanmu tertarik ke '.$m->kode.' di sini.', 'asumsi' => [], 'risiko' => [], 'batal' => array_map(AgenContoh::kalimatPemicu(...), $m->pemicu),
                ], 'Dibuat dari misi pertama');
            }
        });
    }

    /** Menambah versi tesis. $dasar versi yang sedang dilihat pengguna: kalau sudah ada yang lebih baru, ditolak supaya tidak saling menimpa. */
    public function versiBaru(Tesis $tesis, int $dasar, array $isi, string $alasan, ?Kejadian $kejadian = null): Tesis
    {
        return DB::transaction(function () use ($tesis, $dasar, $isi, $alasan, $kejadian) {
            $t = Tesis::milik($this->user)->lockForUpdate()->findOrFail($tesis->id);
            if ($t->versi !== $dasar) {
                throw new Ditolak("Tesis ini sudah di versi {$t->versi}. Muat ulang dulu, lalu ubah lagi.");
            }
            $t->riwayat()->create(['versi' => $dasar + 1, 'isi' => $isi, 'alasan' => $alasan, 'kejadian_id' => $kejadian?->id]);
            $t->update(['versi' => $dasar + 1]);
            $this->catat('tesis', "Tesis {$t->kode} versi ".($dasar + 1).': '.$alasan);

            return $t;
        });
    }

    /** Menghapus seluruh isi ruang kerja akun ini. Tesis dan catatan yang tidak bisa diubah pun ikut, karena ini hak pemiliknya. Agent yang sedang dijeda tetap dijeda. */
    public function hapusSemua(): void
    {
        DB::transaction(function () {
            $status = $this->agen()->status;
            foreach (['agen_pesan', 'agen_kejadian', 'agen_tesis', 'agen_misi', 'agen'] as $t) {
                if ($t === 'agen_tesis') {
                    DB::table('agen_tesis_versi')->whereIn('tesis_id', DB::table('agen_tesis')->where('user_id', $this->user->getKey())->select('id'))->delete();
                }
                DB::table($t)->where('user_id', $this->user->getKey())->delete();
            }
            $this->agen()->update(['status' => $status]);
        });
    }

    public const STATUS = ['usulan' => 'menunggu persetujuan', 'berjalan' => 'berjalan', 'jeda' => 'dijeda', 'dihentikan' => 'dihentikan'];

    /** Isi halaman. Cuma milik akun ini. */
    public function keadaan(): array
    {
        $agen = $this->agen();
        $waktu = fn ($t) => $t?->toIso8601String();

        return [
            'agen' => ['status' => $agen->status],
            'ai' => $this->asli ? app(JatahAi::class)->keadaan($this->user) : null,
            'tersembunyi' => ! $this->asli && (Misi::milik($this->user)->count() > $this->misiTerlihat()->count() || Pesan::milik($this->user)->count() > $this->pesanTerlihat()->count()),
            'misi' => $this->misiTerlihat()->orderByDesc('id')->limit(20)->get()->map(fn ($m) => ['id' => $m->id, 'kode' => $m->kode, 'tujuan' => $m->tujuan, 'status' => $m->status, 'pemicu' => array_map(AgenContoh::kalimatPemicu(...), $m->pemicu), 'dibuat' => $waktu($m->created_at)])->all(),
            'tesis' => $this->tesisTerlihat()->with('riwayat')->orderBy('kode')->get()->map(fn ($t) => ['id' => $t->id, 'kode' => $t->kode, 'versi' => $t->versi, 'riwayat' => $t->riwayat->map(fn ($v) => ['versi' => $v->versi, 'isi' => $v->isi, 'alasan' => $v->alasan, 'kejadian_id' => $v->kejadian_id, 'waktu' => $waktu($v->created_at)])->all()])->all(),
            'kejadian' => $this->kejadianTerlihat()->orderByDesc('id')->limit(config('my_avenir.kejadian_tampil'))->get()->map(fn ($k) => ['id' => $k->id, 'misi_id' => $k->misi_id, 'jenis' => $k->jenis, 'judul' => $k->judul, 'alert' => $k->alert, 'dibaca' => $k->dibaca_at !== null, 'waktu' => $waktu($k->created_at)])->all(),
            'pesan' => $this->pesanTerlihat()->orderByDesc('id')->limit(config('my_avenir.pesan_tampil'))->get()->reverse()->values()->map(fn ($p) => ['id' => $p->id, 'peran' => $p->peran, 'isi' => $p->isi, 'lampiran' => array_diff_key($p->lampiran ?? [], ['asli' => 1]) ?: null, 'waktu' => $waktu($p->created_at)])->all(),
        ];
    }
}
