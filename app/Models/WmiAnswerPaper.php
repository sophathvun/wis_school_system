<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WmiAnswerPaper extends Model {
    protected $guarded=['id'];
    protected $casts=['choices'=>'array','draft_answers'=>'array','draft_points'=>'array','version'=>'integer','question_count'=>'integer'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
    public function latestKey(){return $this->hasOne(WmiAnswerKey::class,'paper_id')->latestOfMany();}
    public function sheets(){return $this->hasMany(WmiAnswerSheet::class,'paper_id');}
    public function scans(){return $this->hasManyThrough(WmiAnswerScan::class,WmiAnswerSheet::class,'paper_id','sheet_id');}
}
