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

        $idLower = strtolower($this->packageId . ' ' . $packageName);
        if (str_contains($idLower, 'bundle') || str_contains($idLower, 'all-in-one') || str_contains($idLower, 'pro + plat') || str_contains($idLower, 'permanent') || (str_contains($idLower, 'platinum') && !str_starts_with(strtolower($this->packageId), 'plat_'))) {
            $this->tier = 'platinum';
            $this->tierBadge = 'PLATINUM';
            $isYearly = str_contains($idLower, 'tahun') || $durationDays >= 300 || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Platinum (Tahunan)' : 'Avenir Platinum (Bulanan)';
            $this->highlightText = 'Selamat! Paket Platinum Anda telah aktif. Seluruh fitur riset, desk brief, terminal, dan webinar eksklusif kini terbuka penuh.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/watchlist');
            $this->features = [
                'Akses Basic & Pro' => 'Katalog Riset Ekuitas, Artikel Premium, Market News, Desk Brief, Ownership Intelligence, Terminal & Technical Labs',
                'WhatsApp Group Premium' => 'Grup diskusi privat eksklusif bersama analis & member VIP',
                'Monthly Exclusive Webinar' => 'Sesi webinar interaktif bulanan khusus member Platinum',
            ];
        } elseif (str_contains($idLower, 'plat')) {
            $this->tier = 'pro';
            $this->tierBadge = 'PRO';
            $isYearly = str_contains($idLower, 'tahun') || $durationDays >= 300 || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Pro (Tahunan)' : 'Avenir Pro (Bulanan)';
            $this->highlightText = 'Selamat! Paket Pro Anda telah aktif. Anda dapat langsung memantau Desk Brief, Ownership Intelligence, Avenir Terminal, dan Technical Labs.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/desk-brief');
            $this->features = [
                'Desk Brief' => 'Ringkasan harian pasar modal & analisis arus dana asing (foreign flow)',
                'Ownership Intelligence' => 'Data struktur pemegang saham & pergerakan institusi',
                'Avenir Terminal' => 'Visualisasi data & terminal interaktif pasar modal',
                'Technical Labs' => 'Screener harian & sinyal teknikal/fundamental',
            ];
        } else {
            $this->tier = 'basic';
            $this->tierBadge = 'BASIC';
            $isYearly = str_contains($idLower, 'tahun') || $durationDays >= 300 || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Basic (Tahunan)' : 'Avenir Basic (Bulanan)';
            $this->highlightText = 'Selamat! Paket Basic Anda telah aktif. Anda dapat langsung mengakses Research Desk, Artikel Premium, dan Market News Premium.';
            $this->ctaLabel = 'Mulai Akses Riset Sekarang';
            $this->dashboardUrl = $dashboardUrl ?: url('/katalog');
            $this->features = [
                'Research Desk' => 'Akses penuh seluruh Katalog Riset Ekuitas & Valuasi Saham',
                'Artikel Premium' => 'Edukasi & ulasan strategi pasar modal mendalam',
                'Market News Premium' => 'Kurasi berita pasar modal & sentimen emiten terkini',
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
