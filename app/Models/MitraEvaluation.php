<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MitraEvaluation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'published_at' => 'datetime',
        'approved_at' => 'datetime',
        'date_received' => 'datetime',
        'quality_gate_pass' => 'boolean',
        'accuracy_score' => 'decimal:2',
        'analysis_score' => 'decimal:2',
        'originality_score' => 'decimal:2',
        'presentation_score' => 'decimal:2',
        'approved_honor' => 'decimal:2',
    ];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function batch()
    {
        return $this->belongsTo(MitraEvaluationBatch::class, 'batch_id');
    }
}
