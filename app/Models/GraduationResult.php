<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GraduationResult extends Model
{
    protected $guarded = [];

    protected $casts = [
        'attendance_pct' => 'float',
        'pre_test_score' => 'float',
        'post_test_score' => 'float',
        'task_average' => 'float',
        'pre_test_weight' => 'float',
        'post_test_weight' => 'float',
        'task_weight' => 'float',
        'final_score' => 'float',
        'min_attendance_snapshot' => 'float',
        'passing_score_snapshot' => 'float',
        'recommendation_reasons' => 'array',
        'calculation_snapshot' => 'array',
        'is_override' => 'boolean',
        'locked' => 'boolean',
        'decided_at' => 'datetime',
        'finalized_at' => 'datetime',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function finalizer()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
