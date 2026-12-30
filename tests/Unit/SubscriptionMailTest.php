<?php

namespace Tests\Unit;

use App\Mail\UserPaymentRejectedNotification;
use App\Mail\UserSubscriptionActiveNotification;
use Tests\TestCase;

class SubscriptionMailTest extends TestCase
{
    public function test_user_subscription_active_mail_basic_tier_from_pro_id(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Basic (Tahunan)',
            nominal: 999000,
            startDate: '18 Sep 2026',
            endDate: '18 Sep 2027',
            durationDays: 365,
            packageId: 'pro_tahun'
        );

        $this->assertEquals(
            'Selamat! Paket Avenir Basic (Tahunan) Anda Telah Aktif - Research Avenir',
            $mail->envelope()->subject
        );

        $this->assertEquals('basic', $mail->tier);
        $this->assertEquals('BASIC', $mail->tierBadge);

        $rendered = $mail->render();
        $this->assertStringContainsString('Hasan Developer', $rendered);
        $this->assertStringContainsString('Avenir Basic (Tahunan)', $rendered);
        $this->assertStringContainsString('PAKET BASIC AKTIF', $rendered);
        $this->assertStringContainsString('Research Desk', $rendered);
        $this->assertStringContainsString('Artikel Premium', $rendered);
        $this->assertStringContainsString('Market News Premium', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('alt="Research Avenir"', $rendered);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $rendered);
        $this->assertStringContainsString('Email ini dikirim otomatis ke hasan@example.com.', $rendered);
    }

    public function test_user_subscription_active_mail_normalizes_legacy_pro_name_to_basic_monthly(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Muhammad Adnan',
            userEmail: 'adnan@example.com',
            packageName: 'Avenir Pro (Bulanan)', // legacy or un-normalized name passed
            nominal: 99000,
            startDate: '19 Sep 2026',
            endDate: '19 Okt 2026',
            durationDays: 30,
            packageId: 'pro_bulan'
        );

        $this->assertEquals('basic', $mail->tier);
        $this->assertEquals('BASIC', $mail->tierBadge);
        $this->assertEquals('Avenir Basic (Bulanan)', $mail->packageName);

        $rendered = $mail->render();
        $this->assertStringContainsString('Paket', $rendered);
        $this->assertStringContainsString('Avenir Basic (Bulanan)', $rendered);
        $this->assertStringNotContainsString('Avenir Pro (Bulanan)', $rendered);
        $this->assertStringContainsString('PAKET BASIC AKTIF', $rendered);
    }

    public function test_user_subscription_active_mail_pro_tier_from_plat_id(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Pro (Bulanan)',
            nominal: 199000,
            startDate: '18 Sep 2026',
            endDate: '18 Okt 2026',
            durationDays: 30,
            packageId: 'plat_bulan'
        );

        $this->assertEquals('pro', $mail->tier);
        $this->assertEquals('PRO', $mail->tierBadge);

        $rendered = $mail->render();
        $this->assertStringContainsString('PAKET PRO AKTIF', $rendered);
        $this->assertStringContainsString('Desk Brief', $rendered);
        $this->assertStringContainsString('Ownership Intelligence', $rendered);
        $this->assertStringContainsString('Avenir Terminal', $rendered);
        $this->assertStringContainsString('Technical Labs', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('alt="Research Avenir"', $rendered);
        $this->assertStringContainsString('Email ini dikirim otomatis ke hasan@example.com.', $rendered);
    }

    public function test_user_subscription_active_mail_platinum_tier_from_bundle_id(): void
    {
        $mail = new UserSubscriptionActiveNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Platinum (Tahunan)',
            nominal: 2299000,
            startDate: '18 Sep 2026',
            endDate: '18 Sep 2027',
            durationDays: 365,
            packageId: 'bundle_tahun'
        );

        $this->assertEquals('platinum', $mail->tier);
        $this->assertEquals('PLATINUM', $mail->tierBadge);

        $rendered = $mail->render();
        $this->assertStringContainsString('PAKET PLATINUM AKTIF', $rendered);
        $this->assertStringContainsString('Akses Basic &amp; Pro', $rendered);
        $this->assertStringContainsString('WhatsApp Group Premium', $rendered);
        $this->assertStringContainsString('Monthly Exclusive Webinar', $rendered);
        $this->assertStringContainsString('Mulai Akses Riset Sekarang', $rendered);
        $this->assertStringContainsString('alt="Research Avenir"', $rendered);
        $this->assertStringContainsString('Email ini dikirim otomatis ke hasan@example.com.', $rendered);
    }

    public function test_user_payment_rejected_mail_envelope_and_content(): void
    {
        $mail = new UserPaymentRejectedNotification(
            userNama: 'Hasan Developer',
            userEmail: 'hasan@example.com',
            packageName: 'Avenir Pro (Bulanan)',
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
        $this->assertStringContainsString('Avenir Pro (Bulanan)', $rendered);
        $this->assertStringContainsString('Rp 199.000', $rendered);
        $this->assertStringContainsString('18 Sep 2026, 15:00 WIB', $rendered);
        $this->assertStringContainsString('Kirim Ulang Bukti Pembayaran', $rendered);
        $this->assertStringContainsString('alt="Research Avenir"', $rendered);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $rendered);
        $this->assertStringContainsString('Email ini dikirim otomatis ke hasan@example.com.', $rendered);
    }
}
