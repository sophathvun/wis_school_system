<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportAppointment extends Model
{
    protected $table='student_support_appointments';
    protected $guarded=['id'];
    protected $casts=['starts_at'=>'datetime','ends_at'=>'datetime','reminder_at'=>'datetime','reminded_at'=>'datetime','staff_ids'=>'array','attendees'=>'array','attendance'=>'array','version'=>'integer'];
    public function host(){return $this->belongsTo(User::class,'host_id');}
    public function supportCase(){return $this->belongsTo(StudentSupportCase::class,'case_id');}
}
