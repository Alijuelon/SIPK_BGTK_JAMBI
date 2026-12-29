<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NominativeList extends Model
{
    protected $table = 'nominative_lists';

    protected $guarded = [];

    protected $casts = [
        'warnings' => 'array',
        'calculation_snapshot' => 'array',
        'total_gross' => 'decimal:2',
        'total_tax' => 'decimal:2',
        'total_net' => 'decimal:2',
        'verified_at' => 'datetime',
        'paid_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return HasMany<NominativeItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(NominativeItem::class, 'list_id');
    }
}
