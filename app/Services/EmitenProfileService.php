<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Profil emiten yang dirangkum dari laporan resmi (laporan tahunan, laporan keuangan).
 * Setiap baris menyimpan sumber dan halamannya. Data yang tidak ada di laporan dibiarkan kosong.
 */
class EmitenProfileService
{
    public const BODIES = ['direksi', 'komisaris', 'komite_audit', 'sekretaris'];
    public const KINDS = ['anak_usaha', 'asosiasi', 'ventura_bersama'];
    public const RELATIONS = ['langsung', 'tidak_langsung'];
    public const FACTS = [
        'nama', 'bidang_usaha', 'alamat', 'telepon', 'email', 'situs', 'tanggal_pendirian', 'tanggal_pencatatan',
        'modal_disetor', 'biro_administrasi_efek', 'akuntan_publik', 'karyawan_tetap',
    ];

    /** Panjang kolom di tabel; dicek di sini supaya impor gagal dengan pesan jelas, bukan galat basis data. */
    private const LIMITS = [
        'nama' => 255, 'jabatan' => 255, 'dasar' => 255, 'kegiatan' => 255, 'kedudukan' => 255, 'catatan' => 255,
        'mulai_komersial' => 60, 'sumber' => 20, 'hlm' => 80,
    ];

    /** @return string[] daftar masalah; kosong berarti data boleh disimpan */
    public function problems(string $code, array $p): array
    {
        $out = [];
        $filled = fn ($v) => is_scalar($v) && trim((string) $v) !== '';

        if (!preg_match('/^[A-Z]{4}$/', $code)) {
            $out[] = 'kode emiten tidak sah';
        }

        $sources = [];
        foreach ($p['sumber'] ?? [] as $s) {
            if (!$filled($s['id'] ?? null) || !$filled($s['judul'] ?? null) || !$this->isDate($s['per'] ?? null)
                || !preg_match('#^https://[^\s"<>]+$#', (string) ($s['url'] ?? ''))) {
                $out[] = 'sumber tidak lengkap (butuh id, judul, per, dan url https)';
                continue;
            }
            $sources[$s['id']] = true;
        }
        if (!$sources) {
            $out[] = 'tidak ada sumber';
        }
        if (!$this->isDate($p['dicek'] ?? null)) {
            $out[] = 'tanggal pengecekan kosong';
        }

        $cited = function (array $row, string $what) use (&$out, $sources, $filled) {
            if (!isset($sources[$row['sumber'] ?? '']) || !$filled($row['hlm'] ?? null)) {
                $out[] = "{$what}: sumber atau halaman kosong";
            }
            foreach (self::LIMITS as $key => $max) {
                if (mb_strlen((string) ($row[$key] ?? '')) > $max) {
                    $out[] = "{$what}: {$key} lebih dari {$max} huruf";
                }
            }
        };

        foreach ($p['fakta'] ?? [] as $key => $f) {
            if (!in_array($key, self::FACTS, true)) {
                $out[] = "fakta {$key} tidak dikenal";
            } elseif (!$filled($f['nilai'] ?? null)) {
                $out[] = "fakta {$key}: nilainya kosong, pindahkan ke daftar kosong";
            } else {
                $cited($f, "fakta {$key}");
            }
        }

        $seen = [];
        foreach ($p['orang'] ?? [] as $i => $o) {
            $what = 'orang '.($o['nama'] ?? '#'.$i);
            if (!in_array($o['badan'] ?? null, self::BODIES, true) || !$filled($o['nama'] ?? null) || !$filled($o['jabatan'] ?? null)) {
                $out[] = "{$what}: badan, nama, atau jabatan kosong";
                continue;
            }
            $key = $o['badan'].'|'.mb_strtolower($o['nama']);
            if (isset($seen[$key])) {
                $out[] = "{$what}: tercatat dua kali di {$o['badan']}";
            }
            $seen[$key] = true;
            $cited($o, $what);
        }

        foreach ($p['entitas'] ?? [] as $i => $e) {
            $what = 'entitas '.($e['nama'] ?? '#'.$i);
            if (!in_array($e['jenis'] ?? null, self::KINDS, true) || !$filled($e['nama'] ?? null)) {
                $out[] = "{$what}: jenis atau nama kosong";
                continue;
            }
            if (isset($e['hubungan']) && !in_array($e['hubungan'], self::RELATIONS, true)) {
                $out[] = "{$what}: hubungan tidak dikenal";
            }
            if (!in_array($e['status'] ?? 'aktif', ['aktif', 'dilepas'], true)) {
                $out[] = "{$what}: status tidak dikenal";
            }
            $pct = $e['persen'] ?? null;
            if ($pct !== null && (!is_int($pct) && !is_float($pct) || $pct < 0 || $pct > 100)) {
                $out[] = "{$what}: persentase di luar 0 sampai 100";
            }
            $key = 'e|'.mb_strtolower($e['nama']);
            if (isset($seen[$key])) {
                $out[] = "{$what}: tercatat dua kali";
            }
            $seen[$key] = true;
            $cited($e, $what);
        }

        return $out;
    }

