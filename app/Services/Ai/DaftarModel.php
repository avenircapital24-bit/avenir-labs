<?php

namespace App\Services\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Daftar model publik OpenRouter dan harganya, diambil lewat server tanpa kunci dan tanpa biaya. Salinan terakhirnya disimpan di berkas,
 * jadi tetap ada waktu cache dikosongkan atau OpenRouter tidak menjawab. Sebelum pernah terbaca, isinya daftar pendek di config/proyeksi.php.
 */
class DaftarModel
{
    private const BERKAS = 'ai/daftar-model.json';

    private const ALAMAT = 'https://openrouter.ai/api/v1/';

    /** Yang ikut di tiap pertanyaan My Avenir. Penyedia yang tidak mengenal salah satunya dilewati OpenRouter. */
    private const DIPAKAI = ['tools', 'tool_choice', 'max_tokens'];

    /** @return array{waktu: ?string, model: array<string, array{nama: string, masuk: float, keluar: float, konteks: int, alat: bool, json: bool, data: bool, nalar: bool}>} harga dalam US$ per 1 juta token */
    public static function ambil(): array
    {
        $x = json_decode((string) rescue(fn () => Storage::disk('local')->get(self::BERKAS), null, false), true);

        return is_array($x['model'] ?? null) && $x['model'] ? $x : ['waktu' => null, 'model' => collect(config('proyeksi.model'))
            ->map(fn ($m) => ['nama' => $m['nama'], 'masuk' => (float) $m['masuk'], 'keluar' => (float) $m['keluar'], 'konteks' => 0, 'alat' => true, 'json' => true, 'data' => false, 'nalar' => true])->all()];
    }

    public static function cari(string $id): ?array
    {
        return self::ambil()['model'][$id] ?? null;
    }

    public static function basi(): bool
    {
        $t = self::ambil()['waktu'];

        return ! $t || Carbon::parse($t)->lt(now()->subHours(config('ai_fitur.daftar_jam')));
    }

    /** @param  list<string>  $syarat */
    public static function cocok(array $m, array $syarat): bool
    {
        return collect($syarat)->every(fn ($s) => $m[$s]);
    }

    /** Mengambil daftar terbaru. false kalau gagal, dan salinan yang lama tetap dipakai. */
    public static function segarkan(): bool
    {
        try {
            $ambil = fn (string $x) => Http::connectTimeout(5)->timeout(20)->acceptJson()->get(self::ALAMAT.$x)->throw()->json('data');
            [$model, $aman] = [$ambil('models'), $ambil('endpoints/zdr')];
            $isi = is_array($model) && is_array($aman) ? self::susun($model, $aman) : [];
            if (! $isi) {
                return false;
            }

            return Storage::disk('local')->put(self::BERKAS, json_encode(['waktu' => now()->toIso8601String(), 'model' => $isi], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Throwable $e) {
            Log::warning('Daftar model OpenRouter gagal diambil', ['sebab' => $e::class]);

            return false;
        }
    }

    private static function susun(array $model, array $aman): array
    {
        $harga = fn ($p) => [(float) ($p['prompt'] ?? -1) * 1e6, (float) ($p['completion'] ?? -1) * 1e6];
        $aman = collect($aman)->groupBy('model_id');
        $isi = [];
        foreach ($model as $m) {
            [$masuk, $keluar] = $harga($m['pricing'] ?? []);
            $id = (string) ($m['id'] ?? '');
            // Harga minus dipakai pemilih otomatis. Yang batch dijawab berjam-jam kemudian.
            if ($id === '' || $masuk < 0 || $keluar < 0 || str_contains($id, 'batch') || ! in_array('text', $m['architecture']['output_modalities'] ?? ['text'], true)) {
                continue;
            }
            $bisa = $m['supported_parameters'] ?? [];
            $nalar = in_array('reasoning', $bisa, true);
            $perlu = [...self::DIPAKAI, ...($nalar ? ['reasoning'] : [])];
            $isi[$id] = ['nama' => trim(preg_replace('/^[^:]{1,40}:\s*/', '', (string) ($m['name'] ?? $id))), 'masuk' => round($masuk, 4), 'keluar' => round($keluar, 4), 'konteks' => (int) ($m['context_length'] ?? 0),
                'alat' => in_array('tools', $bisa, true), 'json' => in_array('response_format', $bisa, true), 'nalar' => $nalar,
                // Model yang wajib berpikir panjang menghabiskan jatah jawaban My Avenir sebelum menjawab
                'data' => ! ($m['reasoning']['mandatory'] ?? false) && ($aman[$id] ?? collect())->contains(function ($p) use ($perlu, $harga, $masuk, $keluar) {
                    [$a, $b] = $harga($p['pricing'] ?? []);

                    return ! array_diff($perlu, $p['supported_parameters'] ?? []) && $a >= 0 && $a <= $masuk * 2 && $b <= $keluar * 2;
                })];
        }

        return $isi;
    }
}
