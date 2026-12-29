<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningMaterial extends Model
{
    protected $guarded = [];

    public function session() { return $this->belongsTo(ClassSession::class, 'class_session_id'); }
    public function activityClass() { return $this->belongsTo(ActivityClass::class, 'activity_class_id'); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
}
