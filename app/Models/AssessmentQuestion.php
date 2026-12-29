<?php

namespace App\Models;

use Database\Factories\AssessmentQuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentQuestion extends Model
{
    /** @use HasFactory<AssessmentQuestionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['answer_key'];

    protected $casts = [
        'options' => 'array',
        'locked_at' => 'datetime',
        'allow_multiple' => 'boolean',
        'weight' => 'float',
    ];

    /** @return HasMany<QuestionOption, $this> */
    public function optionsList(): HasMany
    {
        return $this->hasMany(QuestionOption::class, 'question_id')->orderBy('position');
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function isLocked(): bool
    {
        if ($this->locked_at !== null) {
            return true;
        }

        return EvaluationAnswer::where('question_id', $this->id)->exists()
            || SurveyResponse::where('question_id', $this->id)->exists();
    }
}
