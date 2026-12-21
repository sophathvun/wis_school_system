<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportEncounter extends Model
{
    protected $table='student_support_encounters';
    protected $guarded=['id'];
    protected $casts=['met_on'=>'date','incident_on'=>'date','applied_on'=>'date','data'=>'array','version'=>'integer'];
    public function supportCase(){return $this->belongsTo(StudentSupportCase::class,'case_id');}
    public function creator(){return $this->belongsTo(User::class,'created_by');}
    public function reviewer(){return $this->belongsTo(User::class,'reviewed_by');}
}
