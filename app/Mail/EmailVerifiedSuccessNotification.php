<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailVerifiedSuccessNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $dashboardUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        ?string $dashboardUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->dashboardUrl = $dashboardUrl ?: url('/');
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Akun Research Avenir Anda Telah Aktif',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.email-verified-success',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'dashboardUrl' => $this->dashboardUrl,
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
