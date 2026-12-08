<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GepReportSignatory extends Model
{
    protected $table='tb_gep_report_signatories';
    protected $guarded=['id'];
    protected $casts=['prepared_on'=>'date:Y-m-d','approved_on'=>'date:Y-m-d','version'=>'integer'];
}
