<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WmiPolicyDocument extends Model
{
    protected $guarded=['id'];
    protected $casts=['content'=>'array','revision'=>'integer','version'=>'integer','approved_at'=>'datetime'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
    public function center(){return $this->belongsTo(WmiExamCenter::class,'wmi_exam_center_id');}
}
