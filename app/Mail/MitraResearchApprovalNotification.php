<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MitraResearchApprovalNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $researchTitle;
    public string $mitraName;
    public string $mitraEmail;
    public string $ticker;
    public string $recommendation;
    public string $submittedAt;
    public string $reviewUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $researchTitle,
        string $mitraName,
        string $mitraEmail,
        string $ticker,
        string $recommendation,
        string $submittedAt,
        string $reviewUrl
    ) {
        $this->researchTitle = $researchTitle;
        $this->mitraName = $mitraName;
        $this->mitraEmail = $mitraEmail;
        $this->ticker = $ticker;
        $this->recommendation = $recommendation;
        $this->submittedAt = $submittedAt;
        $this->reviewUrl = $reviewUrl;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Approval Riset] Pengajuan Katalog Riset Baru oleh Mitra: {$this->mitraName}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.mitra-research-approval',
            with: [
                'researchTitle' => $this->researchTitle,
                'mitraName' => $this->mitraName,
                'mitraEmail' => $this->mitraEmail,
                'ticker' => $this->ticker,
                'recommendation' => $this->recommendation,
                'submittedAt' => $this->submittedAt,
                'reviewUrl' => $this->reviewUrl,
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
