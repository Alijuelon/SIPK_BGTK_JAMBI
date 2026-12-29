<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityClass extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return HasMany<ActivityClassMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ActivityClassMember::class);
    }

    /** @return HasMany<ClassSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** @return HasMany<LearningMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class, 'activity_class_id');
    }

    /** @return HasMany<TaskDefinition, $this> */
    public function taskDefinitions(): HasMany
    {
        return $this->hasMany(TaskDefinition::class, 'activity_class_id');
    }
}
