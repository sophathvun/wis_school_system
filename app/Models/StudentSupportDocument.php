<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportDocument extends Model
{
    protected $table='student_support_documents';
    protected $guarded=['id'];
    protected $casts=[];
    public function supportCase(){return $this->belongsTo(StudentSupportCase::class,'case_id');}
}
