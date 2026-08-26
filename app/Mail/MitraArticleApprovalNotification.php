<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MitraArticleApprovalNotification extends Mailable
{
    use Queueable, SerializesModels;

    public string $articleTitle;
    public string $mitraName;
    public string $mitraEmail;
    public string $category;
    public string $excerpt;
    public string $submittedAt;
    public string $reviewUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $articleTitle,
        string $mitraName,
        string $mitraEmail,
        string $category,
        string $excerpt,
        string $submittedAt,
        string $reviewUrl
    ) {
        $this->articleTitle = $articleTitle;
        $this->mitraName = $mitraName;
        $this->mitraEmail = $mitraEmail;
        $this->category = $category;
        $this->excerpt = $excerpt;
        $this->submittedAt = $submittedAt;
        $this->reviewUrl = $reviewUrl;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Approval Artikel] Pengajuan Artikel Baru oleh Mitra: {$this->mitraName}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.mitra-article-approval',
            with: [
                'articleTitle' => $this->articleTitle,
                'mitraName' => $this->mitraName,
                'mitraEmail' => $this->mitraEmail,
                'category' => $this->category,
                'excerpt' => $this->excerpt,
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
