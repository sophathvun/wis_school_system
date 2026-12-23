<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiInvigilatorAssignment extends Model
{
    protected $guarded=['id'];
    public function person(){return $this->belongsTo(WmiInvigilator::class,'invigilator_id');}
    public function substitute(){return $this->belongsTo(WmiInvigilator::class,'substitute_id');}
    public function center(){return $this->belongsTo(WmiExamCenter::class,'wmi_exam_center_id');}
    public function effectivePerson(): ?WmiInvigilator{return $this->attendance==='absent'?$this->substitute:$this->person;}
}
