<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportCase extends Model
{
    protected $table='student_support_cases';
    protected $guarded=['id'];
    protected $casts=['occurred_on'=>'date','review_on'=>'date','closed_at'=>'datetime','version'=>'integer','referral_data'=>'array'];
    public function assignee(){return $this->belongsTo(User::class,'assigned_to');}
    public function creator(){return $this->belongsTo(User::class,'created_by');}
    public function notes(){return $this->hasMany(StudentSupportNote::class,'case_id');}
    public function actions(){return $this->hasMany(StudentSupportAction::class,'case_id');}
    public function documents(){return $this->hasMany(StudentSupportDocument::class,'case_id');}
}
