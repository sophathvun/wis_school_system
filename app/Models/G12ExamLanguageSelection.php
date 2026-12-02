<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class G12ExamLanguageSelection extends Model
{
    protected $table='tb_g12_exam_language_selection';
    protected $guarded=['id'];
    protected $casts=['version'=>'integer'];
}
