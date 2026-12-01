<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class G9ExamLanguageSelection extends Model
{
    protected $table='tb_g9_exam_language_selection';
    protected $guarded=['id'];
    protected $casts=['version'=>'integer'];
}
