<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailBlastRecipient extends Model
{
    use HasFactory;

    protected $fillable = [
        'email_blast_id',
        'user_id',
        'email',
        'name',
        'status',
        'brevo_message_id',
        'error_message',
        'sent_at',
        'delivered_at',
        'opened_at',
        'proxy_opened_at',
        'clicked_at',
        'soft_bounced_at',
        'hard_bounced_at',
        'unsubscribed_at',
        'spam_reported_at',
        'open_count',
        'click_count',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'opened_at' => 'datetime',
            'proxy_opened_at' => 'datetime',
            'clicked_at' => 'datetime',
            'soft_bounced_at' => 'datetime',
            'hard_bounced_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'spam_reported_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function emailBlast(): BelongsTo
    {
        return $this->belongsTo(EmailBlast::class, 'email_blast_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