    /** Tanggal data = laporan terbaru. Halaman situs hanya punya tanggal dibaca, jadi dipakai kalau tidak ada laporan. */
    private function asOf(array $sources): string
    {
        $reports = array_filter($sources, fn ($s) => !str_starts_with($s['id'], 'SITUS'));

        return max(array_column($reports ?: $sources, 'per'));
    }

    public function save(string $code, array $p): void
    {
        if ($problems = $this->problems($code, $p)) {
            throw new \InvalidArgumentException("{$code}: ".implode('; ', $problems));
        }

        DB::transaction(function () use ($code, $p) {
            $now = now();
            DB::table('emiten_profiles')->updateOrInsert(['code' => $code], [
                'summary' => $p['ringkasan'] ?? null,
                'facts' => json_encode((object) ($p['fakta'] ?? []), JSON_UNESCAPED_UNICODE),
                'sources' => json_encode(array_values($p['sumber']), JSON_UNESCAPED_UNICODE),
                'missing' => json_encode(array_values($p['kosong'] ?? []), JSON_UNESCAPED_UNICODE),
                'assets_unit' => $p['satuan_aset'] ?? null,
                'as_of' => $this->asOf($p['sumber']),
                'checked_at' => $p['dicek'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('emiten_profile_people')->where('code', $code)->delete();
            DB::table('emiten_profile_entities')->where('code', $code)->delete();

            $people = [];
            foreach (array_values($p['orang'] ?? []) as $i => $o) {
                $people[] = [
                    'code' => $code, 'body' => $o['badan'], 'name' => $o['nama'], 'position' => $o['jabatan'],
                    'is_independent' => $o['independen'] ?? null, 'basis' => $o['dasar'] ?? null,
                    'source_id' => $o['sumber'], 'source_page' => $o['hlm'], 'sort' => $i,
                ];
            }
            $entities = [];
            foreach (array_values($p['entitas'] ?? []) as $i => $e) {
                $entities[] = [
                    'code' => $code, 'kind' => $e['jenis'], 'relation' => $e['hubungan'] ?? null, 'name' => $e['nama'],
                    'activity' => $e['kegiatan'] ?? null, 'domicile' => $e['kedudukan'] ?? null,
                    'commercial_since' => $e['mulai_komersial'] ?? null, 'ownership_pct' => $e['persen'] ?? null,
                    'total_assets' => $e['total_aset'] ?? null, 'status' => $e['status'] ?? 'aktif',
                    'note' => $e['catatan'] ?? null, 'source_id' => $e['sumber'], 'source_page' => $e['hlm'], 'sort' => $i,
                ];
            }
            foreach (array_chunk($people, 200) as $rows) {
                DB::table('emiten_profile_people')->insert($rows);
            }
            foreach (array_chunk($entities, 200) as $rows) {
                DB::table('emiten_profile_entities')->insert($rows);
            }
        });

        // Dua bentuk kunci: master dan Live memakai nama cache yang berbeda.
        Cache::forget("emiten_profile_ownership_{$code}");
        Cache::forget("emiten_profile_ownership_v2_{$code}");
    }

    /** Bentuk yang dikirim ke menu Profil, null kalau emiten belum dirangkum. */
    public function detail(string $code): ?array
    {
        if (!Schema::hasTable('emiten_profiles') || !($row = DB::table('emiten_profiles')->where('code', $code)->first())) {
            return null;
        }

        $people = DB::table('emiten_profile_people')->where('code', $code)->orderBy('sort')->get()
            ->groupBy('body')->map(fn ($g) => $g->map(fn ($o) => [
                'name' => $o->name,
                'position' => $o->position,
                'independent' => $o->is_independent === null ? null : (bool) $o->is_independent,
                'basis' => $o->basis,
                'source' => $o->source_id,
                'page' => $o->source_page,
            ])->all())->all();

        $entities = DB::table('emiten_profile_entities')->where('code', $code)->orderBy('sort')->get()
            ->groupBy('kind')->map(fn ($g) => $g->map(fn ($e) => [
                'name' => $e->name,
                'relation' => $e->relation,
                'activity' => $e->activity,
                'domicile' => $e->domicile,
                'since' => $e->commercial_since,
                'pct' => $e->ownership_pct === null ? null : (float) $e->ownership_pct,
                'assets' => $e->total_assets === null ? null : (float) $e->total_assets,
                'status' => $e->status,
                'note' => $e->note,
                'source' => $e->source_id,
                'page' => $e->source_page,
            ])->all())->all();

        return [
            'summary' => $row->summary,
            'facts' => json_decode($row->facts, true) ?: [],
            'sources' => json_decode($row->sources, true) ?: [],
            'missing' => json_decode($row->missing, true) ?: [],
            'assets_unit' => $row->assets_unit,
            'as_of' => substr((string) $row->as_of, 0, 10),
            'checked_at' => substr((string) $row->checked_at, 0, 10),
            'people' => array_replace(array_fill_keys(self::BODIES, []), $people),
            'entities' => array_replace(array_fill_keys(self::KINDS, []), $entities),
        ];
    }

    private function isDate($v): bool
    {
        return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
