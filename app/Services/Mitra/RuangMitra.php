<?php

namespace App\Services\Mitra;

use App\Models\Article;
use App\Models\Partner;
use App\Models\Research;
use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\Cms\JadwalTerbit;
use App\Services\Cms\Tulisan;
use Illuminate\Support\Facades\DB;

/**
 * Data workspace mitra. Semua query dibatasi ke tulisan milik akun yang diminta, dan kolomnya disebut satu per satu,
 * jadi data mitra lain dan akun tim tidak pernah ikut. Hari ditulis sebagai nomor, sama dengan dashboard admin (DasborData::T = hari ini).
 */
class RuangMitra
{
    public function __construct(private DasborData $hitung) {}

    public function data(User $u): array
    {
        return [
            'jam' => now()->format('H.i'),
            'tulisan' => [...$this->tulisan('a', $u->id), ...$this->tulisan('r', $u->id)],
            'pendapatan' => Pendapatan::kartu($u->id),
            'profil' => $this->profil($u),
        ];
    }

    private function tulisan(string $t, string $userId): array
    {
        $rows = $t === 'a'
            ? Article::query()->where('user_id', $userId)->withCount(['likes', 'comments', 'shares'])
                ->get(['id', 'title', 'slug', 'category', 'badge', 'status', 'rejection_reason', 'published_at', 'created_at', 'updated_at'])
            : Research::query()->where('author_id', $userId)->withCount(['likes', 'comments', 'polyComments', 'shares'])
                ->get(['id', 'title', 'slug', 'sector', 'ticker', 'recommendation', 'report_type', 'status', 'rejection_reason', 'scheduled_at', 'date', 'created_at', 'updated_at']);
        $baca = $this->tayangan($t, $rows->pluck('id')->all());

        return $rows->map(function ($x) use ($t, $baca) {
            $status = match (true) {
                $x->status === 'published' => 'terbit',
                $x->status === JadwalTerbit::STATUS => 'jadwal',
                in_array($x->status, Tulisan::MENUNGGU) => 'pending',
                $x->status === 'rejected' => 'ditolak',
                default => 'draft',
            };
            $kapan = in_array($status, ['terbit', 'jadwal']) ? Tulisan::waktu($x) : ($x->updated_at ?: $x->created_at);

            return [
                'id' => $t.$x->id, 't' => $t, 'judul' => trim((string) $x->title) ?: 'Tanpa judul', 'status' => $status,
                'day' => $this->hitung->hari($kapan ?? $x->created_at) ?? DasborData::T, 'jam' => $status === 'jadwal' ? DasborData::pukul($kapan) : '',
                'catatan' => trim((string) $x->rejection_reason), 'url' => $status === 'terbit' && $x->slug ? ($t === 'a' ? '/artikel/' : '/katalog/').$x->slug : null,
                'suka' => (int) $x->likes_count, 'komentar' => (int) $x->comments_count + (int) ($x->poly_comments_count ?? 0), 'bagikan' => (int) $x->shares_count,
                'hari' => (object) ($baca[$x->id]['hari'] ?? []), 'tayang' => $baca[$x->id]['total'] ?? 0,
            ] + ($t === 'a'
                ? ['kat' => (string) $x->category, 'badge' => (string) $x->badge]
                : ['kat' => (string) $x->sector, 'kode' => strtoupper(trim((string) $x->ticker)), 'rek' => strtoupper(trim((string) $x->recommendation)) === 'NO RECOMMENDATIONS' ? '' : strtoupper(trim((string) $x->recommendation)), 'tipe' => (string) $x->report_type]);
        })->all();
    }

    /** Tayangan per tulisan: per hari setahun terakhir, dan total sejak awal. Kunjungan admin tidak dihitung, sama dengan dashboard admin. */
    private function tayangan(string $t, array $ids): array
    {
        [$tabel, $kolom] = $t === 'a' ? ['article_view_logs', 'article_id'] : ['research_view_logs', 'research_id'];
        $o = [];
        foreach (array_chunk($ids, 500) as $bagian) {
            foreach ($this->hitung->tanpaAdmin(DB::table($tabel))->whereIn($kolom, $bagian)->selectRaw("$kolom as id, date(created_at) as d, count(*) as n")->groupByRaw("$kolom, date(created_at)")->get() as $x) {
                $i = $this->hitung->hari($x->d);
                $o[$x->id]['total'] = ($o[$x->id]['total'] ?? 0) + (int) $x->n;
                if ($i >= 0 && $i <= DasborData::T) {
                    $o[$x->id]['hari'][$i] = (int) $x->n;
                }
            }
        }

        return $o;
    }

    /** Profil dan rekening milik akun itu sendiri. Null kalau akunnya punya peran mitra tapi belum pernah mendaftar. */
    private function profil(User $u): ?array
    {
        $p = Partner::where('user_id', $u->id)->first();
        if (! $p) {
            return null;
        }

        return [
            'aktif' => (bool) $p->is_verified, 'sertifikasi' => (string) $p->certification,
            'spesialisasi' => implode(', ', array_filter((array) $p->specializations, 'is_string')),
            'portofolio' => (string) $p->portfolio_link,
            'bank' => (string) $p->bank_name, 'rekening' => (string) $p->bank_account_number, 'atasNama' => (string) $p->bank_account_name,
        ];
    }
}
