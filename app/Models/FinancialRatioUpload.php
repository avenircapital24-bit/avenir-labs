<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinancialRatioUpload extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'filename',
        'file_path',
        'upload_type',
        'status',
        'total_records',
        'log_message',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
