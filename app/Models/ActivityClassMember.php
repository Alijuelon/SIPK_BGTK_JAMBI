<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityClassMember extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<ActivityClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(ActivityClass::class, 'activity_class_id');
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
