<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WmiAnswerKey extends Model {
    protected $guarded=['id'];protected $casts=['answers'=>'array','points'=>'array','revision'=>'integer'];
}
