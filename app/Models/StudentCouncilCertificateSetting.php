<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class StudentCouncilCertificateSetting extends Model
{
    protected $fillable=['academic_year_id','given_date','number_prefix','given_location','version'];
    protected $casts=['given_date'=>'date','version'=>'integer'];
}
