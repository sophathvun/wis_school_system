<?php
namespace App\Models;
class GepCertificateSetting extends \Illuminate\Database\Eloquent\Model
{
    protected $table='tb_gep_certificate_setting';
    protected $guarded=['id'];
    protected $casts=['given_date'=>'date:Y-m-d','courses'=>'array','next_sequence'=>'integer'];
}
