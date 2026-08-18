<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminSubscriptionNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $packageName;
    public string $nominalFormatted;
    public string $buktiUrl;
    public string $submittedAt;
    public string $verifyUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $packageName,
        float|int $nominal,
        string $buktiUrl,
        string $submittedAt,
        ?string $verifyUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->packageName = $packageName;
        $this->nominalFormatted = 'Rp ' . number_format($nominal, 0, ',', '.');
        $this->buktiUrl = $buktiUrl;
        $this->submittedAt = $submittedAt;
        $this->verifyUrl = $verifyUrl ?: url('/admin/payments');
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Verifikasi Pembayaran] Langganan Baru: {$this->userNama} - {$this->packageName}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-subscription-notification',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'packageName' => $this->packageName,
                'nominalFormatted' => $this->nominalFormatted,
                'buktiUrl' => $this->buktiUrl,
                'submittedAt' => $this->submittedAt,
                'verifyUrl' => $this->verifyUrl,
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
