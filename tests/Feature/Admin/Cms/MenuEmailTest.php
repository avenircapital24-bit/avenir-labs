<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\EmailBlast;
use App\Models\User;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Http\Client\Request as Kiriman;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/** Tidak ada yang benar-benar dikirim: semua permintaan ke Brevo dijawab Http::fake */
class MenuEmailTest extends CmsTestCase
{
    private int $kredit = 1000;

    private ?int $gagalKirim = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.brevo.api_key' => 'kunci-uji', 'services.brevo.sender_email' => 'kabar@avenir.test', 'services.brevo.sender_name' => 'Avenir Uji']);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'api.brevo.com/v3/account' => fn () => Http::response(['email' => 'rahasia@perusahaan.test', 'plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => $this->kredit]]]),
            'api.brevo.com/v3/smtp/email' => fn () => $this->gagalKirim ? Http::response(['message' => 'Ditolak'], $this->gagalKirim) : Http::response(['messageId' => '<uji@brevo>'], 201),
        ]);
    }

    private function surat(array $o = []): EmailBlast
    {
        return EmailBlast::create($o + ['title' => 'Kabar Desember', 'mode' => 'custom_content', 'subject' => 'Halo {{name}}', 'body_content' => '<p>Isi &amp; angka</p>', 'sender_name' => 'Avenir', 'sender_email' => 'kabar@avenir.test', 'target_type' => 'all_users', 'target_criteria' => ['roles' => ['user']], 'status' => 'draft', 'created_by' => $this->admin->id]);
    }

    private function baca(array $q = [], ?User $oleh = null)
    {
        return $this->actingAs($oleh ?? $this->admin)->getJson('/admin/cms/menu/email?'.http_build_query($q));
    }

    /** Yang dikirim layar setelah panel konfirmasinya dibuka */
    private function janji(EmailBlast $x): array
    {
        $k = $this->baca(['penerima' => $x->id])->assertOk()->json();

        return ['id' => $x->id, 'jumlah' => $k['n'], 'sidik' => $k['sidik'] ?? str_repeat('0', 32)];
    }

    private function terkirim(): int
    {
        return Http::recorded(fn (Kiriman $r) => str_ends_with($r->url(), '/smtp/email'))->count();
    }

    public function test_izin_sama_dengan_halaman_lama(): void
    {
        $x = $this->surat();
        $this->baca()->assertOk();
        $this->baca([], $this->tim)->assertOk();
        $pembaca = $this->akun('Pembaca', 'subscriber');
        $this->baca([], $pembaca)->assertForbidden();
        $this->lakukan('email.send', ['id' => $x->id], $pembaca)->assertForbidden();
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->getJson('/admin/cms/menu/email')->assertUnauthorized();
        $this->postJson('/admin/cms/tindakan/email.send', ['id' => $x->id])->assertUnauthorized();
        $this->assertSame(0, $this->terkirim());
    }

    public function test_data_dengan_tabel_kosong_dan_baris_aneh(): void
    {
        $d = $this->baca()->assertOk()->json();
        $this->assertSame([], $d['rows']);
        $this->assertSame(['n' => 0, 'ok' => 0, 'gagal' => 0], $d['bulan']);
        $this->assertStringContainsString('[[ISI]]', $d['bungkus']);

        $pembuat = $this->akun('Sudah Pergi', 'admin');
        $id = DB::table('email_blasts')->insertGetId(['title' => 'Aneh', 'mode' => 'custom_content', 'subject' => null, 'body_content' => null, 'target_type' => 'role', 'target_criteria' => '{rusak', 'attachments' => '"teks"', 'template_params' => '[1', 'status' => 'entah', 'created_by' => $pembuat->id, 'created_at' => null]);
        $pembuat->delete();
        $r = $this->baca()->assertOk()->json('rows.0');
        $this->assertSame([], $r['pilih']);
        $this->assertSame(0, $r['lampiran']);
        $this->assertNull($r['day']);
        $this->baca(['satu' => $id])->assertOk()->assertJson(['ada' => true, 'isi' => '', 'susunan' => null, 'lampir' => []]);
        $this->baca(['penerima' => $id])->assertOk()->assertJson(['n' => 0]);
        $this->baca(['satu' => 9999])->assertOk()->assertJson(['ada' => false]);
        $this->baca(['log' => $id])->assertOk()->assertJson(['total' => 0, 'rows' => []]);
        $this->baca(['q' => '100%'])->assertOk()->assertJson(['rows' => []]);
    }

    public function test_kuota_tidak_membocorkan_isi_akun_brevo(): void
    {
        $r = $this->baca(['kuota' => 1])->assertOk()->assertExactJson(['st' => 'ok', 'sisa' => 1000]);
        $this->assertStringNotContainsString('rahasia', $r->getContent());
        $this->assertStringNotContainsString('kunci-uji', $this->baca()->getContent());
        config(['services.brevo.api_key' => '']);
        $this->baca(['kuota' => 1])->assertExactJson(['st' => 'kosong', 'sisa' => null]);
    }

    public function test_peran_yang_belum_ada_tidak_ditawarkan(): void
    {
        $peran = array_column($this->baca()->json('peran'), 0);
        $this->assertContains('mitra', $peran);
        $this->assertNotContains('client', $peran);
        $this->baca(['hitung' => 'role', 'pilih' => 'client'])->assertOk()->assertJson(['n' => 0])->assertJsonStructure(['pesan']);
        $this->baca(['hitung' => 'role', 'pilih' => 'admin,tim_internal'])->assertJson(['n' => 2]);
    }

    public function test_buat_draft_dan_batalkan(): void
    {
        $isi = ['judul' => 'Baru', 'subjek' => 'Subjek', 'isi' => '<p>Halo</p>', 'nama' => 'Avenir', 'alamat' => 'kabar@avenir.test', 'target' => 'manual_list', 'emails' => ['a@uji.test', 'Budi <b@uji.test>'], 'lampir' => [], 'susunan' => '{"blok":[{"id":"x","type":"text","props":{"content":""}}],"tema":"light"}'];
        $r = $this->lakukan('email.save', $isi, null, 'kunci-sama-1')->assertOk()->assertJson(['urung' => true]);
        $ulang = $this->lakukan('email.save', $isi, null, 'kunci-sama-1')->assertOk();
        $this->assertSame($r->json('ref'), $ulang->json('ref'));
        $this->assertSame(1, EmailBlast::count());
        $x = EmailBlast::first();
        $this->assertSame(['draft', $this->admin->id, '<p>Halo</p>'], [$x->status, $x->created_by, $x->body_content]);
        $s = $this->baca(['satu' => $x->id])->json();
        $this->assertSame($isi['susunan'], $s['susunan']);
        $this->assertSame(['a@uji.test', 'Budi <b@uji.test>'], $s['emails']);
        $this->baca(['penerima' => $x->id])->assertJson(['n' => 2, 'larang' => '']);

        $this->lakukan('email.save.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertSame(0, EmailBlast::count());
        $this->assertSame(0, $this->terkirim());
    }

    public function test_email_lama_yang_tidak_diubah_isinya_tetap_sama_persis(): void
    {
        $asli = "<!DOCTYPE html>\r\n<html><body>\t<p>A &nbsp;&amp; B “kutip”</p>\r\n\r\n</body></html>\n  ";
        $x = $this->surat(['body_content' => $asli, 'template_params' => ['x' => 1], 'attachments' => [['name' => 'lama.pdf', 'path' => 'email-attachments/lama.pdf', 'url' => 'https://avenir.test/storage/lama.pdf', 'size' => 10, 'mime' => 'application/pdf']], 'target_type' => 'manual_list', 'target_criteria' => ['raw_emails' => "a@uji.test\nb@uji.test", 'selected_emails' => []]]);
        $awal = (array) DB::table('email_blasts')->find($x->id);
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $this->baca(['satu' => $x->id])->json('sidik')])->assertOk();
        $this->assertSame($awal, (array) DB::table('email_blasts')->find($x->id));

        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $this->baca(['satu' => $x->id])->json('sidik'), 'judul' => 'Nama baru'])->assertOk();
        $kini = (array) DB::table('email_blasts')->find($x->id);
        $this->assertSame('Nama baru', $kini['title']);
        unset($awal['title'], $kini['title'], $awal['updated_at'], $kini['updated_at']);
        $this->assertSame($awal, $kini);
    }

    public function test_ubah_draft_bolak_balik_dan_menolak_versi_lama(): void
    {
        $x = $this->surat();
        $sidik = $this->baca(['satu' => $x->id])->json('sidik');
        $this->bolakBalik('email.save', ['id' => $x->id, 'sidik' => $sidik, 'judul' => 'Ganti', 'isi' => '<b>baru</b>', 'target' => 'role', 'pilih' => ['mitra']], 'email_blasts', ['id' => $x->id], ['title' => 'Ganti', 'body_content' => '<b>baru</b>', 'target_type' => 'role']);
        $x->update(['title' => 'Diubah orang lain']);
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $sidik, 'judul' => 'Timpa'])->assertStatus(409);
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $this->baca(['satu' => $x->id])->json('sidik'), 'judul' => ''])->assertStatus(422);
        $this->assertSame('Diubah orang lain', $x->fresh()->title);
    }

    public function test_perubahan_tidak_bisa_diurungkan_setelah_dijadwalkan(): void
    {
        $x = $this->surat();
        $r = $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $this->baca(['satu' => $x->id])->json('sidik'), 'judul' => 'Ganti'])->assertOk();
        $x->update(['status' => 'scheduled', 'scheduled_at' => now()->addDay()]);
        $this->lakukan('email.save.undo', ['ref' => $r->json('ref')])->assertStatus(409);
        $this->assertSame('Ganti', $x->fresh()->title);
    }

    public function test_kirim_ke_jumlah_yang_dikonfirmasi(): void
    {
        $x = $this->surat();
        $j = $this->janji($x);
        $this->assertSame(User::count(), $j['jumlah']);
        $this->lakukan('email.send', $j, null, 'kunci-kirim-1')->assertOk()->assertJson(['urung' => false, 'status' => 'completed', 'ok' => $j['jumlah'], 'gagal' => 0]);
        $n = $this->terkirim();
        $this->assertSame(1, $n);
        $this->lakukan('email.send', $j, null, 'kunci-kirim-1')->assertOk();
        $this->lakukan('email.send', $j, null, 'kunci-kirim-2')->assertStatus(409);
        $this->lakukan('email.send.undo', ['ref' => 1])->assertStatus(409);
        $this->assertSame($n, $this->terkirim());
        $this->assertDatabaseHas('email_blast_recipients', ['email_blast_id' => $x->id, 'status' => 'sent', 'email' => strtolower($this->admin->email)]);

        $log = $this->baca(['log' => $x->id, 'cari' => $this->admin->email, 'st' => 'sent'])->assertOk()->json();
        $this->assertSame(1, $log['total']);
        $this->assertSame('<uji@brevo>', $log['rows'][0]['nomor']);
        $this->baca(['satu' => $x->id])->assertJson(['larang' => 'Email ini sudah selesai dikirim.', 'antre' => 0]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'cms.email.send']);
    }

    public function test_kirim_ditolak_kalau_penerima_atau_isinya_berubah(): void
    {
        $x = $this->surat();
        $j = $this->janji($x);
        $this->akun('Orang Baru', 'user');
        $this->lakukan('email.send', $j)->assertStatus(409)->assertJsonPath('pesan', fn ($p) => str_contains($p, 'Belum ada yang dikirim'));
        $j = $this->janji($x);
        $x->update(['body_content' => '<p>Diam-diam diganti</p>']);
        $this->lakukan('email.send', $j)->assertStatus(409);
        $this->lakukan('email.send', ['id' => $x->id])->assertStatus(422);
        $this->assertSame(0, $this->terkirim());
        $this->assertSame('draft', $x->fresh()->status);
    }

    public function test_selisih_kecil_penerima_masih_diterima(): void
    {
        User::factory()->count(118)->create();
        $x = $this->surat();
        $j = $this->janji($x);
        $this->assertSame(120, $j['jumlah']);
        User::factory()->count(3)->create();
        $this->lakukan('email.send', $j)->assertStatus(409);
        User::orderByDesc('created_at')->whereNotIn('id', [$this->admin->id, $this->tim->id])->first()->delete();
        $this->lakukan('email.send', $j)->assertOk()->assertJson(['ok' => 122]);
    }

    public function test_kirim_tanpa_penerima_kuota_habis_dan_kunci_kosong(): void
    {
        $kosong = $this->surat(['target_type' => 'subscription_status', 'target_criteria' => ['statuses' => ['cancelled']]]);
        $this->lakukan('email.send', ['jumlah' => 5] + $this->janji($kosong))->assertStatus(409);
        $x = $this->surat();
        $this->kredit = 0;
        $this->lakukan('email.send', $this->janji($x))->assertStatus(409)->assertJsonPath('pesan', fn ($p) => str_contains($p, 'Kuota'));
        config(['services.brevo.api_key' => '']);
        $this->lakukan('email.send', $this->janji($x))->assertStatus(409)->assertJsonPath('pesan', 'Belum ada yang dikirim. Kunci Brevo belum diisi di server.');
        $this->assertSame('draft', $x->fresh()->status);
        $this->assertSame(0, $this->terkirim());
    }

    public function test_yang_gagal_dicatat_dan_tidak_bisa_dikirim_dua_kali(): void
    {
        $x = $this->surat();
        $this->gagalKirim = 400;
        $r = $this->lakukan('email.send', $this->janji($x))->assertOk();
        $this->assertSame(0, $r->json('ok'));
        $this->assertSame(User::count(), $r->json('gagal'));
        $this->assertDatabaseHas('email_blast_recipients', ['email_blast_id' => $x->id, 'status' => 'failed']);
        $this->gagalKirim = null;
        $n = $this->terkirim();

        /* Dibatalkan di tengah pengiriman: mungkin sudah sampai ke sebagian orang */
        $tengah = $this->surat(['status' => 'cancelled', 'started_at' => now()]);
        $this->lakukan('email.send', $this->janji($tengah))->assertStatus(409);
        /* Pernah terkirim ke sebagian */
        $sebagian = $this->surat(['status' => 'failed', 'started_at' => now()]);
        DB::table('email_blast_recipients')->insert(['email_blast_id' => $sebagian->id, 'email' => 'x@uji.test', 'status' => 'sent']);
        $this->lakukan('email.send', $this->janji($sebagian))->assertStatus(409);
        $this->assertSame($n, $this->terkirim());
        /* Jadwalnya dibatalkan sebelum jalan: masih bisa dipakai lagi */
        $batal = $this->surat(['status' => 'cancelled', 'scheduled_at' => now()->addDay()]);
        $this->lakukan('email.save', ['id' => $batal->id, 'sidik' => $this->baca(['satu' => $batal->id])->json('sidik'), 'judul' => 'Pakai lagi'])->assertOk();
        $this->assertSame('draft', $batal->fresh()->status);
    }

    public function test_berhenti_di_tengah_tidak_dikirim_ulang_oleh_tombol_coba_lagi(): void
    {
        $x = $this->surat();
        $j = $this->janji($x);
        $palsu = \Mockery::mock(BrevoEmailService::class);
        $palsu->shouldReceive('assertEmailQuotaAvailable');
        $palsu->shouldReceive('sendBatchBroadcast')->once()->andThrow(new \RuntimeException('Putus'));
        $this->app->instance(BrevoEmailService::class, $palsu);
        $this->lakukan('email.send', $j, null, 'kunci-putus-1')->assertOk()->assertJson(['status' => 'failed'])->assertJsonPath('pesan', fn ($p) => str_contains($p, 'berhenti di tengah'));
        $this->lakukan('email.send', $j, null, 'kunci-putus-1')->assertOk();
    }

    public function test_dua_admin_menekan_kirim_bersamaan(): void
    {
        $x = $this->surat();
        $j = $this->janji($x);
        $gembok = Cache::lock('cms.kirim.email.'.$x->id, 60);
        $gembok->get();
        $this->lakukan('email.send', $j)->assertStatus(409);
        $this->assertSame(0, $this->terkirim());
        $gembok->release();
        $this->lakukan('email.send', $j)->assertOk();
    }

    public function test_jadwalkan_ubah_dan_batalkan(): void
    {
        $x = $this->surat();
        $j = $this->janji($x);
        $this->lakukan('email.schedule', $j + ['waktu' => now()->subHour()->format('Y-m-d H:i')])->assertStatus(409);
        $this->lakukan('email.schedule', ['jumlah' => $j['jumlah'] + 5] + $j + ['waktu' => now()->addDay()->format('Y-m-d H:i')])->assertStatus(409);
        $waktu = now()->addDay()->setTime(9, 0);
        $r = $this->lakukan('email.schedule', $j + ['waktu' => $waktu->format('Y-m-d H:i')], null, 'kunci-jadwal-1')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('email.schedule', $j + ['waktu' => $waktu->format('Y-m-d H:i')], null, 'kunci-jadwal-1')->assertOk();
        $x->refresh();
        $this->assertSame(['scheduled', $waktu->format('Y-m-d H:i:s'), '<p>Isi &amp; angka</p>'], [$x->status, $x->scheduled_at->format('Y-m-d H:i:s'), $x->body_content]);
        $this->lakukan('email.schedule.undo', ['ref' => $r->json('ref')])->assertStatus(409);

        /* Mengubah isi email terjadwal menghentikan jadwalnya dulu */
        $sidik = $this->baca(['satu' => $x->id])->json('sidik');
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $sidik, 'judul' => 'Ganti'])->assertStatus(409);
        $this->lakukan('email.draft', ['id' => $x->id, 'sidik' => $sidik, 'judul' => 'Ganti'])->assertOk()->assertJson(['urung' => false]);
        $this->assertSame('draft', $x->fresh()->status);

        $this->lakukan('email.schedule', $this->janji($x) + ['waktu' => $waktu->format('Y-m-d H:i')])->assertOk();
        $this->lakukan('email.cancel', ['id' => $x->id])->assertOk()->assertJson(['urung' => false]);
        $this->assertSame('cancelled', $x->fresh()->status);
        $this->lakukan('email.cancel', ['id' => $x->id])->assertStatus(409);
        $this->travelTo($waktu->copy()->addMinute());
        $this->artisan('email-blast:process-scheduled')->assertSuccessful();
        $this->assertSame(0, $this->terkirim());
    }

    public function test_yang_jadwalnya_jatuh_sekarang_tidak_dikirim_dua_jalur(): void
    {
        $x = $this->surat(['status' => 'scheduled', 'scheduled_at' => now()->subMinute()]);
        $this->lakukan('email.send', $this->janji($x))->assertStatus(409);
        $this->assertSame(0, $this->terkirim());
    }

    public function test_kirim_tes_cuma_ke_alamat_yang_diketik(): void
    {
        $x = $this->surat();
        $this->lakukan('email.test', ['id' => $x->id, 'ke' => 'bukan email'])->assertStatus(422);
        $this->lakukan('email.test', ['id' => $x->id, 'ke' => 'cek@uji.test'], null, 'kunci-tes-1')->assertOk();
        $this->lakukan('email.test', ['id' => $x->id, 'ke' => 'cek@uji.test'], null, 'kunci-tes-1')->assertOk();
        $k = Http::recorded(fn (Kiriman $r) => str_ends_with($r->url(), '/smtp/email'));
        $this->assertCount(1, $k);
        $this->assertSame([['email' => 'cek@uji.test', 'name' => 'Admin Uji']], $k->first()[0]['to']);
        $this->assertStringStartsWith('[TEST] ', $k->first()[0]['subject']);
        $this->assertSame('draft', $x->fresh()->status);
        $this->assertStringNotContainsString('cek@uji.test', (string) DB::table('activity_logs')->where('action', 'cms.email.test')->value('description'));
        $brevo = $this->surat(['mode' => 'brevo_template', 'brevo_template_id' => 7]);
        $this->lakukan('email.test', ['id' => $brevo->id, 'ke' => 'cek@uji.test'])->assertStatus(409);
    }

    public function test_hapus_dan_yang_sedang_dikirim_tidak_bisa(): void
    {
        $x = $this->surat(['status' => 'completed']);
        DB::table('email_blast_recipients')->insert(['email_blast_id' => $x->id, 'email' => 'x@uji.test', 'status' => 'sent']);
        $jalan = $this->surat(['status' => 'processing']);
        $this->lakukan('email.delete', ['ids' => [$x->id, $jalan->id]])->assertStatus(409);
        $this->assertSame(2, EmailBlast::count());
        $this->lakukan('email.delete', ['ids' => [$x->id]], null, 'kunci-hapus-1')->assertOk();
        $this->lakukan('email.delete', ['ids' => [$x->id]], null, 'kunci-hapus-1')->assertOk();
        $this->assertDatabaseMissing('email_blasts', ['id' => $x->id]);
        $this->lakukan('email.cancel', ['id' => $jalan->id])->assertOk();
    }

    public function test_gambar_dan_lampiran(): void
    {
        Storage::fake('public');
        $r = $this->lakukan('email.image', ['file' => UploadedFile::fake()->image('grafik.png')])->assertOk();
        $this->assertStringStartsWith(url('/storage/email-images/email_img_'), $r->json('url'));
        $this->lakukan('email.image', ['file' => UploadedFile::fake()->create('jahat.svg', 5, 'image/svg+xml')])->assertStatus(422);
        $this->lakukan('email.file', ['file' => UploadedFile::fake()->create('jahat.php', 5)])->assertStatus(422);
        $f = $this->lakukan('email.file', ['file' => UploadedFile::fake()->createWithContent('Laporan 3Q26.pdf', '%PDF-1.4 isi laporan')])->assertOk()->json('file');
        $this->assertSame('Laporan 3Q26.pdf', $f['name']);
        Storage::disk('public')->assertExists($f['path']);

        $x = $this->surat();
        $sidik = fn () => $this->baca(['satu' => $x->id])->json('sidik');
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $sidik(), 'lampir' => [['name' => 'a', 'path' => '../.env']]])->assertStatus(409);
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $sidik(), 'lampir' => [['name' => 'a', 'path' => 'bukti/orang.jpg']]])->assertStatus(409);
        $this->lakukan('email.save', ['id' => $x->id, 'sidik' => $sidik(), 'lampir' => [$f]])->assertOk();
        $this->assertSame($f['path'], $x->fresh()->attachments[0]['path']);
        $this->lakukan('email.test', ['id' => $x->id, 'ke' => 'cek@uji.test'])->assertOk();
        $this->assertSame('%PDF-1.4 isi laporan', base64_decode(Http::recorded(fn (Kiriman $r) => str_ends_with($r->url(), '/smtp/email'))->first()[0]['attachment'][0]['content']));
    }

    public function test_publikasi_cuma_yang_sudah_terbit(): void
    {
        $this->artikel(['title' => 'Sudah terbit', 'excerpt' => null, 'content' => '<p>Ringkas <b>sekali</b></p>']);
        $this->artikel(['title' => 'Masih draft', 'status' => 'draft']);
        $this->riset(['title' => 'Riset bank']);
        $r = $this->baca(['publikasi' => 'article'])->assertOk()->json('rows');
        $this->assertSame(['Sudah terbit'], array_column($r, 'title'));
        $this->assertSame('Ringkas sekali', $r[0]['excerpt']);
        $this->baca(['publikasi' => 'research', 'cari' => 'bank'])->assertJsonCount(1, 'rows');
        $this->baca(['publikasi' => 'news'])->assertJsonCount(0, 'rows');
    }

    public function test_alamat_lama_membuka_padanannya(): void
    {
        $x = $this->surat();
        $baru = route('admin.dashboard');
        $this->actingAs($this->tim);
        foreach (['/create' => 'emailtulis-baru', "/{$x->id}/edit" => 'emailtulis-'.$x->id, "/{$x->id}" => 'emaillihat-'.$x->id] as $lama => $ke) {
            $this->get('/admin/email-blasts'.$lama)->assertRedirect("$baru#kelola-$ke");
        }
        $this->get('/admin/email-blasts/create?lama=1')->assertOk();
        $this->get("/admin/email-blasts/{$x->id}?lama=1")->assertOk();
        $this->getJson('/admin/email-blasts/api/brevo-ping')->assertOk();
        Role::findByName('admin');
    }
}
