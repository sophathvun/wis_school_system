<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportAction extends Model
{
    protected $table='student_support_actions';
    protected $guarded=['id'];
    protected $casts=['due_on'=>'date','approved_at'=>'datetime','version'=>'integer'];
    public function owner(){return $this->belongsTo(User::class,'owner_id');}
    public function supportCase(){return $this->belongsTo(StudentSupportCase::class,'case_id');}
}
