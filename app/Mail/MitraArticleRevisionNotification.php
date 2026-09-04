<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MitraArticleRevisionNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $articleTitle;
    public string $mitraName;
    public string $rejectionReason;
    public string $editUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $articleTitle,
        string $mitraName,
        string $rejectionReason,
        string $editUrl
    ) {
        $this->articleTitle = $articleTitle;
        $this->mitraName = $mitraName;
        $this->rejectionReason = $rejectionReason;
        $this->editUrl = $editUrl;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Catatan Revisi Artikel] Review Artikel: {$this->articleTitle}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.mitra-article-revision',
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
