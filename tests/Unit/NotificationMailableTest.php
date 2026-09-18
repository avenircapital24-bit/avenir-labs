<?php

namespace Tests\Unit;

use App\Mail\EmailVerifiedSuccessNotification;
use App\Mail\SubscriptionExpiredNotification;
use App\Mail\TrialActivatedNotification;
use App\Mail\TrialExpiredNotification;
use App\Models\User;
use Tests\TestCase;

class NotificationMailableTest extends TestCase
{
    public function test_email_verified_success_notification_renders_properly(): void
    {
        $mailable = new EmailVerifiedSuccessNotification('Attan', 'attan@example.com');
        $html = $mailable->render();

        $this->assertStringContainsString('Akun Research Avenir Anda Telah Aktif', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan', $html);
        $this->assertStringContainsString('Aktivasi Berhasil', $html);
        $this->assertStringContainsString('Eksplorasi Riset', $html);
    }

    public function test_trial_activated_notification_renders_properly(): void
    {
        $mailable = new TrialActivatedNotification(
            'Attan',
            'attan@example.com',
            '18 September 2026',
            '25 September 2026',
            7
        );
        $html = $mailable->render();

        $this->assertStringContainsString('Trial 7 Hari', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan', $html);
        $this->assertStringContainsString('18 September 2026', $html);
        $this->assertStringContainsString('25 September 2026', $html);
        $this->assertStringContainsString('Masa Percobaan Aktif', $html);
    }

    public function test_trial_expired_notification_renders_properly(): void
    {
        $mailable = new TrialExpiredNotification(
            'Attan',
            'attan@example.com',
            '25 September 2026'
        );
        $html = $mailable->render();

        $this->assertStringContainsString('Telah Berakhir', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan', $html);
        $this->assertStringContainsString('25 September 2026', $html);
        $this->assertStringContainsString('Pilih Paket Langganan', $html);
    }

    public function test_subscription_expired_notification_renders_properly(): void
    {
        $mailable = new SubscriptionExpiredNotification(
            'Attan',
            'attan@example.com',
            'Paket Pro Bulanan',
            '18 Oktober 2026',
            'pro_bulan'
        );
        $html = $mailable->render();

        $this->assertStringContainsString('Paket Pro Bulanan Anda Telah Berakhir', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan', $html);
        $this->assertStringContainsString('18 Oktober 2026', $html);
        $this->assertStringContainsString('Perpanjang Langganan Sekarang', $html);
    }
}
