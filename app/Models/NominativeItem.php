<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NominativeItem extends Model
{
    protected $table = 'nominative_items';

    protected $guarded = [];

    protected $casts = [
        'components' => 'array',
        'gross_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    /** @return BelongsTo<NominativeList, $this> */
    public function list(): BelongsTo
    {
        return $this->belongsTo(NominativeList::class, 'list_id');
    }
}
