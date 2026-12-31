<?php
namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Facades\Storage;

class StudentCouncilReportImage
{
    public function read(?string $path,bool $rounded=false,?Student $student=null): ?array
    {
        if(!$path)return null;
        try {
            if ($student && $student->photo_path === $path && config('student_photos.cloud_serve')) {
                // PDFs and workbooks cannot authenticate a browser's signed image
                // request. Read through the same verified cloud/local delivery.
                $bytes=app(StudentPhotoCloud::class)->image($student)->getContent();
            } else {
                if(!Storage::disk('public')->exists($path))return null;
                $bytes=Storage::disk('public')->get($path);
            }
        } catch (\Throwable) { return null; }
        $image=@imagecreatefromstring($bytes);if(!$image)return null;
        if($rounded){
            $width=64;$height=85;$radius=10;
            $canvas=imagecreatetruecolor($width,$height);imagealphablending($canvas,false);imagesavealpha($canvas,true);
            $transparent=imagecolorallocatealpha($canvas,0,0,0,127);imagefill($canvas,0,0,$transparent);
            $scale=max($width/imagesx($image),$height/imagesy($image));$sourceWidth=$width/$scale;$sourceHeight=$height/$scale;
            imagecopyresampled($canvas,$image,0,0,(int)round((imagesx($image)-$sourceWidth)/2),(int)round((imagesy($image)-$sourceHeight)/2),$width,$height,(int)round($sourceWidth),(int)round($sourceHeight));
            imagedestroy($image);$image=$canvas;
            for($y=0;$y<$height;$y++)for($x=0;$x<$width;$x++){
                $dx=max($radius-$x-.5,$x+.5-($width-$radius),0);$dy=max($radius-$y-.5,$y+.5-($height-$radius),0);
                if($dx*$dx+$dy*$dy>$radius*$radius)imagesetpixel($image,$x,$y,$transparent);
            }
        }
        $width=imagesx($image);$height=imagesy($image);ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        return compact('width','height','bytes');
    }
    public function photoUri(?string $path,?Student $student=null): ?string
    {
        $image=$this->read($path,true,$student);return $image?'data:image/png;base64,'.base64_encode($image['bytes']):null;
    }
}
