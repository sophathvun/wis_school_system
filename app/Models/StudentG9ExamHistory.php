<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentG9ExamHistory extends Model
{
    protected $table='student_g9_exam_histories';
    protected $guarded=['id'];
    protected $casts=['version'=>'integer'];
}
