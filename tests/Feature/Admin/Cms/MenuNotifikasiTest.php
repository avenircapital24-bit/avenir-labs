<?php

namespace Tests\Feature\Admin\Cms;

use App\Jobs\SendEmailBlastJob;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/** Emailnya cuma sampai antrean palsu, tidak ada yang keluar */
class MenuNotifikasiTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** Kolom penerima ada di database yang dibuat manual, tapi belum ada migrasinya */
    private function kolomPenerima(): void
    {
        Schema::table('notifications', function (Blueprint $t) {
            $t->string('target_audience')->nullable();
            $t->text('target_emails')->nullable();
        });
    }

    private function notif(array $o = []): int
    {
        static $n = 1000;
        DB::table('notifications')->insert($o + ['id' => ++$n, 'title' => 'Riset baru', 'category' => 'Riset Baru', 'url' => '/katalog/x', 'excerpt' => 'Ringkas', 'is_new' => true, 'published_at' => now()->subDay(), 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);

        return $n;
    }

    private function baca(array $q = [])
    {
        return $this->actingAs($this->admin)->getJson('/admin/cms/menu/notifikasi?'.http_build_query($q));
    }

    private function isi(array $o = []): array
    {
        return $o + ['judul' => 'Outlook 3Q26', 'kat' => 'ARTIKEL', 'ringkas' => 'Baca ya', 'url' => 'https://researchavenir.com/artikel/x', 'kelompok' => 'Semua User', 'emails' => [], 'tgl' => now()->toDateString(), 'pukul' => '09:00'];
    }

    private const SPESIFIK = 'Pilih Email Spesifik (Multi-Select)';

    public function test_khusus_admin(): void
    {
        $id = $this->notif();
        $this->baca()->assertOk();
        foreach ([$this->tim, $this->akun('Pembaca', 'subscriber')] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/notifikasi')->assertForbidden();
            foreach (['create', 'update', 'blast', 'delete'] as $a) {
                $this->lakukan('notifikasi.'.$a, ['id' => $id, 'ids' => [$id]], $u)->assertForbidden();
            }
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/admin/cms/menu/notifikasi')->assertUnauthorized();
        Queue::assertNothingPushed();
    }

    public function test_data_kosong_dan_baris_aneh(): void
    {
        $this->baca()->assertOk()->assertJson(['rows' => [], 'semua' => 0, 'ingat' => false]);
        $this->kolomPenerima();
        $id = $this->notif(['title' => null, 'category' => null, 'url' => null, 'excerpt' => null, 'published_at' => null, 'created_at' => null, 'target_audience' => '3 Email Spesifik', 'target_emails' => '["a@b.test"']);
        $this->baca()->assertOk()->assertJson(['ingat' => true, 'rows' => [['id' => (string) $id, 'judul' => '', 'kat' => 'General', 'emails' => [], 'day' => null]]]);
        /* Daftar yang rusak tidak boleh berubah jadi kiriman ke semua akun */
        $this->baca(['penerima' => $id])->assertJson(['n' => 0])->assertJsonStructure(['pesan']);
        $this->lakukan('notifikasi.blast', ['id' => $id, 'jumlah' => 2, 'sidik' => str_repeat('a', 32)])->assertStatus(409);
        Queue::assertNothingPushed();
    }

    public function test_buat_mengirim_ke_jumlah_yang_dikonfirmasi(): void
    {
        $n = $this->baca(['hitung' => 'Semua User'])->json('n');
        $this->assertSame(User::count(), $n);
        $this->lakukan('notifikasi.create', $this->isi(['jumlah' => $n + 1]))->assertStatus(409);
        $this->lakukan('notifikasi.create', $this->isi())->assertStatus(422);
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNothingPushed();

        $r = $this->lakukan('notifikasi.create', $this->isi(['jumlah' => $n]), null, 'kunci-notif-1')->assertOk()->assertJson(['urung' => false, 'jumlah' => $n]);
        $this->lakukan('notifikasi.create', $this->isi(['jumlah' => $n]), null, 'kunci-notif-1')->assertOk();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['id' => $r->json('baris.id'), 'title' => 'Outlook 3Q26', 'published_at' => now()->toDateString().' 09:00:00']);
        Queue::assertPushed(SendEmailBlastJob::class, $n);
    }

    public function test_alamat_tertentu(): void
    {
        $this->baca(['email' => 'a@uji.test salah b@uji.test a@uji.test'])->assertJson(['n' => 2]);
        $this->lakukan('notifikasi.create', $this->isi(['kelompok' => self::SPESIFIK, 'emails' => ['salah'], 'jumlah' => 1]))->assertStatus(409);
        $this->lakukan('notifikasi.create', $this->isi(['kelompok' => 'Entah', 'jumlah' => 1]))->assertStatus(422);
        $this->lakukan('notifikasi.create', $this->isi(['kelompok' => self::SPESIFIK, 'emails' => ['a@uji.test', 'b@uji.test'], 'jumlah' => 2]))->assertOk();
        Queue::assertPushed(SendEmailBlastJob::class, 2);
        Queue::assertPushed(SendEmailBlastJob::class, fn ($j) => in_array($j->recipient, ['a@uji.test', 'b@uji.test']));
    }

    public function test_kirim_lagi_memakai_penerima_tersimpan(): void
    {
        $this->kolomPenerima();
        $id = $this->notif(['target_audience' => 'a@uji.test', 'target_emails' => '["a@uji.test"]']);
        $k = $this->baca(['penerima' => $id])->assertJson(['n' => 1])->json();
        $this->lakukan('notifikasi.blast', ['id' => $id, 'jumlah' => 1, 'sidik' => $k['sidik']], null, 'kunci-lagi-1')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('notifikasi.blast', ['id' => $id, 'jumlah' => 1, 'sidik' => $k['sidik']], null, 'kunci-lagi-1')->assertOk();
        Queue::assertPushed(SendEmailBlastJob::class, 1);
        DB::table('notifications')->where('id', $id)->update(['title' => 'Diganti']);
        $this->lakukan('notifikasi.blast', ['id' => $id, 'jumlah' => 1, 'sidik' => $k['sidik']])->assertStatus(409);
        $this->lakukan('notifikasi.blast', ['id' => 5, 'jumlah' => 1, 'sidik' => $k['sidik']])->assertStatus(409);
        Queue::assertPushed(SendEmailBlastJob::class, 1);
    }

    public function test_ubah_bolak_balik_tanpa_mengirim(): void
    {
        $this->kolomPenerima();
        $id = $this->notif(['target_audience' => '2 Email Spesifik', 'target_emails' => '["a@uji.test","b@uji.test"]']);
        $this->bolakBalik('notifikasi.update', $this->isi(['id' => $id, 'kelompok' => self::SPESIFIK, 'emails' => ['c@uji.test']]), 'notifications', ['id' => $id], ['title' => 'Outlook 3Q26', 'target_audience' => 'c@uji.test', 'target_emails' => '["c@uji.test"]']);
        $this->lakukan('notifikasi.update', $this->isi(['id' => $id, 'judul' => '']))->assertStatus(422);
        $this->lakukan('notifikasi.update', $this->isi(['id' => 1]))->assertStatus(409);
        Queue::assertNothingPushed();
    }

    public function test_hapus(): void
    {
        $ids = [$this->notif(), $this->notif(), $this->notif()];
        $this->lakukan('notifikasi.delete', ['ids' => array_slice($ids, 0, 2)], null, 'kunci-hapus-1')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('notifikasi.delete', ['ids' => array_slice($ids, 0, 2)], null, 'kunci-hapus-1')->assertOk();
        $this->lakukan('notifikasi.delete', ['ids' => []])->assertStatus(422);
        $this->assertSame([$ids[2]], DB::table('notifications')->pluck('id')->all());
    }

    public function test_cari_akun_dan_publikasi(): void
    {
        $this->akun('Budi Uji', 'user');
        $this->baca(['orang' => 'budi'])->assertOk()->assertJsonCount(1, 'rows');
        $this->baca(['orang' => 'b'])->assertJsonCount(0, 'rows');
        $this->artikel(['title' => 'Terbit']);
        $this->artikel(['title' => 'Draft', 'status' => 'draft']);
        $this->berita(['title' => 'Kabar']);
        $this->baca(['publikasi' => 'ARTIKEL'])->assertJsonCount(1, 'rows');
        $this->baca(['publikasi' => 'Alert'])->assertJsonCount(2, 'rows');
    }
}
