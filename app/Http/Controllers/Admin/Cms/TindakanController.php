<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\News;
use App\Models\Partner;
use App\Models\PaymentSubmission;
use App\Models\Research;
use App\Models\Setting;
use App\Models\Ticker;
use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\Cms\JadwalTerbit;
use App\Services\Cms\MenuData;
use App\Services\Cms\Modul;
use App\Services\Cms\Rekam;
use App\Services\Cms\Tulisan;
use App\Services\Honor\HonorMitra;
use App\Services\Idx\IdxFinancialReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Semua tindakan dari dashboard admin lewat satu pintu, supaya hak akses, pencatatan, pengaman kirim dua kali, dan pembatalan aturannya sama.
 *
 * Yang sudah punya alur di controller lama (verifikasi pembayaran, email ke mitra, import, sinkron) tetap memanggil controller lama itu,
 * jadi email dan aturannya tidak berubah.
 */
class TindakanController extends Controller
{
    use PakaiLama;
    use TindakanHonor;

    /** nama tindakan => [metode, boleh dibuka tim internal, bisa dibatalkan] */
    private const AKSI = [
        'payment.verify' => ['bayarTerima', false, false],
        'payment.reject' => ['bayarTolak', false, false],
        'member.remind' => ['ingatkan', false, true],
        'account.update' => ['akunUbah', false, true],
        'package.update' => ['paketUbah', false, true],
        'promo.extend' => ['promoPanjang', false, true],
        'promo.keep' => ['promoBiarkan', false, true],
        'target.set' => ['target', false, true],
        'pool.approve' => ['honorSetuju', false, true],
        'pool.budget' => ['honorBudget', false, true],

        'article.approve' => ['tulisanSetuju', true, true],
        'article.publish' => ['tulisanTerbit', true, true],
        'article.unschedule' => ['tulisanBatalJadwal', true, true],
        'article.return' => ['tulisanKembali', true, false],
        'article.quick' => ['tulisanCepat', true, true],
        'article.pick' => ['tulisanPilihan', true, true],
        'artikel.delete' => ['hapusArtikel', true, false],
        'katalog.delete' => ['hapusRiset', true, false],
        'news.status' => ['beritaStatus', true, true],
        'news.feature' => ['beritaUtama', true, true],
        'news.delete' => ['hapusBerita', true, false],

        'lapkeu.read' => ['lapkeuBaca', true, true],
        'lapkeu.readall' => ['lapkeuBacaSemua', true, false],
        'source.sync' => ['sinkron', true, false],
        'master.update' => ['indukUbah', true, true],
        'master.delete' => ['hapusInduk', true, false],
        'master.import' => ['indukImport', true, false],
        'master.logo' => ['indukLogo', true, false],
        'emiten.create' => ['emitenSimpan', false, true],
        'emiten.update' => ['emitenSimpan', false, true],
        'emiten.import' => ['emitenImport', false, false],
        'emiten.delete' => ['hapusEmiten', false, false],
        'rate.create' => ['kursSimpan', false, true],
        'rate.update' => ['kursSimpan', false, true],

        'mitra.approve' => ['mitraTerima', false, false],
        'mitra.revoke' => ['mitraCabut', false, false],
        'mitra.update' => ['mitraUbah', false, true],
        'mitra.delete' => ['hapusMitra', false, false],
        'team.create' => ['timBuat', false, false],
        'team.update' => ['timUbah', false, false],
        'tim.delete' => ['hapusTim', false, false],

        'setting.update' => ['setelan', false, true],
        'setting.bank' => ['setelanRekening', false, true],
        'setting.maintenance' => ['setelanTutup', false, true],
    ];

    public Rekam $rekam;

    /** Cache publik dikosongkan setelah datanya benar-benar tersimpan */
    public bool $segarkan = false;

    /** Yang ditulis di log selain pesan dari layar, misalnya nomor tulisannya */
    public array $sasaran = [];

    public function jalankan(Request $request, string $nama)
    {
        $undo = str_ends_with($nama, '.undo');
        $asal = $undo ? substr($nama, 0, -5) : $nama;
        $modul = isset(self::AKSI[$asal]) || isset(self::AKSI_HONOR[$asal]) ? null : Modul::untukAksi($asal);
        [$metode, $tim, $urung, $luar] = (self::AKSI[$asal] ?? self::AKSI_HONOR[$asal] ?? $modul::AKSI[$asal] ?? abort(404)) + [3 => false];
        abort_unless($tim || $request->user()->hasRole('admin'), 403);
        $modul = $modul ? app($modul) : $this;

        $kunci = (string) $request->input('kunci');
        if (strlen($kunci) < 8 || strlen($kunci) > 64) {
            return $this->gagal('Permintaannya nggak lengkap. Muat ulang halaman, lalu coba lagi.');
        }

        $this->rekam = new Rekam;
        if ($modul !== $this) {
            $modul->rekam = $this->rekam;
        }
        try {
            if ($luar && ! $undo) {
                $ref = $this->jalankanLuar($request, $nama, $kunci, $modul, $metode);

                return response()->json(['ref' => $ref, 'urung' => false] + $modul->balasan);
            }
            $ref = DB::transaction(function () use ($request, $nama, $asal, $metode, $undo, $urung, $kunci, $modul) {
                $modul->sasaran = $modul->balasan = [];
                $modul->rekam = $this->rekam = new Rekam; // transaksinya bisa diulang kalau dua orang menyimpan bersamaan
                $user = $request->user();
                /* Kunci yang sama berarti tindakan yang sama dikirim ulang, misalnya karena koneksi putus. Jawabannya diulang, tindakannya tidak. */
                $masuk = DB::table('cms_actions')->insertOrIgnore(['user_id' => $user->id, 'kunci' => $kunci, 'nama' => $nama, 'created_at' => now(), 'updated_at' => now()]);
                /* Dibaca sambil dikunci: di MySQL, bacaan biasa menetapkan keadaan data buat sisa transaksi, jadi order yang antre nggak melihat order sebelumnya */
                $ref = DB::table('cms_actions')->where('user_id', $user->id)->where('kunci', $kunci)->lockForUpdate()->first();
                if (! $masuk) {
                    $modul->balasan = json_decode((string) $ref->balasan, true) ?: [];

                    return $ref->nama === $nama ? $ref->id : throw new Tolak('Permintaannya nggak cocok. Muat ulang halaman, lalu coba lagi.');
                }

                $undo ? $this->batalkan($request, $asal, $urung) : $modul->{$metode}($request);

                $simpan = array_filter(['sebelum' => $this->rekam->catatan, 'balasan' => $modul->balasan]);
                if ($simpan) {
                    DB::table('cms_actions')->where('id', $ref->id)->update(array_map(json_encode(...), $simpan));
                }
                $this->catatLog($request, $nama, $modul->sasaran);

                return $ref->id;
            }, 3);
        } catch (Tolak $e) {
            return $this->gagal($e->getMessage(), 409);
        } catch (ValidationException $e) {
            return $this->gagal(collect($e->errors())->flatten()->first() ?: 'Isiannya belum benar.');
        }

        /* Angka dashboard yang disimpan sebentar ikut dibaca ulang */
        foreach (['bacaan', 'harian', 'sektor', 'master'] as $k) {
            Cache::forget("cms.$k.".now()->toDateString());
        }
        if ($this->segarkan || $modul->segarkan) {
            Cache::flush();
        }

        return response()->json(['ref' => $ref, 'urung' => ! $undo && $urung] + $modul->balasan);
    }

