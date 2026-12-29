<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetCommitment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'float',
        'calculation_breakdown' => 'array',
        'committed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function budgetLine()
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function selectionProposal()
    {
        return $this->belongsTo(SelectionProposal::class);
    }
}
