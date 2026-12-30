<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class StudentCouncilCertificate extends Model
{
    protected $fillable=['member_id','setting_id','sequence','certificate_number'];
    public function member(){return $this->belongsTo(StudentCouncilMember::class,'member_id');}
}
