<?php
namespace App\Models;

use Illuminate\Database\Eloquent\{Model,SoftDeletes};

class StudentCouncilPosition extends Model
{
    use SoftDeletes;
    protected $fillable=['name_en','name_kh','sort_order','is_active'];
    protected $casts=['sort_order'=>'integer','is_active'=>'boolean','version'=>'integer'];
}
