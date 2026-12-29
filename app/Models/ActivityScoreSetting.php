<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityScoreSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'pre_test_weight' => 'float',
        'post_test_weight' => 'float',
        'task_weight' => 'float',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }
}