    private function catatLog(Request $request, string $nama, array $sasaran): void
    {
        $pesan = Str::limit(trim(strip_tags((string) $request->input('catatan_log'))) ?: $nama, 220);
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => 'cms.'.$nama, 'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 250),
            'description' => $pesan.($sasaran ? ' ('.Str::limit(implode(', ', $sasaran), 160).')' : ''),
        ]);
    }

    /**
     * Tindakan yang mengirim email, memanggil layanan luar, atau memproses file besar tidak dibungkus satu transaksi:
     * yang sudah terkirim tidak bisa ditarik kembali, dan tabelnya tidak boleh terkunci selama menunggu.
     * Kuncinya disimpan lebih dulu, jadi permintaan yang sama tidak pernah berjalan dua kali bersamaan.
     */
    private function jalankanLuar(Request $request, string $nama, string $kunci, Modul $modul, string $metode): int
    {
        $user = $request->user();
        $baru = DB::table('cms_actions')->insertOrIgnore(['user_id' => $user->id, 'kunci' => $kunci, 'nama' => $nama, 'sebelum' => '{"jalan":true}', 'created_at' => now(), 'updated_at' => now()]);
        $ref = DB::table('cms_actions')->where('user_id', $user->id)->where('kunci', $kunci)->first();
        if (! $baru) {
            if ($ref->nama !== $nama) {
                throw new Tolak('Permintaannya nggak cocok. Muat ulang halaman, lalu coba lagi.');
            }
            if ($ref->sebelum) {
                throw new Tolak('Tindakan ini masih diproses server. Tunggu sebentar, lalu muat ulang data buat lihat hasilnya.');
            }
            $modul->balasan = json_decode((string) $ref->balasan, true) ?: [];

            return $ref->id;
        }
        try {
            $modul->{$metode}($request);
        } catch (\Throwable $e) {
            DB::table('cms_actions')->where('id', $ref->id)->delete();
            throw $e;
        }
        DB::table('cms_actions')->where('id', $ref->id)->update(['sebelum' => null, 'balasan' => $modul->balasan ? json_encode($modul->balasan) : null, 'updated_at' => now()]);
        $this->catatLog($request, $nama, $modul->sasaran);
        if ($modul->segarkan) {
            Cache::flush();
        }

        return $ref->id;
    }

    public array $balasan = [];

    private function gagal(string $pesan, int $kode = 422)
    {
        return response()->json(['pesan' => $pesan], $kode);
    }

    private function batalkan(Request $request, string $asal, bool $urung): void
    {
        $r = DB::table('cms_actions')->where('id', (int) $request->input('ref'))->where('user_id', $request->user()->id)->where('nama', $asal)->lockForUpdate()->first();
        if (! $r || ! $urung) {
            throw new Tolak('Tindakan ini nggak bisa dibatalkan.');
        }
        if ($r->dibatalkan_at) {
            throw new Tolak('Tindakan ini sudah dibatalkan.');
        }
        if (! Rekam::kembalikan(json_decode((string) $r->sebelum, true) ?: [])) {
            throw new Tolak('Datanya sudah diubah lagi setelah itu, jadi nggak bisa dibatalkan otomatis.');
        }
        DB::table('cms_actions')->where('id', $r->id)->update(['dibatalkan_at' => now()]);
        if (HonorMitra::aktif() && str_starts_with($asal, 'article.')) {
            foreach (json_decode((string) $r->sebelum, true) ?: [] as $c) {
                if (in_array($c['t'], ['articles', 'research']) && ($c['baru']['status'] ?? null) === 'published') {
                    app(HonorMitra::class)->batalTayang($c['t'] === 'articles' ? 'a' : 'r', (int) $c['w']['id']);
                }
            }
            app(HonorMitra::class)->selaraskan();
        }
        $this->segarkan = (bool) preg_match('/^(article|news|setting|page|emiten|master|package|promo)/', $asal);
    }

    /* ---------- Pembayaran ---------- */

    /** Dikunci dulu, supaya dua admin yang menekan bersamaan tidak memperpanjang masa aktif dua kali */
    private function bayarMenunggu(Request $r): PaymentSubmission
    {
        $v = $this->cek($r, ['id' => 'required|string|max:36']);
        $p = PaymentSubmission::query()->lockForUpdate()->find($v['id']) ?: throw new Tolak('Transfernya nggak ketemu.');
        if ($p->status !== 'pending') {
            throw new Tolak('Transfer ini sudah diproses. Muat ulang data buat lihat hasilnya.');
        }
        $this->sasaran[] = $p->id;

        return $p;
    }

    private function bayarTerima(Request $r): void
    {
        $p = $this->bayarMenunggu($r);
        $this->lama(Admin\PaymentController::class, 'verify', [], ['id' => $p->id]);
        $habis = DB::table('user_profiles')->where('user_id', $p->user_id)->value('subscription_ends_at');
        $this->balasan['sampai'] = app(DasborData::class)->hari($habis);
    }

    private function bayarTolak(Request $r): void
    {
        $v = $this->cek($r, ['alasan' => 'required|string|max:1000']);
        $p = $this->bayarMenunggu($r);
        $this->lama(Admin\PaymentController::class, 'reject', [], ['id' => $p->id]);
        DB::table('payment_submissions')->where('id', $p->id)->update(['admin_notes' => $v['alasan']]);
    }

    /* ---------- Member dan paket ---------- */

    /** Cuma mencatat bahwa admin sudah menghubungi orangnya. Tidak ada pesan yang dikirim dari sini. */
    private function ingatkan(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:500', 'ids.*' => 'string|max:36']);
        foreach (DB::table('user_profiles')->whereIn('user_id', $v['ids'])->get(['user_id', 'subscription_ends_at']) as $u) {
            $id = DB::table('cms_reminders')->insertGetId(['user_id' => $u->user_id, 'untuk_masa' => $u->subscription_ends_at, 'oleh' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->rekam->catatan[] = ['t' => 'cms_reminders', 'w' => ['id' => $id], 'lama' => null, 'baru' => []];
        }
    }

    private function akunUbah(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|exists:users,id', 'hp' => 'nullable|string|max:20', 'aktif' => 'required|boolean', 'jabatan' => 'sometimes|nullable|string|max:255'], ['jabatan' => 'Jabatan']);
        $u = User::findOrFail($v['id']);
        $this->sasaran[] = $u->email;
        if ((bool) $u->email_verified_at !== (bool) $v['aktif']) {
            $this->rekam->ubah('users', ['id' => $u->id], ['email_verified_at' => $v['aktif'] ? now() : null]);
        }
        $this->rekam->baris('user_profiles', ['user_id' => $u->id], fn () => DB::table('user_profiles')->updateOrInsert(['user_id' => $u->id], ['phone_number' => $v['hp'] ?? null, 'updated_at' => now()] + (array_key_exists('jabatan', $v) ? ['position' => $v['jabatan']] : [])));
    }

    private function paketUbah(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|exists:subscription_packages,id', 'name' => 'required|string|max:255', 'price' => 'required|integer|min:0', 'days' => 'required|integer|min:1', 'off' => 'nullable|integer|min:0|max:90', 'promo' => 'nullable|date_format:Y-m-d', 'tampil' => 'required|boolean'], ['name' => 'Nama paket', 'price' => 'Harga', 'days' => 'Durasi', 'off' => 'Diskon']);
        if (! empty($v['off']) && empty($v['promo'])) {
            throw new Tolak('Diskon butuh tanggal berakhir, tanpa itu situs memakai harga normal.');
        }
        $this->sasaran[] = $v['id'];
        $this->rekam->baris('subscription_packages', ['id' => $v['id']], fn () => $this->lama(Admin\SubscriptionPackageController::class, 'update', [
            'name' => $v['name'], 'price' => $v['price'], 'discount_percent' => $v['off'] ?? 0, 'discount_end_at' => empty($v['promo']) ? null : $v['promo'].' 23:59:59', 'duration_days' => $v['days'], 'is_active' => $v['tampil'],
        ], ['id' => $v['id']]));
        $this->segarkan = true;
    }

    private function promoPanjang(Request $r): void
    {
        $v = $this->cek($r, ['paket' => 'required|array|max:20', 'paket.*' => 'string|exists:subscription_packages,id', 'sampai' => 'required|date_format:Y-m-d|after_or_equal:today']);
        foreach ($v['paket'] as $id) {
            $this->rekam->ubah('subscription_packages', ['id' => $id], ['discount_end_at' => $v['sampai'].' 23:59:59']);
        }
        $this->sasaran = $v['paket'];
        $this->segarkan = true;
    }

    private function promoBiarkan(Request $r): void
    {
        $v = $this->cek($r, ['sampai' => 'required|date_format:Y-m-d']);
        $this->simpanSetelan('cms_promo_dibiarkan', $v['sampai']);
    }

    private function target(Request $r): void
    {
        $v = $this->cek($r, ['nilai' => 'required|integer|min:0|max:1000000000000'], ['nilai' => 'Target']);
        $this->simpanSetelan('cms_target_mrr', (string) $v['nilai'], 'number');
    }

    /* ---------- Honor mitra ---------- */

    /** Angkanya dihitung ulang di server saat disetujui, bukan diambil dari layar. Bulannya dikirim layar, jadi tidak tertukar waktu bulan berganti. */
    private function honorSetuju(Request $r): void
    {
        $v = $this->cek($r, ['th' => 'required|integer|min:2000|max:2099', 'bl' => 'required|integer|min:1|max:12'], ['th' => 'Tahun', 'bl' => 'Bulan']);
        $this->poolLama();
        $data = app(DasborData::class);
        if (! $data->honorTerbuka((int) $v['th'], (int) $v['bl'])) {
            throw new Tolak('Honor bulan itu nggak bisa disetujui dari sini.');
        }
        $p = $data->pool((int) $v['th'], (int) $v['bl']);
        if ($p['ok']) {
            throw new Tolak('Honor bulan itu sudah disetujui.');
        }
        if (! $p['total']) {
            throw new Tolak('Budget bulan itu belum diatur.');
        }
        $id = DB::table('pool_approvals')->insertGetId(['period_year' => $p['th'], 'period_month' => $p['bl'], 'total' => $p['total'], 'rows' => json_encode($p['rows']), 'approved_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->rekam->catatan[] = ['t' => 'pool_approvals', 'w' => ['id' => $id], 'lama' => null, 'baru' => []];
        $this->balasan['pool'] = ['ok' => true] + $p;
    }

    /** Pembagian menurut tayangan sudah diganti pedoman. Catatan yang lama tetap bisa dibaca. */
    private function poolLama(): void
    {
        if (HonorMitra::aktif()) {
            throw new Tolak('Honor mitra sekarang dihitung per tulisan menurut pedoman, bukan dari budget bulanan.');
        }
    }

    private function honorBudget(Request $r): void
    {
        $this->poolLama();
        $v = $this->cek($r, ['bl' => 'required|integer|min:1|max:12', 'th' => 'required|integer|min:2000|max:2099', 'total' => 'required|numeric|min:0', 'catatan' => 'nullable|string|max:1000'], ['total' => 'Budget']);
        if (DB::table('pool_approvals')->where('period_year', $v['th'])->where('period_month', $v['bl'])->exists()) {
            throw new Tolak('Honor bulan itu sudah disetujui, jadi budgetnya terkunci.');
        }
        $this->rekam->baris('pool_config', ['period_year' => (int) $v['th'], 'period_month' => (int) $v['bl']], fn () => $this->lama(Admin\PoolController::class, 'store', ['period_year' => $v['th'], 'period_month' => $v['bl'], 'pool_budget_idr' => $v['total'], 'notes' => $v['catatan'] ?? null]));
    }

    /* ---------- Artikel dan riset ---------- */

    /** 'a12' = artikel nomor 12, 'r7' = riset nomor 7 */
    private function tulisan(string $id): Article|Research
    {
        if (! preg_match('/^([ar])(\d+)$/', $id, $m)) {
            throw new Tolak('Tulisannya nggak dikenal.');
        }
        $row = ($m[1] === 'a' ? Article::query() : Research::query())->lockForUpdate()->find((int) $m[2]) ?: throw new Tolak('Tulisannya sudah nggak ada.');
        $this->sasaran[] = ($m[1] === 'a' ? 'artikel #' : 'riset #').$m[2];

        return $row;
    }

    private function terbitkan(Article|Research $row, ?Carbon $kapan): void
    {
        $jenis = $row instanceof Article ? 'a' : 'r';
        if (! app(HonorMitra::class)->bolehTerbit($jenis, $row)) {
            throw new Tolak('“'.Str::limit($row->title, 60).'” ditulis mitra, jadi nilainya harus disetujui dulu sebelum terbit.');
        }
        $nanti = $kapan && $kapan->isFuture();
        $data = ['status' => $nanti ? JadwalTerbit::STATUS : 'published', 'rejection_reason' => null];
        $kolom = $row instanceof Article ? 'published_at' : 'scheduled_at';
        if ($nanti) {
            $data[$kolom] = $kapan;
        } elseif ($row instanceof Article) {
            $data['published_at'] = $row->status === JadwalTerbit::STATUS || ! $row->published_at ? now() : $row->published_at;
        } else {
            $data['scheduled_at'] = null;
            if ($row->status === JadwalTerbit::STATUS) {
                $data['created_at'] = now(); // katalog diurutkan dari created_at
            }
        }
        $this->rekam->ubah($row->getTable(), ['id' => $row->id], $data);
        if (HonorMitra::mitra($jenis === 'a' ? $row->user_id : $row->author_id) && in_array($row->status, [null, 'draft']) && ! $row->first_published_at) {
            HonorMitra::catatKirim($jenis, $row->id, now()); // draf yang langsung diterbitkan tanpa dikirim dulu
        }
        app(HonorMitra::class)->selaraskan($jenis, $row->id, true);
        $this->segarkan = true;
    }

    private function tulisanSetuju(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required_without:ids|string|max:20', 'ids' => 'array|max:100', 'ids.*' => 'string|max:20', 'tanggal' => 'required|date_format:Y-m-d']);
        $kapan = $v['tanggal'] > now()->toDateString() ? Carbon::parse($v['tanggal'].' 09:00:00') : null;
        foreach ($v['ids'] ?? [$v['id']] as $id) {
            $row = $this->tulisan($id);
            if (! in_array($row->status, Tulisan::MENUNGGU)) {
                throw new Tolak('Tulisan ini sudah diproses orang lain. Muat ulang data buat lihat statusnya.');
            }
            $this->terbitkan($row, $kapan);
        }
    }

    private function tulisanTerbit(Request $r): void
    {
        $row = $this->tulisan((string) $r->input('id'));
        if ($row->status === 'published') {
            throw new Tolak('Tulisan ini sudah terbit.');
        }
        $this->terbitkan($row, null);
    }

    private function tulisanBatalJadwal(Request $r): void
    {
        $row = $this->tulisan((string) $r->input('id'));
        if ($row->status !== JadwalTerbit::STATUS) {
            throw new Tolak('Tulisan ini nggak terjadwal.');
        }
        $penulis = $row instanceof Article ? $row->user_id : $row->author_id;
        $mitra = $penulis && DB::table('partners')->where('user_id', $penulis)->exists();
        $this->rekam->ubah($row->getTable(), ['id' => $row->id], ['status' => $mitra ? 'pending_approval' : 'draft', $row instanceof Article ? 'published_at' : 'scheduled_at' => null]);
        $this->balasan['status'] = $mitra ? 'pending' : 'draft';
        $this->segarkan = true;
    }

    private function tulisanKembali(Request $r): void
    {
        $v = $this->cek($r, ['alasan' => 'required|string|max:2000'], ['alasan' => 'Catatan']);
        $row = $this->tulisan((string) $r->input('id'));
        if (! in_array($row->status, Tulisan::MENUNGGU)) {
            throw new Tolak('Tulisan ini sudah diproses orang lain. Muat ulang data buat lihat statusnya.');
        }
        if (HonorMitra::aktif() && DB::table('honor_nilai')->where('jenis', $row instanceof Article ? 'a' : 'r')->where('tulisan_id', $row->id)->whereNotNull('kualitas')->exists()) {
            throw new Tolak('Tulisan ini sudah mulai dinilai, jadi dikembalikannya lewat Minta revisi di formulir nilai.');
        }
        $this->lama($row instanceof Article ? Admin\ArticleController::class : Admin\ResearchController::class, 'reject', ['rejection_reason' => $v['alasan']], [$row instanceof Article ? 'article' : 'katalog_riset' => $row]);
    }

    private function tulisanCepat(Request $r): void
    {
        $row = $this->tulisan((string) $r->input('id'));
        $artikel = $row instanceof Article;
        $v = $this->cek($r, ['cover' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240'] + ($artikel
            ? ['cat' => 'required|string|max:255', 'lencana' => 'nullable|string|max:255']
            : ['kode' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z]{4,5}(\s*,\s*[A-Za-z]{4,5})*$/'], 'rek' => 'nullable|in:BUY,HOLD,SELL', 'tipe' => 'nullable|string|max:255']), ['cat' => 'Kategori', 'kode' => 'Kode emiten', 'cover' => 'Cover']);
        $data = $artikel ? Tulisan::rapikanBadge(['category' => $v['cat'], 'badge' => ($v['lencana'] ?? '') ?: null]) : ['ticker' => strtoupper((string) ($v['kode'] ?? '')) ?: null, 'recommendation' => ($v['rek'] ?? '') ?: null, 'report_type' => ($v['tipe'] ?? '') ?: $row->report_type];
        if ($r->hasFile('cover')) {
            $j = Tulisan::JENIS[$artikel ? 'artikel' : 'katalog'];
            $data[$j['cover']] = '/storage/'.$r->file('cover')->store($j['folder'], 'public'); // cover lama dibiarkan supaya perubahan ini bisa dibatalkan
            $this->balasan['cover'] = $data[$j['cover']];
        }
        $this->rekam->ubah($row->getTable(), ['id' => $row->id], $data);
        $this->segarkan = true;
    }

    private function tulisanPilihan(Request $r): void
    {
        $row = $this->tulisan((string) $r->input('id'));
        if (! $row instanceof Article) {
            throw new Tolak('Pilihan editor cuma buat artikel.');
        }
        $pilihan = $r->boolean('pilihan');
        $this->rekam->ubah('articles', ['id' => $row->id], Tulisan::pilihanTerpisah() ? ['is_editor_pick' => $pilihan] : ['badge' => $pilihan ? Tulisan::PILIHAN : null]);
        $this->segarkan = true;
    }

    private function hapusArtikel(Request $r): void
    {
        $this->hapusTulisan($r, 'a', Admin\ArticleController::class);
    }

    private function hapusRiset(Request $r): void
    {
        $this->hapusTulisan($r, 'r', Admin\ResearchController::class);
    }

    private function hapusTulisan(Request $r, string $t, string $kelas): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => ['string', 'regex:/^'.$t.'\d+$/']]);
        $this->lama($kelas, 'bulkDestroy', ['ids' => array_map(fn ($x) => (int) substr($x, 1), $v['ids'])]);
        $this->sasaran = $v['ids'];
        $this->segarkan = true;
    }

    /* ---------- News ---------- */

    /** Tim internal cuma boleh menyentuh beritanya sendiri, sama dengan daftar yang mereka lihat */
    private function berita(Request $r, array $ids)
    {
        $rows = News::query()->whereIn('id', $ids)->lockForUpdate()->get();
        if ($rows->count() !== count(array_unique($ids))) {
            throw new Tolak('Ada berita yang sudah dihapus. Muat ulang data dulu.');
        }
        if ($rows->contains(fn ($n) => ! Tulisan::boleh($n, $r->user()))) {
            abort(403);
        }
        $this->sasaran = $rows->map(fn ($n) => 'berita #'.$n->id)->all();
        $this->segarkan = true;

        return $rows;
    }

    private function idBerita(Request $r): array
    {
        return array_map('intval', $this->cek($r, ['ids' => 'required|array|max:200', 'ids.*' => 'integer'])['ids']);
    }

    private function beritaStatus(Request $r): void
    {
        $v = $this->cek($r, ['status' => 'required|in:published,draft']);
        foreach ($this->berita($r, $this->idBerita($r)) as $n) {
            $terbit = $v['status'] === 'published';
            $this->rekam->ubah('news', ['id' => $n->id], ['status' => $v['status']] + ($terbit && (! $n->published_at || Carbon::parse($n->published_at)->isFuture()) ? ['published_at' => now()] : [])
                + (! $terbit && $n->status === 'published' && ! $n->first_published_at ? ['first_published_at' => $n->published_at ?? $n->created_at] : []));
        }
    }

    private function beritaUtama(Request $r): void
    {
        $n = $this->berita($r, [(int) $r->input('id')])->first();
        $this->rekam->ubah('news', ['id' => $n->id], ['is_featured' => $r->boolean('utama')]);
    }

    private function hapusBerita(Request $r): void
    {
        $ids = $this->idBerita($r);
        $this->berita($r, $ids);
        $this->lama(Admin\NewsController::class, 'bulkDestroy', ['ids' => $ids]);
    }

    /* ---------- Data pasar ---------- */

    private function lapkeuBaca(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:1000', 'ids.*' => 'integer', 'dibaca' => 'required|boolean']);
        foreach ($v['ids'] as $id) {
            $this->rekam->ubah('idx_financial_reports', ['id' => (int) $id], ['is_read' => (bool) $v['dibaca'], 'read_at' => $v['dibaca'] ? now() : null]);
        }
    }

    private function lapkeuBacaSemua(): void
    {
        $this->lama(Admin\IdxFinancialReportController::class, 'markAllAsRead');
    }

    private function sinkron(Request $r): void
    {
        $id = (string) $r->input('id');
        $this->sasaran[] = $id;
        if ($id === 'lapkeu') {
            $h = app(IdxFinancialReportService::class)->fetchLatestReports(pageSize: 50);
            if (! in_array($h['status'] ?? '', ['success', 'info'])) {
                throw new Tolak(Str::limit((string) ($h['message'] ?? 'BEI belum menjawab.'), 200));
            }

            return;
        }
        abort_unless($r->user()->hasRole('admin'), 403);
        if ($id !== 'kurs') {
            throw new Tolak('Sumber ini disinkronkan otomatis, atau dari halamannya sendiri.');
        }
        $this->lama(Admin\ExchangeRateController::class, 'syncFrankfurter', ['start_year' => now()->year - 1]);
    }

    private function indukUbah(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|exists:master_stocks,code', 'nama' => 'required|string|max:255', 'sektor' => 'nullable|string|max:100', 'sub' => 'nullable|string|max:255',
            'subkode' => 'sometimes|nullable|string|max:10', 'logo' => 'sometimes|nullable|url|max:500', 'lk' => 'sometimes|nullable|string|max:20', 'tutup' => 'sometimes|nullable|string|max:10', 'syariah' => 'sometimes|boolean'], ['nama' => 'Nama perusahaan', 'subkode' => 'Kode sub-industri', 'lk' => 'Tanggal laporan', 'tutup' => 'Tutup buku']);
        $data = ['name' => $v['nama'], 'sector' => ($v['sektor'] ?? '') ?: null, 'sub_industry' => ($v['sub'] ?? '') ?: null];
        foreach (['subkode' => 'sub_industry_code', 'logo' => 'logo_url', 'lk' => 'fs_date', 'tutup' => 'fiscal_year_end'] as $k => $kolom) {
            if (array_key_exists($k, $v)) {
                $data[$kolom] = ($v[$k] ?? '') ?: null;
            }
        }
        if (array_key_exists('syariah', $v)) {
            $data['is_sharia'] = (bool) $v['syariah'];
        }
        $this->rekam->ubah('master_stocks', ['code' => $v['id']], $data);
        $this->sasaran[] = $v['id'];
        $this->segarkan = true;
    }

    private function hapusInduk(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => 'string|exists:master_stocks,code']);
        foreach ($v['ids'] as $kode) {
            $this->lama(Admin\MasterStockController::class, 'destroy', [], ['code' => $kode]);
        }
        $this->sasaran = $v['ids'];
        $this->segarkan = true;
    }

    private function indukImport(Request $r): void
    {
        $this->cek($r, ['file' => 'required|file|mimes:xlsx,xls|max:20480'], ['file' => 'File']);
        $this->lama(Admin\MasterStockController::class, 'import', [], [], ['file' => $r->file('file')]);
        $this->segarkan = true;
    }

    private function indukLogo(): void
    {
        $this->lama(Admin\MasterStockController::class, 'syncLogos');
        $this->segarkan = true;
    }

    /** Diubah langsung di tabelnya. Form lama melepas semua keterbukaan informasi kalau daftarnya tidak ikut dikirim. */
    private function emitenSimpan(Request $r): void
    {
        $t = $r->filled('id') ? (Ticker::find((int) $r->input('id')) ?: throw new Tolak('Profilnya sudah nggak ada.')) : null;
        $v = $this->cek($r, ['kode' => ['required', 'regex:/^[A-Za-z]{4,5}(\.JK)?$/'], 'nama' => 'required|string|max:255', 'sektor' => 'nullable|string|max:255', 'rek' => 'nullable|in:BUY,HOLD,SELL', 'profil' => 'nullable|string|max:20000', 'risiko' => 'nullable|string|max:20000'], ['kode' => 'Kode', 'nama' => 'Nama perusahaan']);
        $kode = strtoupper($v['kode']);
        $inti = Str::before($kode, '.');
        if (Ticker::query()->whereIn('symbol', [$inti, $inti.'.JK'])->when($t, fn ($q) => $q->where('id', '!=', $t->id))->exists()) {
            throw new Tolak("$inti sudah punya profil.");
        }
        $data = ['symbol' => $t && Str::before(strtoupper($t->symbol), '.') === $inti ? $t->symbol : $kode, 'company_name' => $v['nama'], 'sector' => ($v['sektor'] ?? '') ?: null, 'recommendation' => ($v['rek'] ?? '') ?: null, 'business_summary' => ($v['profil'] ?? '') ?: null, 'risk_summary' => ($v['risiko'] ?? '') ?: null];
        if ($t) {
            $this->rekam->ubah('tickers', ['id' => $t->id], $data);
        } else {
            $t = Ticker::create($data);
            $this->rekam->catatan[] = ['t' => 'tickers', 'w' => ['id' => $t->id], 'lama' => null, 'baru' => []];
        }
        $this->balasan['id'] = (string) $t->id;
        $this->sasaran[] = $kode;
        $this->segarkan = true;
    }

    private function emitenImport(Request $r): void
    {
        $this->cek($r, ['file' => 'required|file|mimes:xlsx,xls,csv|max:10240'], ['file' => 'File']);
        $this->lama(Admin\TickerController::class, 'import', [], [], ['file' => $r->file('file')]);
        $this->segarkan = true;
    }

    private function hapusEmiten(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => 'integer|exists:tickers,id']);
        foreach (Ticker::query()->whereIn('id', $v['ids'])->get() as $t) {
            $this->sasaran[] = $t->symbol;
            $this->lama(Admin\TickerController::class, 'destroy', [], ['emiten' => $t]);
        }
        $this->segarkan = true;
    }

    private function kursSimpan(Request $r): void
    {
        $v = $this->cek($r, ['k' => 'required|integer|min:1|max:4', 'th' => 'required|integer|min:2000|max:2099', 'tutup' => 'nullable|numeric|min:1', 'rata' => 'required|numeric|min:1', 'sumber' => 'nullable|string|max:50'], ['rata' => 'Kurs rata-rata', 'tutup' => 'Kurs penutupan']);
        $where = ['currency' => 'USD', 'target_currency' => 'IDR', 'year' => (int) $v['th'], 'quarter' => (int) $v['k']];
        $data = ['rate_closing' => $v['tutup'] ?? $v['rata'], 'rate_avg' => $v['rata'], 'source' => $v['sumber'] ?? null];
        $lama = $r->filled('id') ? DB::table('exchange_rates')->find((int) $r->input('id')) : null;
        if ($r->filled('id') && (! $lama || (int) $lama->year !== $where['year'] || (int) $lama->quarter !== $where['quarter'])) {
            throw new Tolak('Kuartalnya nggak bisa dipindah. Tambah kuartal baru saja.');
        }
        if (! $lama && DB::table('exchange_rates')->where($where)->exists()) {
            throw new Tolak('Kuartal ini sudah ada, ubah yang itu saja.');
        }
        $this->rekam->baris('exchange_rates', $where, fn () => $lama
            ? $this->lama(Admin\ExchangeRateController::class, 'update', $data, ['id' => $lama->id])
            : $this->lama(Admin\ExchangeRateController::class, 'store', $data + ['year' => $where['year'], 'quarter' => $where['quarter']]));
        $this->balasan['id'] = (string) DB::table('exchange_rates')->where($where)->value('id');
        $this->sasaran[] = "{$where['quarter']}Q{$where['year']}";
    }

    /* ---------- Mitra dan tim ---------- */

    private function mitra(Request $r): Partner
    {
        $p = Partner::query()->lockForUpdate()->find((int) $r->input('id')) ?: throw new Tolak('Mitranya sudah nggak ada.');
        $this->sasaran[] = 'mitra #'.$p->id;

        return $p;
    }

    private function mitraTerima(Request $r): void
    {
        $p = $this->mitra($r);
        if (! $p->user) {
            throw new Tolak('Akun mitra ini sudah dihapus, jadi nggak bisa diaktifkan.');
        }
        $this->lama(Admin\MitraController::class, 'approve', [], ['id' => $p->id]);
    }

    private function mitraCabut(Request $r): void
    {
        $p = $this->mitra($r);
        if (! $p->is_verified) {
            throw new Tolak('Akses mitra ini sudah dicabut.');
        }
        $this->lama(Admin\MitraController::class, 'revoke', [], ['id' => $p->id]);
    }

    private function mitraUbah(Request $r): void
    {
        $p = $this->mitra($r);
        if (! $p->user) {
            throw new Tolak('Akun mitra ini sudah dihapus, jadi datanya nggak bisa diubah.');
        }
        $v = $this->cek($r, ['sertifikasi' => 'required|string|max:255', 'spesialis' => 'required|string|max:255', 'link' => 'nullable|url|max:255', 'bank' => 'required|string|max:255', 'norek' => 'required|string|max:255', 'atasnama' => 'required|string|max:255', 'hp' => 'nullable|string|max:20', 'jabatan' => 'nullable|string|max:255'], ['sertifikasi' => 'Sertifikasi', 'spesialis' => 'Spesialisasi', 'bank' => 'Nama bank', 'norek' => 'Nomor rekening', 'atasnama' => 'Atas nama']);
        $this->rekam->baris('partners', ['id' => $p->id], fn () => $this->rekam->baris('user_profiles', ['user_id' => $p->user_id], fn () => $this->lama(Admin\MitraController::class, 'update', [
            'certification' => $v['sertifikasi'], 'specializations' => $v['spesialis'], 'portfolio_link' => $v['link'] ?? null, 'bank_name' => $v['bank'], 'bank_account_number' => $v['norek'], 'bank_account_name' => $v['atasnama'], 'phone_number' => $v['hp'] ?? null, 'position' => $v['jabatan'] ?? null,
        ], ['id' => $p->id])));
    }

    private function hapusMitra(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => 'integer|exists:partners,id']);
        foreach (Partner::query()->whereIn('id', $v['ids'])->get() as $p) {
            if ($p->is_verified) {
                throw new Tolak('Cabut dulu aksesnya, baru bisa dihapus.');
            }
            if (DB::table('honor_nilai as n')->leftJoin('honor_batch as b', 'b.id', '=', 'n.batch_id')->where('n.user_id', $p->user_id)->where('n.status', 'disetujui')->where(fn ($q) => $q->whereNull('b.id')->orWhere('b.status', '!=', 'dibayar'))->exists()
                || DB::table('honor_dana_bagi as n')->leftJoin('honor_batch as b', 'b.id', '=', 'n.batch_id')->where('n.user_id', $p->user_id)->where('n.honor', '>', 0)->where(fn ($q) => $q->whereNull('b.id')->orWhere('b.status', '!=', 'dibayar'))->exists()) {
                throw new Tolak('Mitra ini masih punya honor yang belum dibayar, jadi datanya belum bisa dihapus.');
            }
            $this->sasaran[] = 'mitra #'.$p->id;
            $this->lama(Admin\MitraController::class, 'destroy', [], ['id' => $p->id]);
        }
    }

    private function adminTerakhir(User $u): bool
    {
        return $u->hasRole('admin') && User::role('admin')->count() <= 1;
    }

    private function timBuat(Request $r): void
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $v = $this->cek($r, ['nama' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'jabatan' => 'nullable|string|max:255', 'peran' => 'required|in:admin,editor,tim_internal', 'sandi' => 'required|string|min:8'], ['nama' => 'Nama', 'email' => 'Email', 'peran' => 'Peran', 'sandi' => 'Password']);
        $this->lama(Admin\TimInternalController::class, 'store', ['name' => $v['nama'], 'email' => $v['email'], 'position' => $v['jabatan'] ?? null, 'password' => $v['sandi'], 'password_confirmation' => $v['sandi']]);
        $u = User::where('email', $v['email'])->firstOrFail();
        if ($v['peran'] !== 'tim_internal') {
            $u->syncRoles([$v['peran']]);
        }
        $this->balasan['id'] = $u->id;
        $this->sasaran[] = $u->email.' sebagai '.$v['peran'];
    }

    private function timUbah(Request $r): void
    {
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $v = $this->cek($r, ['id' => 'required|exists:users,id', 'nama' => 'required|string|max:255', 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($r->input('id'))], 'jabatan' => 'nullable|string|max:255', 'peran' => 'required|in:admin,editor,tim_internal', 'sandi' => 'nullable|string|min:8'], ['nama' => 'Nama', 'email' => 'Email', 'peran' => 'Peran', 'sandi' => 'Password']);
        $u = User::findOrFail($v['id']);
        abort_unless($u->hasAnyRole(['admin', 'editor', 'tim_internal']), 404);
        if ($v['peran'] !== 'admin' && $u->hasRole('admin')) {
            if ($u->id === $r->user()->id) {
                throw new Tolak('Kamu nggak bisa menurunkan peranmu sendiri.');
            }
            if ($this->adminTerakhir($u)) {
                throw new Tolak('Harus ada minimal satu admin.');
            }
        }
        $this->lama(Admin\TimInternalController::class, 'update', ['name' => $v['nama'], 'email' => $v['email'], 'position' => $v['jabatan'] ?? null] + (empty($v['sandi']) ? [] : ['password' => $v['sandi'], 'password_confirmation' => $v['sandi']]), ['id' => $u->id]);
        $u = $u->fresh();
        if (! $u->hasRole($v['peran']) || $u->roles->whereIn('name', ['admin', 'editor', 'tim_internal'])->count() > 1) {
            $u->syncRoles($u->roles->pluck('name')->diff(['admin', 'editor', 'tim_internal'])->push($v['peran'])->all());
        }
        $this->sasaran[] = $u->email.' sebagai '.$v['peran'];
    }

    private function hapusTim(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:20', 'ids.*' => 'exists:users,id']);
        foreach (User::query()->whereIn('id', $v['ids'])->get() as $u) {
            abort_unless($u->hasAnyRole(['admin', 'editor', 'tim_internal']), 404);
            if ($this->adminTerakhir($u)) {
                throw new Tolak('Ini satu-satunya admin.');
            }
            $this->sasaran[] = $u->email;
            $this->lama(Admin\TimInternalController::class, 'destroy', [], ['id' => $u->id]);
        }
    }

    /* ---------- Setelan ---------- */

    private function simpanSetelan(string $kunci, string $nilai, string $jenis = 'text'): void
    {
        $this->rekam->baris('settings', ['key' => $kunci], function () use ($kunci, $nilai, $jenis) {
            Setting::setValue($kunci, $nilai, Setting::where('key', $kunci)->value('type') ?: $jenis);
        });
        $this->sasaran[] = $kunci;
    }

    /** Cuma kunci yang dikirim yang ditulis. Form lama menulis ulang semuanya, jadi setelan lain bisa ikut tertimpa. */
    private function setelan(Request $r): void
    {
        $v = $this->cek($r, [
            'site_name' => 'sometimes|required|string|max:100', 'site_description' => 'sometimes|nullable|string|max:500', 'whatsapp_number' => 'sometimes|nullable|string|max:20', 'playstore_link' => 'sometimes|nullable|url|max:255',
            'trial_artikel_limit' => 'sometimes|required|integer|min:0|max:100', 'trial_riset_limit' => 'sometimes|required|integer|min:0|max:100', 'market_top_tickers' => 'sometimes|nullable|string|max:500', 'market_watchlist_tickers' => 'sometimes|nullable|string|max:500', 'market_trending_tickers' => 'sometimes|nullable|string|max:500',
            'openrouter_default_model' => 'sometimes|required|string|max:100', 'openrouter_fallback_model' => 'sometimes|nullable|string|max:100', 'site_logo' => 'sometimes|image|mimes:png,jpg,jpeg,webp|max:2048',
        ], ['site_name' => 'Nama situs', 'site_logo' => 'Logo']);
        foreach (array_intersect_key($v, array_flip(MenuData::SETELAN)) as $k => $nilai) {
            $this->simpanSetelan($k, (string) $nilai);
        }
        if ($r->hasFile('site_logo')) {
            $this->simpanSetelan('site_logo', $r->file('site_logo')->store('settings', 'public'), 'image');
            $this->balasan['logo'] = Storage::url(Setting::where('key', 'site_logo')->value('value'));
        }
        if (! $this->sasaran) {
            throw new Tolak('Belum ada yang diubah.');
        }
        $this->segarkan = true;
    }

    private function setelanRekening(Request $r): void
    {
        $v = $this->cek($r, ['rekening' => 'required|string|min:5|max:500'], ['rekening' => 'Info rekening']);
        $this->simpanSetelan('bank_account_info', $v['rekening'], 'textarea');
        $this->segarkan = true;
    }

    private function setelanTutup(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|in:'.implode(',', array_keys(MenuData::PERAWATAN)), 'tutup' => 'required|boolean']);
        $this->simpanSetelan($v['id'], $v['tutup'] ? '1' : '0', 'boolean');
        $this->segarkan = true;
    }
}
