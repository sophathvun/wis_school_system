<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class GepGraduation extends Model
{
    protected $table='tb_gep_graduation';
    protected $guarded=['id'];
    protected $casts=['snapshot'=>'array','confirmed_enrollment'=>'array','graduation_date'=>'date:Y-m-d','confirmed_at'=>'datetime','cancelled_at'=>'datetime','version'=>'integer'];
    protected $hidden=['qr_token'];
    protected static function booted(): void
    {
        static::saving(function(self $record){
            if(filled($record->certificate_number)&&blank($record->qr_token))$record->qr_token=\Illuminate\Support\Str::random(40);
        });
    }
    public function student(){return $this->belongsTo(GepStudent::class,'gep_student_id');}
    public function appliedBy(){return $this->belongsTo(User::class,'applied_by');}
    public function cancelledBy(){return $this->belongsTo(User::class,'cancelled_by');}
}
