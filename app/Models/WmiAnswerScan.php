<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WmiAnswerScan extends Model {
    protected $guarded=['id'];protected $casts=['detected'=>'array','flags'=>'array','absence'=>'array','responses'=>'array','score_version'=>'integer'];
    public function sheet(){return $this->belongsTo(WmiAnswerSheet::class,'sheet_id');}
    public function key(){return $this->belongsTo(WmiAnswerKey::class,'key_id');}
}
