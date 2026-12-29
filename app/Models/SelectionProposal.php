<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SelectionProposal extends Model
{
    protected $guarded = [];

    protected $casts = [
        'estimated_total' => 'float',
        'committed_total' => 'float',
        'estimate_snapshot' => 'array',
        'finance_checked_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(SelectionItem::class, 'proposal_id');
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function commitments()
    {
        return $this->hasMany(BudgetCommitment::class, 'selection_proposal_id');
    }
}
