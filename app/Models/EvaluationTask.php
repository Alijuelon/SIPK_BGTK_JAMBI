<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationTask extends Model
{
    protected $table = 'evaluations_and_tasks';

    protected $guarded = [];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'expires_at' => 'datetime',
        'server_started_at' => 'datetime',
        'server_submitted_at' => 'datetime',
        'graded_at' => 'datetime',
        'finalized_at' => 'datetime',
        'revision_requested_at' => 'datetime',
        'revision_due_at' => 'datetime',
        'auto_submitted' => 'boolean',
        'is_late' => 'boolean',
        'revision_count' => 'integer',
        'score' => 'float',
    ];

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRtl(Builder $query): Builder
    {
        return $query->where('task_type', 'rtl');
    }

    /** @return HasMany<RtlAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(RtlAttachment::class, 'evaluation_id');
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return BelongsTo<ActivityClass, $this> */
    public function activityClass(): BelongsTo
    {
        return $this->belongsTo(ActivityClass::class, 'activity_class_id');
    }

    /** @return HasMany<EvaluationAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(EvaluationAnswer::class, 'evaluation_id');
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /** @return BelongsTo<TaskDefinition, $this> */
    public function taskDefinition(): BelongsTo
    {
        return $this->belongsTo(TaskDefinition::class);
    }

    /** @return BelongsTo<ClassSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
