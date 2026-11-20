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
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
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
