<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiOnlineApplication extends Model
{
    protected $guarded=['id'];
    protected $hidden=['token_hash','receipt_path'];
    protected $casts=['information'=>'array','payment_verified_at'=>'datetime','confirmed_at'=>'datetime'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
    public function events(){return $this->hasMany(WmiOnlineApplicationEvent::class,'application_id');}
    public function verifier(){return $this->belongsTo(User::class,'payment_verified_by');}
    public function confirmer(){return $this->belongsTo(User::class,'confirmed_by');}
}
