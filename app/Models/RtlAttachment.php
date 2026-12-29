<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RtlAttachment extends Model
{
    protected $table = 'rtl_attachments';

    protected $guarded = [];

    protected $casts = [
        'size' => 'integer',
    ];

    /** @return BelongsTo<EvaluationTask, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(EvaluationTask::class, 'evaluation_id');
    }
}
