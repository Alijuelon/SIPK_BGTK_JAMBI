<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TteDocument extends Model
{
    protected $table = 'tte_documents';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'draft_values' => 'array',
        'submitted_at' => 'datetime',
        'locked_at' => 'datetime',
        'signed_at' => 'datetime',
        'revoked_at' => 'datetime',
        'rendered_at' => 'datetime',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reissueOf()
    {
        return $this->belongsTo(self::class, 'reissue_of_id');
    }
}
