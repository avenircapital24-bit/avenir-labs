<?php

namespace Tests\Unit;

use App\Mail\UserPaymentRejectedNotification;
use App\Mail\UserSubscriptionActiveNotification;
use Tests\TestCase;

class SubscriptionMailTest extends TestCase
{
    public function test_user_subscription_active_mail_pro_tier(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Pro (Tahunan)',
            nominal: 999000,
            startDate: '18 Sep 2026',
            endDate: '18 Sep 2027',
            durationDays: 365,
            packageId: 'pro_tahun'
        );

        $this->assertEquals(
            'Selamat! Paket Avenir Pro (Tahunan) Anda Telah Aktif - Research Avenir',
            $mail->envelope()->subject
        );

        $this->assertEquals('pro', $mail->tier);

        $rendered = $mail->render();
        $this->assertStringContainsString('Hasan Developer', $rendered);
        $this->assertStringContainsString('Avenir Pro (Tahunan)', $rendered);
        $this->assertStringContainsString('PAKET PRO AKTIF', $rendered);
        $this->assertStringContainsString('Research Desk', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('images/logo.png', $rendered);
    }

    public function test_user_subscription_active_mail_platinum_tier(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Platinum (Bulanan)',
            nominal: 199000,
            startDate: '18 Sep 2026',
            endDate: '18 Okt 2026',
            durationDays: 30,
            packageId: 'plat_bulan'
        );

        $this->assertEquals('platinum', $mail->tier);

        $rendered = $mail->render();
        $this->assertStringContainsString('PAKET PLATINUM AKTIF', $rendered);
        $this->assertStringContainsString('Desk Brief Harian', $rendered);
        $this->assertStringContainsString('Ownership Intelligence', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('images/logo.png', $rendered);
    }

    public function test_user_subscription_active_mail_bundle_tier(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Pro + Platinum (Tahunan)',
            nominal: 2299000,
            startDate: '18 Sep 2026',
            endDate: '18 Sep 2027',
            durationDays: 365,
            packageId: 'bundle_tahun'
        );

        $this->assertEquals('bundle', $mail->tier);

        $rendered = $mail->render();
        $this->assertStringContainsString('PAKET PRO + PLATINUM AKTIF', $rendered);
        $this->assertStringContainsString('Research Desk &amp; Artikel', $rendered);
        $this->assertStringContainsString('Desk Brief &amp; Foreign Flow', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('images/logo.png', $rendered);
    }

    public function test_user_payment_rejected_mail_envelope_and_content(): void
    {
        $mail = new UserPaymentRejectedNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Platinum (Bulanan)',
            nominal: 199000,
            submittedAt: '18 Sep 2026, 15:00 WIB',
            resubmitUrl: 'https://avenirresearch.app/langganan'
        );

        $this->assertEquals(
            'Pemberitahuan: Verifikasi Pembayaran Langganan Belum Berhasil - Research Avenir',
            $mail->envelope()->subject
        );

        $rendered = $mail->render();
        $this->assertStringContainsString('Hasan Developer', $rendered);
        $this->assertStringContainsString('Avenir Platinum (Bulanan)', $rendered);
        $this->assertStringContainsString('Rp 199.000', $rendered);
        $this->assertStringContainsString('18 Sep 2026, 15:00 WIB', $rendered);
        $this->assertStringContainsString('Kirim Ulang Bukti Pembayaran', $rendered);
        $this->assertStringContainsString('images/logo.png', $rendered);
    }
}
