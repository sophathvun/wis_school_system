<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiExamCommittee extends Model
{
    protected $guarded=['id'];
    protected $casts=['content'=>'array','snapshot'=>'array','approved_at'=>'datetime','issued_at'=>'datetime','revision'=>'integer','version'=>'integer'];
    public function center(){return $this->belongsTo(WmiExamCenter::class,'wmi_exam_center_id');}
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
}
