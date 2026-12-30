<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\AvenirTerminalContentController;
use App\Services\MyAvenir\DataAvenir;
use App\Services\MyAvenir\DataMakro;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Memeriksa semua alat data My Avenir untuk semua emiten lewat pembaca yang sama dengan halamannya: berapa yang ada isinya, tanggal terbarunya, dan yang kosong.
 * Cuma membaca. Cache-nya dialihkan ke memori, jadi tidak ada yang ditulis ke situs. Hasilnya angka dan kode emiten, tanpa data anggota.
 */
class CekMyAvenirCommand extends Command
{
    private const ALAT = ['harga' => 'Harga', 'fundamental' => 'Keuangan', 'teknikal' => 'Teknikal', 'flow' => 'Flow dan broker', 'kepemilikan' => 'Pemegang saham', 'riset' => 'Riset dan artikel'];

    protected $signature = 'my-avenir:cek-data {--alat= : Cuma alat ini, dipisah koma: harga, fundamental, teknikal, flow, kepemilikan, riset, makro} {--kode= : Cuma emiten ini, dipisah koma} {--rinci : Tulis semua kode yang kosong}';

    protected $description = 'Cek baca saja: data My Avenir untuk semua emiten';

    public function handle(DataAvenir $data): int
    {
        config(['cache.default' => 'array']);
        // Hitungan seluruh pasar disimpan sampai selesai. Yang kuncinya memuat kode emiten dibuang begitu emitennya selesai, supaya ingatannya tidak menumpuk.
        $kunci = [];
        Event::listen(KeyWritten::class, function (KeyWritten $e) use (&$kunci) {
            $kunci[$e->key] = true;
        });
        $pilih = $this->daftar('alat') ?: [...array_keys(self::ALAT), 'makro'];
        $kode = DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->when($this->daftar('kode'), fn ($q, $k) => $q->whereIn('code', array_map('strtoupper', $k)))->orderBy('code')->pluck('code')->all();
        $this->line(count($kode).' emiten, dibaca '.now()->format('Y-m-d H.i'));

        $baris = [];
        $rinci = [];
        foreach (array_intersect_key(self::ALAT, array_flip($pilih)) as $alat => $nama) {
            [$ada, $tanggal, $kosong, $gagal, $mulai] = [0, [], [], [], microtime(true)];
            foreach ($kode as $k) {
                $x = $this->baca($data, $alat, $k);
                foreach (array_keys($kunci) as $n) {
                    if (str_contains($n, $k)) {
                        Cache::forget($n);
                    }
                }
                $kunci = [];
                if ($x === false) {
                    $gagal[] = $k;
                } elseif ($x === null) {
                    $kosong[] = $k;
                } else {
                    $ada++;
                    $tanggal[$x] = ($tanggal[$x] ?? 0) + 1;
                }
            }
            krsort($tanggal);
            $baris[] = [$nama, $ada, count($kosong), count($gagal), $tanggal ? array_key_first($tanggal).' ('.reset($tanggal).' emiten)' : '-', round(microtime(true) - $mulai).' dtk'];
            $rinci[] = [$nama, $kosong, $gagal];
        }
        if ($baris) {
            $this->table(['Alat', 'Ada', 'Kosong', 'Gagal dibaca', 'Terbaru', 'Lama'], $baris);
        }
        foreach ($rinci as [$nama, $kosong, $gagal]) {
            foreach (['kosong' => $kosong, 'gagal' => $gagal] as $jenis => $x) {
                if ($x) {
                    $this->line("$nama $jenis: ".implode(' ', $this->option('rinci') ? $x : array_slice($x, 0, 30)).(! $this->option('rinci') && count($x) > 30 ? ' dan '.(count($x) - 30).' lagi' : ''));
                }
            }
        }
        if (in_array('makro', $pilih, true)) {
            $m = collect(app(DataMakro::class)->isi())->flatten(1);
            $this->line('Makro: '.$m->whereNull('kosong')->count().' dari '.$m->count().' indikator ada isinya.');
            $m->each(fn ($x) => $this->line("  {$x['nama']}: ".($x['kosong'] ?? "{$x['teks']}, {$x['per']}")));
        }
        if (! $this->option('alat')) {
            $n = DB::table('watchlists')->whereIn('user_id', DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->where('roles.name', 'admin')->select('model_has_roles.model_id'))->count();
            $this->line("Watchlist semua admin: $n baris.");
        }

        return array_filter($rinci, fn ($x) => $x[2]) ? self::FAILURE : self::SUCCESS;
    }

    /** @return string|false|null tanggal terbarunya, null kalau kosong, false kalau gagal dibaca */
    private function baca(DataAvenir $data, string $alat, string $kode): string|false|null
    {
        if ($alat === 'riset') {
            try {
                $x = app(AvenirTerminalContentController::class)->show($kode)->getData(true);
            } catch (Throwable) {
                return false;
            }
            $t = collect([...$x['researches'], ...$x['articles']])->max('sort_ts');

            return $t ? date('Y-m-d', $t) : null;
        }
        $x = $data->$alat($kode);

        return match (true) {
            isset($x['gagal']) => false,
            $x['kosong'] !== null => null,
            $alat === 'fundamental' => last($x['kuartal'])['tahun'].' Q'.last($x['kuartal'])['q'],
            default => $x['tanggal'],
        };
    }

    /** @return list<string> */
    private function daftar(string $o): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->option($o)))));
    }
}
