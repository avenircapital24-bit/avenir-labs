<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UserSubscriptionActiveNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $packageName;
    public string $packageId;
    public string $nominalFormatted;
    public string $startDate;
    public string $endDate;
    public int $durationDays;
    public string $dashboardUrl;
    public string $tier;
    public string $tierBadge;
    public string $highlightText;
    public string $ctaLabel;
    public array $features;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $packageName,
        float|int $nominal,
        string $startDate,
        string $endDate,
        int $durationDays,
        ?string $packageId = null,
        ?string $dashboardUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->packageName = $packageName;
        $this->packageId = $packageId ?: 'pro_bulan';
        $this->nominalFormatted = 'Rp ' . number_format($nominal, 0, ',', '.');
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->durationDays = $durationDays;

        $idLower = strtolower($this->packageId . ' ' . $this->packageName);
        if (str_contains($idLower, 'bundle') || str_contains($idLower, 'all-in-one') || str_contains($idLower, 'pro + plat')) {
            $this->tier = 'bundle';
            $this->tierBadge = 'PRO + PLATINUM';
            $this->highlightText = 'Selamat! Paket All-in-One Pro + Platinum Anda telah aktif. Seluruh fitur riset dan analisis pasar modal kini terbuka penuh.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/watchlist');
            $this->features = [
                'Research Desk & Artikel' => 'Katalog Riset Ekuitas, Macro Insight, & Artikel Analis',
                'Desk Brief & Foreign Flow' => 'Ringkasan harian pasar modal & arus dana asing',
                'Ownership Intelligence & Terminal' => 'Data struktur pemegang saham & visualisasi terminal',
                'Komunitas VIP' => 'Grup diskusi privat WhatsApp Avenir Research',
            ];
        } elseif (str_contains($idLower, 'plat')) {
            $this->tier = 'platinum';
            $this->tierBadge = 'PLATINUM';
            $this->highlightText = 'Selamat! Paket Platinum Anda telah aktif. Anda dapat langsung memantau Desk Brief, Ownership Intelligence, dan Terminal.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/desk-brief');
            $this->features = [
                'Desk Brief Harian' => 'Ringkasan pasar saham, foreign flow, & sentimen IHSG',
                'Ownership Intelligence' => 'Analisa pemegang saham & pergerakan institusi',
                'Avenir Terminal & Watchlist' => 'Terminal pasar modal & pelacakan emiten',
                'Komunitas VIP' => 'Grup diskusi privat WhatsApp Avenir Research',
            ];
        } else {
            $this->tier = 'pro';
            $this->tierBadge = 'PRO';
            $this->highlightText = 'Selamat! Paket Pro Anda telah aktif. Anda dapat langsung mengakses Research Desk, Artikel Analis, dan Market News.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/katalog');
            $this->features = [
                'Research Desk' => 'Akses penuh seluruh Katalog Riset Ekuitas & Valuasi Saham',
                'Artikel Eksklusif & News' => 'Ulasan mendalam analis & kurasi berita pasar modal',
                'Watchlist Saham' => 'Pemantauan emiten pilihan & ringkasan fundamental',
                'Komunitas VIP' => 'Grup diskusi privat WhatsApp Avenir Research',
            ];
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Selamat! Paket {$this->packageName} Anda Telah Aktif - Research Avenir",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.user-subscription-active',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'packageName' => $this->packageName,
                'packageId' => $this->packageId,
                'nominalFormatted' => $this->nominalFormatted,
                'startDate' => $this->startDate,
                'endDate' => $this->endDate,
                'durationDays' => $this->durationDays,
                'dashboardUrl' => $this->dashboardUrl,
                'tier' => $this->tier,
                'tierBadge' => $this->tierBadge,
                'highlightText' => $this->highlightText,
                'ctaLabel' => $this->ctaLabel,
                'features' => $this->features,
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
