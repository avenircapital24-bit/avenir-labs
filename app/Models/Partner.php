<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Partner extends Model
{
    protected $fillable = [
        'user_id',
        'certification',
        'certification_pdf',
        'specializations',
        'portfolio_link',
        'portfolio_pdf',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'is_verified',
    ];

    /** Data rekening hanya untuk pemiliknya dan admin. Halaman yang membutuhkannya memanggil makeVisible(). */
    public const BANK_FIELDS = ['bank_name', 'bank_account_number', 'bank_account_name'];

    protected $hidden = self::BANK_FIELDS;

    protected $casts = [
        'specializations' => 'array',
        'is_verified' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function evaluations()
    {
        return $this->hasMany(MitraEvaluation::class);
    }

    public function evaluationBatches()
    {
        return $this->hasMany(MitraEvaluationBatch::class);
    }
}
