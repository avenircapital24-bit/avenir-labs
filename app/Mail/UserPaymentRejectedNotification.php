<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UserPaymentRejectedNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $packageName;
    public string $nominalFormatted;
    public string $submittedAt;
    public string $resubmitUrl;

    public ?string $packageId;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $packageName,
        float|int $nominal,
        string $submittedAt,
        ?string $resubmitUrl = null,
        ?string $packageId = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->packageId = $packageId;
        $this->nominalFormatted = 'Rp ' . number_format($nominal, 0, ',', '.');
        $this->submittedAt = $submittedAt;
        $this->resubmitUrl = $resubmitUrl ?: url('/langganan');

        $idLower = strtolower(($packageId ?: '') . ' ' . $packageName);
        if (str_contains($idLower, 'bundle') || str_contains($idLower, 'all-in-one') || str_contains($idLower, 'pro + plat') || str_contains($idLower, 'permanent') || (str_contains($idLower, 'platinum') && !str_starts_with(strtolower($packageId ?: ''), 'plat_'))) {
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($packageId ?: '', '_tahun');
            $this->packageName = $isYearly ? 'Avenir Platinum (Tahunan)' : 'Avenir Platinum (Bulanan)';
        } elseif (str_contains($idLower, 'plat')) {
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($packageId ?: '', '_tahun');
            $this->packageName = $isYearly ? 'Avenir Pro (Tahunan)' : 'Avenir Pro (Bulanan)';
        } elseif (str_contains($idLower, 'pro_') || str_contains($idLower, 'basic') || $packageId === 'pro_bulan' || $packageId === 'pro_tahun') {
            $isYearly = str_contains($idLower, 'tahun') || str_ends_with($packageId ?: '', '_tahun');
            $this->packageName = $isYearly ? 'Avenir Basic (Tahunan)' : 'Avenir Basic (Bulanan)';
        } else {
            $this->packageName = $packageName;
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pemberitahuan: Verifikasi Pembayaran Langganan Belum Berhasil - Research Avenir",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.user-payment-rejected',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'packageName' => $this->packageName,
                'nominalFormatted' => $this->nominalFormatted,
                'submittedAt' => $this->submittedAt,
                'resubmitUrl' => $this->resubmitUrl,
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
