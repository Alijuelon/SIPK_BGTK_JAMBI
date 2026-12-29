<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetLine extends Model
{
    protected $guarded = [];

    protected $casts = [
        'ceiling' => 'float',
        'committed' => 'float',
        'realized' => 'float',
        'locked' => 'boolean',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function commitments()
    {
        return $this->hasMany(BudgetCommitment::class);
    }
}
