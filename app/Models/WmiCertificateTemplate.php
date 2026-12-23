<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiCertificateTemplate extends Model
{
    public const TYPES=['gold'=>'Gold','silver'=>'Silver','bronze'=>'Bronze','merit'=>'Merit','participation'=>'Participation'];
    protected $guarded=['id'];
    protected $hidden=['path'];
    protected $casts=['width_mm'=>'float','height_mm'=>'float','version'=>'integer','layout'=>'array'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
}
