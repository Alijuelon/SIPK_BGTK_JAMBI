<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluationAnswer extends Model
{
    protected $guarded = [];

    protected $casts = [
        'score' => 'float',
    ];

    /** @return BelongsTo<AssessmentQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'question_id');
    }

    /** @return BelongsTo<EvaluationTask, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(EvaluationTask::class, 'evaluation_id');
    }
}
