<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WmiOnlineSetting extends Model
{
    protected $guarded=['id'];
    protected $casts=['enabled'=>'boolean','opens_at'=>'datetime','closes_at'=>'datetime'];
    public function year(){return $this->belongsTo(WmiYear::class,'wmi_year_id');}
    public function telegramQr(): string
    {
        $renderer=new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(320),new \BaconQrCode\Renderer\Image\SvgImageBackEnd());
        return 'data:image/svg+xml;base64,'.base64_encode((new \BaconQrCode\Writer($renderer))->writeString($this->telegram_group_url));
    }
    public function isOpen(): bool{return $this->enabled&&(!$this->opens_at||now()->gte($this->opens_at))&&(!$this->closes_at||now()->lte($this->closes_at));}
}
