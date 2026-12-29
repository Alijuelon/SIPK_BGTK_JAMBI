<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AssessmentSetting extends Model { protected $guarded=[]; protected $casts=['opens_at'=>'datetime','closes_at'=>'datetime','show_explanations'=>'boolean','auto_submit'=>'boolean']; public function assessment(){return $this->belongsTo(Assessment::class);} }
