<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionExpiredNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $packageName;
    public string $packageId;
    public string $expiredDate;
    public string $subscriptionUrl;
    public string $tier;
    public string $tierBadge;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $packageName,
        string $expiredDate,
        ?string $packageId = null,
        ?string $subscriptionUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->packageName = $packageName;
        $this->packageId = $packageId ?: 'pro_bulan';
        $this->expiredDate = $expiredDate;
        $this->subscriptionUrl = $subscriptionUrl ?: url('/langganan');

        $idLower = strtolower($this->packageId . ' ' . $packageName);
        if (str_contains($idLower, 'bundle') || str_contains($idLower, 'all-in-one') || str_contains($idLower, 'pro + plat') || str_contains($idLower, 'permanent') || (str_contains($idLower, 'platinum') && !str_starts_with(strtolower($this->packageId), 'plat_'))) {
            $this->tier = 'platinum';
            $this->tierBadge = 'PLATINUM';
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Platinum (Tahunan)' : 'Avenir Platinum (Bulanan)';
        } elseif (str_contains($idLower, 'plat')) {
            $this->tier = 'pro';
            $this->tierBadge = 'PRO';
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Pro (Tahunan)' : 'Avenir Pro (Bulanan)';
        } else {
            $this->tier = 'basic';
            $this->tierBadge = 'BASIC';
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($this->packageId, '_tahun');
            $this->packageName = $isYearly ? 'Avenir Basic (Tahunan)' : 'Avenir Basic (Bulanan)';
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Masa Langganan {$this->packageName} Anda Telah Berakhir - Research Avenir",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.subscription-expired',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'packageName' => $this->packageName,
                'packageId' => $this->packageId,
                'expiredDate' => $this->expiredDate,
                'subscriptionUrl' => $this->subscriptionUrl,
                'tier' => $this->tier,
                'tierBadge' => $this->tierBadge,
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
