<?php

namespace App\Models;

use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    protected $table = 'activities';

    protected $guarded = [];

    protected $casts = [
        'required_documents' => 'array',
        'targets' => 'array',
        'requirements' => 'array',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'rtl_due_date' => 'date',
        'registration_opens_at' => 'date',
        'registration_closes_at' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'returned_at' => 'datetime',
        'budget_validated_at' => 'datetime',
        'participants_locked_at' => 'datetime',
        'graduation_finalized_at' => 'datetime',
        'graduation_unlocked_at' => 'datetime',
        'forwarded_to_finance_at' => 'datetime',
        'completed_at' => 'datetime',
        'archived_at' => 'datetime',
        'claim_opens_at' => 'datetime',
        'claim_closes_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ActivityCommittee, $this> */
    public function committees(): HasMany
    {
        return $this->hasMany(ActivityCommittee::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasMany<ActivityClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(ActivityClass::class);
    }

    /** @return HasMany<ClassSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** @return HasMany<Assessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    /** @return HasMany<TaskDefinition, $this> */
    public function taskDefinitions(): HasMany
    {
        return $this->hasMany(TaskDefinition::class);
    }

    /** @return HasOne<ActivityScoreSetting, $this> */
    public function scoreSetting(): HasOne
    {
        return $this->hasOne(ActivityScoreSetting::class);
    }

    /** @return HasMany<GraduationResult, $this> */
    public function graduationResults(): HasMany
    {
        return $this->hasMany(GraduationResult::class);
    }

    /** @return HasMany<TteDocument, $this> */
    public function tteDocuments(): HasMany
    {
        return $this->hasMany(TteDocument::class);
    }
}
