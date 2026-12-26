<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\UserController;
use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;

/**
 * Pencarian akun di halaman Subscriber, dan tindakan yang dulu cuma ada di Kelola akses pengguna.
 * Daftar utamanya ikut DasborData::semua(). Yang dicari di sini akun yang nggak ikut terkirim: mitra, tim, dan akun gratis yang sudah lama.
 */
class Akun extends Modul
{
    public const MENU = 'member';

    public const TIM = false;

    public const AKSI = [
        'account.active' => ['aktivasi', false, true],
        'account.role' => ['peran', false, false],
        'member.delete' => ['hapus', false, false],
    ];

    private const BATAS = 200;

    /** Saringan di layar => tab di UserController. Yang nggak ada di situ berarti semua akun. */
    private const TAB = ['aktif' => 'subscriber_active', 'gratis' => 'free', 'trial' => 'trial_active', 'habis' => 'non_active'];

    public function data(Request $request): array
    {
        $v = $this->cek($request, ['q' => 'nullable|string|max:100', 'peran' => 'nullable|string|max:50', 'st' => 'nullable|string|max:20', 'ak' => 'nullable|in:sudah,belum', 'sebelum' => ['nullable', 'string', 'regex:/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\|[\w-]{1,36}$/D']]);
        $saring = Request::create('/', 'GET', array_filter([
            'search' => $v['q'] ?? null, 'role' => $v['peran'] ?? null, 'tab' => self::TAB[$v['st'] ?? ''] ?? 'semua', 'activation' => ['sudah' => 'verified', 'belum' => 'unverified'][$v['ak'] ?? ''] ?? null,
        ]));
        // Akun hasil impor bisa punya waktu daftar yang sama persis, jadi lanjutannya memakai waktu dan id
        $rows = app(UserController::class)->buildFilteredQuery($saring)->orderByDesc('users.id')->when($v['sebelum'] ?? null, function ($q, $x) {
            [$waktu, $id] = explode('|', $x);
            $q->where(fn ($w) => $w->where('users.created_at', '<', $waktu)->orWhere(fn ($s) => $s->where('users.created_at', $waktu)->where('users.id', '<=', $id)));
        })->limit(self::BATAS + 1)->get();

        return [
            'batas' => $rows->count() > self::BATAS && $rows->last()->created_at ? $rows->last()->created_at.'|'.$rows->last()->id : null,
            'rows' => app(DasborData::class)->akunDicari($rows->pluck('id')->all()),
        ];
    }

    /** Sama dengan tombol Aktif dan Belum Aktif di halaman lama, tapi keadaan yang dituju dikirim layar, jadi dua kali tekan nggak membaliknya */
    public function aktivasi(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:36', 'aktif' => 'required|boolean']);
        $u = $this->akun($v['id']);
        if ((bool) $u->email_verified_at === (bool) $v['aktif']) {
            throw new Tolak($v['aktif'] ? 'Akun ini sudah aktif.' : 'Akun ini memang belum aktif.');
        }
        $this->rekam->baris('users', ['id' => $u->id], fn () => $this->lama(UserController::class, 'toggleActivation', [], ['id' => $u->id], [], 'PUT'));
        $this->sasaran[] = $u->email;
    }

    /** Aturan lama: peran yang dipilih menggantikan semua peran sebelumnya */
    public function peran(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:36', 'peran' => 'required|string|exists:roles,name'], ['peran' => 'Peran']);
        $u = $this->akun($v['id']);
        if ($u->id === $r->user()->id) {
            throw new Tolak('Kamu nggak bisa mengubah peranmu sendiri, supaya nggak terkunci di luar. Minta admin lain.');
        }
        $lama = $u->getRoleNames()->implode(', ') ?: 'tanpa peran';
        $this->lama(UserController::class, 'updateRole', ['role' => $v['peran']], ['id' => $u->id], [], 'PUT');
        $this->sasaran[] = $u->email.' dari '.$lama.' jadi '.$v['peran'];
    }

    public function hapus(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => 'string|max:36']);
        $rows = User::query()->whereIn('id', $v['ids'])->lockForUpdate()->get();
        if ($rows->count() !== count(array_unique($v['ids']))) {
            throw new Tolak('Ada akun yang sudah dihapus. Muat ulang data dulu.');
        }
        foreach ($rows as $u) {
            if ($u->id === $r->user()->id) {
                throw new Tolak('Kamu nggak bisa menghapus akunmu sendiri.');
            }
            if ($u->hasRole('admin')) {
                throw new Tolak("Akun admin ({$u->name}) nggak bisa dihapus. Ubah dulu perannya.");
            }
            /* Satu per satu, bukan bulkDestroy: hapus massal yang lama meninggalkan catatan perannya di database */
            $this->lama(UserController::class, 'destroy', [], ['user' => $u], [], 'DELETE');
            $this->sasaran[] = $u->email;
        }
    }

    private function akun(string $id): User
    {
        return User::query()->lockForUpdate()->find($id) ?: throw new Tolak('Akunnya sudah nggak ada. Muat ulang data dulu.');
    }
}
