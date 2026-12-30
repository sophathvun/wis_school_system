<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class StudentCouncilCertificateTemplate extends Model
{
    protected $fillable=['layout','version'];
    protected $casts=['layout'=>'array','version'=>'integer'];
}
