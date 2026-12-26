<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChartDrawing extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'symbol',
        'drawings',
        'indicators',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'drawings' => 'array',
            'indicators' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
