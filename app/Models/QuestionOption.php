<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class QuestionOption extends Model { protected $guarded=[]; protected $hidden=['is_correct','explanation']; protected $casts=['is_correct'=>'boolean']; public function question(){return $this->belongsTo(AssessmentQuestion::class,'question_id');} }
