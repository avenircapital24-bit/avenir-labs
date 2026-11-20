<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TrialActivatedNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $userNama;
    public string $userEmail;
    public string $startDate;
    public string $endDate;
    public int $durationDays;
    public string $dashboardUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $userNama,
        string $userEmail,
        string $startDate,
        string $endDate,
        int $durationDays = 7,
        ?string $dashboardUrl = null
    ) {
        $this->userNama = $userNama;
        $this->userEmail = $userEmail;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->durationDays = $durationDays;
        $this->dashboardUrl = $dashboardUrl ?: url('/katalog');
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Masa Percobaan (Trial 7 Hari) Anda Telah Aktif - Research Avenir',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.trial-activated',
            with: [
                'userNama' => $this->userNama,
                'userEmail' => $this->userEmail,
                'startDate' => $this->startDate,
                'endDate' => $this->endDate,
                'durationDays' => $this->durationDays,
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
