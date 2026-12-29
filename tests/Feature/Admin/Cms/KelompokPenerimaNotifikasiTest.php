<?php

namespace Tests\Feature\Admin\Cms;

use App\Jobs\SendEmailBlastJob;
use Illuminate\Support\Facades\Queue;

/** Emailnya cuma sampai antrean palsu, tidak ada yang keluar */
class KelompokPenerimaNotifikasiTest extends CmsTestCase
{
    private array $email = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $langganan = fn (string $paket, $habis, bool $sub = true) => ['is_subscriber' => $sub, 'subscription_package_id' => $paket, 'subscription_ends_at' => $habis];
        $paket = $this->paket();
        $akun = [
            'aktif' => $this->akun('Aktif', 'subscriber', $langganan($paket, now()->addDays(5))),
            'lewat' => $this->akun('Lewat', 'subscriber', $langganan($paket, now()->subDay())),
            'trial' => $this->akun('Trial', 'user', $langganan('trial', now()->addDays(3))),
            'trial_lewat' => $this->akun('Trial Lewat', 'user', $langganan('trial', now()->subDay())),
            'gratis' => $this->akun('Gratis', 'user'),
            'mitra' => $this->mitra('Mitra Sah'),
            'mitra_belum' => $this->mitra('Mitra Belum', false),
        ];
        $this->email = array_map(fn ($u) => strtolower($u->email), $akun);
    }

    /** Dikirim lewat form notifikasi yang lama */
    private function terkirim(string $kelompok): array
    {
        $this->actingAs($this->admin)->post('/admin/notifications', ['title' => 'Uji', 'category' => 'ARTIKEL', 'target_audience' => $kelompok])->assertSessionHasNoErrors()->assertRedirect();

        return Queue::pushed(SendEmailBlastJob::class)->map(fn ($j) => strtolower($j->recipient))->sort()->values()->all();
    }

    private function milik(string ...$siapa): array
    {
        return collect($siapa)->map(fn ($s) => $this->email[$s])->sort()->values()->all();
    }

    public function test_user_trial_cuma_yang_trialnya_masih_jalan(): void
    {
        $this->assertSame($this->milik('trial'), $this->terkirim('User Trial'));
    }

    public function test_mitra_dan_subscriber_aktif_cuma_kelompok_itu(): void
    {
        $this->assertSame($this->milik('aktif', 'mitra'), $this->terkirim('Mitra & Subscriber Aktif'));
    }

    public function test_semua_user_tetap_semua_akun(): void
    {
        $this->assertCount(count($this->email) + 2, $this->terkirim('Semua User')); // ditambah admin dan tim uji
    }

    public function test_jumlah_di_layar_sama_dengan_yang_dikirim(): void
    {
        $kirim = fn (string $kelompok, int $n) => $this->lakukan('notifikasi.create', ['judul' => 'Uji', 'kat' => 'ARTIKEL', 'kelompok' => $kelompok, 'emails' => [], 'tgl' => now()->toDateString(), 'pukul' => '09:00', 'jumlah' => $n]);
        $sudah = 0;
        foreach (['User Trial' => 1, 'Mitra & Subscriber Aktif' => 2] as $kelompok => $harap) {
            $n = $this->actingAs($this->admin)->getJson('/admin/cms/menu/notifikasi?'.http_build_query(['hitung' => $kelompok]))->assertOk()->json('n');
            $this->assertSame($harap, $n, $kelompok);
            $kirim($kelompok, $n)->assertOk()->assertJson(['jumlah' => $n]);
            Queue::assertPushed(SendEmailBlastJob::class, $sudah += $n);
        }
    }
}
