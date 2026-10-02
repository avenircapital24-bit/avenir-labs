<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\Middleware\RateLimited;

class SendEmailBlastJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $recipient;
    public $subjectLine;
    public $htmlBody;
    public $fromAddress;
    public $fromName;

    // Retry settings
    public $tries = 3;
    public $backoff = 60; // Wait 60 seconds before retrying

    /**
     * Create a new job instance.
     */
    public function __construct($recipient, $subjectLine, $htmlBody, $fromAddress, $fromName)
    {
        $this->recipient = $recipient;
        $this->subjectLine = $subjectLine;
        $this->htmlBody = $htmlBody;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
    }

    /**
     * Get the middleware the job should pass through.
     */
    public function middleware()
    {
        // Add a rate limiter if configured (optional advanced feature)
        // return [new RateLimited('brevo-emails')];
        return [];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Mail::html($this->htmlBody, function($msg) {
                $msg->from($this->fromAddress, $this->fromName)
                    ->to($this->recipient)
                    ->subject($this->subjectLine);
            });
            Log::info("Job Email Blast successfully sent to {$this->recipient} - Subject: {$this->subjectLine}");
        } catch (\Exception $e) {
            Log::error("Job Email Blast error for {$this->recipient}: " . $e->getMessage());
            throw $e; // Re-throw so the job is marked as failed and will be retried
        }
    }
}
