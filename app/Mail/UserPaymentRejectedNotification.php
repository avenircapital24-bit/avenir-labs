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

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $packageName,
        float|int $nominal,
        string $submittedAt,
        ?string $resubmitUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->packageName = $packageName;
        $this->nominalFormatted = 'Rp ' . number_format($nominal, 0, ',', '.');
        $this->submittedAt = $submittedAt;
        $this->resubmitUrl = $resubmitUrl ?: url('/langganan');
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
