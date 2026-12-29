<?php

namespace App\Models;

use Database\Factories\TaskDefinitionFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskDefinition extends Model
{
    /** @use HasFactory<TaskDefinitionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'due_at' => 'datetime',
        'grading_due_at' => 'datetime',
        'max_size_kb' => 'integer',
    ];

    /** @return Attribute<array<int, string>, array<int, string>> */
    protected function allowedMimes(): Attribute
    {
        return Attribute::make(
            get: function ($value): array {
                $decoded = $value;
                while (is_string($decoded)) {
                    $json = json_decode($decoded, true);
                    $decoded = $json ?? array_map('trim', explode(',', $decoded));
                }

                return is_array($decoded) ? array_values($decoded) : [];
            },
            set: fn ($value): string => json_encode(is_array($value) ? array_values($value) : []),
        );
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<EvaluationTask, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(EvaluationTask::class, 'task_definition_id');
    }
}
