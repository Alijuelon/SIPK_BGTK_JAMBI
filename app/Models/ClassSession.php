<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    protected $guarded = [];

    protected $hidden = ['qr_secret_encrypted'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'qr_secret_encrypted' => 'encrypted',
    ];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return HasMany<ClassSessionParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ClassSessionParticipant::class);
    }

    /** @return HasMany<AttendanceRecord, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** @return BelongsTo<ActivityClass, $this> */
    public function activityClass(): BelongsTo
    {
        return $this->belongsTo(ActivityClass::class, 'activity_class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function facilitator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'facilitator_id');
    }

    /** @return HasMany<LearningMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class);
    }

    public function hasAttendance(): bool
    {
        return $this->attendances()->exists()
            || $this->participants()->whereNotNull('checked_in_at')->exists();
    }
}
