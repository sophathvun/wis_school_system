<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiOnlineSetting extends Model
{
    protected $guarded=['id'];
    protected $casts=['enabled'=>'boolean','opens_at'=>'datetime','closes_at'=>'datetime'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
    public function isOpen(): bool{return $this->enabled&&(!$this->opens_at||now()->gte($this->opens_at))&&(!$this->closes_at||now()->lte($this->closes_at));}
}
