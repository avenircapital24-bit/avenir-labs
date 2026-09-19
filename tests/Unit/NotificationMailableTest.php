<?php

namespace Tests\Unit;

use App\Mail\AdminSubscriptionNotification;
use App\Mail\EmailVerifiedSuccessNotification;
use App\Mail\MitraArticleApprovalNotification;
use App\Mail\MitraArticleRevisionNotification;
use App\Mail\MitraResearchApprovalNotification;
use App\Mail\MitraResearchRevisionNotification;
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
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $html);
        $this->assertStringContainsString('Email ini dikirim otomatis ke attan@example.com.', $html);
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
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $html);
        $this->assertStringContainsString('Email ini dikirim otomatis ke attan@example.com.', $html);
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
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $html);
        $this->assertStringContainsString('Email ini dikirim otomatis ke attan@example.com.', $html);
    }

    public function test_subscription_expired_notification_renders_properly(): void
    {
        $mailable = new SubscriptionExpiredNotification(
            'Attan',
            'attan@example.com',
            'Paket Basic Bulanan',
            '18 Oktober 2026',
            'pro_bulan'
        );
        $html = $mailable->render();

        $this->assertEquals('basic', $mailable->tier);
        $this->assertEquals('BASIC', $mailable->tierBadge);
        $this->assertStringContainsString('Avenir Basic (Bulanan) Anda Telah Berakhir', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan', $html);
        $this->assertStringContainsString('18 Oktober 2026', $html);
        $this->assertStringContainsString('Perpanjang Langganan Sekarang', $html);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $html);
        $this->assertStringContainsString('Email ini dikirim otomatis ke attan@example.com.', $html);
    }

    public function test_admin_subscription_notification_renders_properly(): void
    {
        $mailable = new AdminSubscriptionNotification(
            'Attan User',
            'attan@example.com',
            'Avenir Platinum',
            2299000,
            'https://avenirresearch.app/storage/proof.jpg',
            '19 Sep 2026, 14:00 WIB'
        );
        $html = $mailable->render();

        $this->assertStringContainsString('[Verifikasi Pembayaran]', $mailable->envelope()->subject);
        $this->assertStringContainsString('Attan User', $html);
        $this->assertStringContainsString('attan@example.com', $html);
        $this->assertStringContainsString('Avenir Platinum', $html);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $html);
    }

    public function test_mitra_notifications_render_properly(): void
    {
        $articleApproval = new MitraArticleApprovalNotification(
            'Analisis Valuasi BBCA',
            'Mitra John',
            'mitra@example.com',
            'Banking & Financials',
            'Ringkasan singkat valuasi saham BBCA.',
            '19 Sep 2026',
            'https://avenirresearch.app/admin/articles/1'
        );
        $articleHtml = $articleApproval->render();
        $this->assertStringContainsString('Pengajuan Artikel Mitra', $articleHtml);
        $this->assertStringContainsString('Analisis Valuasi BBCA', $articleHtml);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $articleHtml);

        $articleRevision = new MitraArticleRevisionNotification(
            'Analisis Valuasi BBCA',
            'Mitra John',
            'Mohon lengkapi perbandingan PER historis 5 tahun.',
            '1'
        );
        $revHtml = $articleRevision->render();
        $this->assertStringContainsString('Catatan Review Artikel Riset', $revHtml);
        $this->assertStringContainsString('Mohon lengkapi perbandingan PER historis 5 tahun.', $revHtml);
        $this->assertStringContainsString('Research Avenir. Platform Riset & Analisis Pasar Modal Indonesia.', $revHtml);
    }
}
