<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiAward extends Model
{
    protected $fillable=['name','name_key','discount','status','sort_order'];
    protected $casts=['discount'=>'decimal:2','status'=>'boolean','sort_order'=>'integer'];
}
