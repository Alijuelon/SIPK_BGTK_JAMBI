<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveBundle extends Model
{
    protected $table = 'archive_bundles';

    protected $guarded = [];

    protected $casts = [
        'manifest' => 'array',
        'archived_at' => 'datetime',
    ];

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
