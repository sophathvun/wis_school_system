<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

final class WmiReferenceImage
{
    public const MAX_BYTES=50000;

    public static function webp(string $bytes): string
    {
        $fail=fn($message)=>ValidationException::withMessages(['reference_documents'=>$message]);
        if(!function_exists('imagecreatefromstring')||!function_exists('imagewebp'))throw $fail('Reference document conversion is unavailable. Please contact the WMI team.');
        $size=@getimagesizefromstring($bytes);
        if(!$size||!in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true))throw $fail('Choose a valid JPG, PNG or WebP reference image.');
        if($size[0]>6000||$size[1]>6000||$size[0]*$size[1]>16000000)throw $fail('Reference images must be no larger than 6000 pixels per side and 16 megapixels.');
        $image=@imagecreatefromstring($bytes);
        if(!$image)throw $fail('This reference image could not be read. Please upload another image.');
        try{
            $scale=min(1,1600/max($size[0],$size[1]));
            for($attempt=0;$attempt<12;$attempt++){
                $width=max(1,(int)round($size[0]*$scale));$height=max(1,(int)round($size[1]*$scale));
                $canvas=imagecreatetruecolor($width,$height);
                try{
                    imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
                    imagecopyresampled($canvas,$image,0,0,0,0,$width,$height,$size[0],$size[1]);
                    foreach([85,75,65,55] as $quality){
                        ob_start();
                        try{$ok=imagewebp($canvas,null,$quality);$result=ob_get_contents();}finally{ob_end_clean();}
                        if($ok&&$result&&strlen($result)<self::MAX_BYTES)return $result;
                    }
                }finally{imagedestroy($canvas);}
                $scale*=0.8;
            }
            throw $fail('This reference image could not be compressed below 50 KB. Please upload a clearer, cropped image.');
        }finally{imagedestroy($image);}
    }
}
