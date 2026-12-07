<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GepLevel extends Model
{
    protected $table='tb_gep_level';
    protected $fillable=['type','level_name','short_name','program','sort_order','status'];
    protected $casts=['status'=>'boolean','sort_order'=>'integer'];

    public function canGraduate(): bool
    {
        foreach([$this->short_name,$this->level_name] as $label){
            if(preg_match('/^(?:L|LEVEL)?12$/i',preg_replace('/\s+/u','',trim($label??''))))return true;
        }
        return false;
    }
}
