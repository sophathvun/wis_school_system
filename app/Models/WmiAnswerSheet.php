<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WmiAnswerSheet extends Model {
    protected $guarded=['id'];protected $casts=['snapshot'=>'array'];
    public function paper(){return $this->belongsTo(WmiAnswerPaper::class,'paper_id');}
    public function registration(){return $this->belongsTo(WmiRegistration::class);}
}
