<?php
namespace App\Models;
class GepCertificateTemplate extends \Illuminate\Database\Eloquent\Model
{
    protected $table='tb_gep_certificate_template';
    protected $guarded=['id'];
    protected $casts=['layout'=>'array','version'=>'integer'];
}
