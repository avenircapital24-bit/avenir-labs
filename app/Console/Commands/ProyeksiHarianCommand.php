<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Services\Proyeksi\AgenProyeksi;
use App\Services\Proyeksi\BatasHabis;
use App\Services\Proyeksi\RekamJejak;
use App\Services\Proyeksi\Sesi;
use App\Services\Proyeksi\Setelan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProyeksiHarianCommand extends Command
{
    protected $signature = 'proyeksi:harian {--nilai-saja : Cuma menilai proyeksi lama, tidak memanggil AI}';

    protected $description = 'Menilai proyeksi harga yang jatuh tempo, lalu membuat proyeksi baru untuk sesi terakhir kalau agent-nya menyala';

    public function handle(AgenProyeksi $agen, RekamJejak $rekam, Sesi $sesi): int
    {
        // Proses yang mati di tengah jalan. Biayanya tetap dihitung, karena permintaannya mungkin sudah terkirim.
        DB::table('proyeksi_harga')->where('status', 'jalan')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'gagal', 'gagal' => 'Prosesnya terhenti', 'updated_at' => now()]);
        if (DB::table('proyeksi_harga')->where('status', 'selesai')->exists()) {
            $this->info($rekam->nilai().' proyeksi lama dinilai.');
        }

        $s = Setelan::ambil();
        if ($this->option('nilai-saja') || ! $s['aktif'] || $s['cakupan'] === 'manual') {
            return self::SUCCESS;
        }
        $tanggal = $sesi->terakhir();
        if (! $tanggal || ! Sesi::masihBerlaku($tanggal)) {
            $this->info('Belum ada data penutupan baru.');

            return self::SUCCESS;
        }
        $sudah = DB::table('proyeksi_harga')->where('tanggal', $tanggal)->where(fn ($q) => $q->where('status', '<>', 'gagal')->orWhere('percobaan', '>=', 2))->pluck('kode')->all();
        $akhir = now()->addMinutes(config('proyeksi.maks_menit'));
        [$jadi, $lewat, $gagal] = [0, 0, 0];
        foreach (array_diff(Setelan::emiten($s['cakupan'], $tanggal), $sudah) as $kode) {
            if (now()->greaterThan($akhir) || ! Sesi::masihBerlaku($tanggal)) {
                break;
            }
            try {
                $p = $agen->jalankan($kode);
                $p === null ? $lewat++ : ($p->status === 'selesai' ? $jadi++ : $gagal++);
            } catch (BatasHabis $e) {
                $this->warn($e->getMessage());
                break;
            } catch (Tolak $e) {
                $lewat++;
                if (! Setelan::ambil()['aktif']) {
                    break;
                }
            }
            // Layanannya sedang bermasalah: berhenti, putaran berikutnya mencoba lagi
            if ($gagal >= 5 && $jadi === 0) {
                $this->warn('Lima proyeksi pertama gagal, dihentikan dulu.');
                break;
            }
        }
        $this->info("$tanggal: $jadi dibuat, $lewat dilewati, $gagal gagal atau ditolak.");

        return self::SUCCESS;
    }
}
