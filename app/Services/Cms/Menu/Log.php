<?php

namespace App\Services\Cms\Menu;

use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Semua catatan aktivitas: yang terbaru, hasil pencarian dan saringan, dan yang lebih lama. Pembatalan tetap lewat TindakanController. */
class Log extends Modul
{
    public const MENU = 'log';

    public const TIM = false;

    private const SEKALI = 300;

    private const STAF = ['admin', 'editor', 'tim_internal'];

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        $teks = fn (string $k) => is_string($v = $request->query($k)) ? trim($v) : '';
        $q = DB::table('activity_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->orderByDesc('a.id')
            ->select('a.id', 'a.user_id', 'a.action', 'a.description', 'a.ip_address', 'a.user_agent', 'a.created_at', 'u.name', 'u.email');

        if (($cari = $teks('q')) !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';
            $q->where(function ($s) use ($pola) {
                foreach (['a.description', 'a.action', 'a.ip_address', 'u.name', 'u.email'] as $k) {
                    $s->orWhere($k, 'like', $pola);
                }
            });
        }
        if (($jenis = $teks('jenis')) !== '') {
            $jenis === DasborData::LOG_LAIN ? $q->whereNot(fn ($s) => $this->berawalan($s, array_keys(DasborData::JENIS_LOG))) : $q->where(fn ($s) => $this->berawalan($s, array_keys(DasborData::JENIS_LOG, $jenis, true)));
        }
        if (($oleh = $teks('oleh')) !== '') {
            $staf = DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')->whereIn('r.name', self::STAF)->select('m.model_id');
            match ($oleh) {
                'tim' => $q->whereIn('a.user_id', $staf), 'member' => $q->whereNotNull('u.id')->whereNotIn('a.user_id', $staf), default => $q->whereNull('u.id'),
            };
        }
        if ($hari = min(3650, (int) $teks('kapan'))) {
            $q->where('a.created_at', '>=', now()->startOfDay()->subDays($hari - 1));
        }
        if ($sebelum = (int) $teks('sebelum')) {
            $q->where('a.id', '<', $sebelum);
        }

        $l = $q->limit(self::SEKALI + 1)->get();
        $lagi = $l->count() > self::SEKALI;
        $l = $l->take(self::SEKALI);
        $staf = array_flip(DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')->whereIn('r.name', self::STAF)->whereIn('m.model_id', $l->pluck('user_id')->filter()->unique()->values())->pluck('m.model_id')->all());

        return [
            'batas' => $lagi ? (string) $l->last()->id : null,
            'rows' => $l->map(fn ($x) => [
                'id' => (string) $x->id, 'day' => $this->data->hari($x->created_at), 'jam' => DasborData::pukul($x->created_at), 'siapa' => $x->name ?: 'Sistem', 'email' => (string) $x->email, 'saya' => $x->user_id === $request->user()->id,
                'oleh' => $x->email === null ? 'sistem' : (isset($staf[$x->user_id]) ? 'tim' : 'member'), 'apa' => $x->description ?: $x->action, 'aksi' => (string) $x->action, 'jenis' => DasborData::jenisLog((string) $x->action), 'ip' => (string) $x->ip_address, 'alat' => (string) $x->user_agent,
            ])->all(),
        ] + ($request->hasAny(['q', 'jenis', 'oleh', 'kapan', 'sebelum']) ? [] : ['semua' => DB::table('activity_logs')->count(), 'jenis' => [...array_values(array_unique(DasborData::JENIS_LOG)), DasborData::LOG_LAIN]]);
    }

    /** Kata pertama nama tindakannya, sama dengan cara DasborData::jenisLog() membacanya */
    private function berawalan($q, array $awal): void
    {
        foreach ($awal as $a) {
            foreach ([$a, 'cms.'.$a] as $p) {
                $q->orWhere('a.action', 'like', $p);
                foreach ([' %', '.%', '-%', '\\_%'] as $pisah) {
                    $q->orWhere('a.action', 'like', $p.$pisah);
                }
            }
        }
    }
}
