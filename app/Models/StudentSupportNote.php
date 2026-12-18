<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudentSupportNote extends Model
{
    protected $table='student_support_notes';
    protected $guarded=['id'];
    protected $casts=['body'=>'encrypted'];
    public function author(){return $this->belongsTo(User::class,'created_by');}
}
