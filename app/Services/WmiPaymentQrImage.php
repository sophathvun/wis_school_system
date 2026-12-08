<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

final class WmiPaymentQrImage
{
    public static function webp(string $bytes): string { return self::encode($bytes, true); }
    public static function jpg(string $bytes): string { return self::encode($bytes, false); }

    private static function encode(string $bytes, bool $webp): string
    {
        if (!function_exists('imagecreatefromstring') || ($webp && !function_exists('imagewebp'))) {
            throw ValidationException::withMessages(['payment_qr'=>'Image conversion is unavailable. Please enable PHP GD with WebP support.']);
        }
        $size=@getimagesizefromstring($bytes);
        if (!$size || $size[0]>6000 || $size[1]>6000 || $size[0]*$size[1]>16000000) {
            throw ValidationException::withMessages(['payment_qr'=>'Choose a valid image up to 6000 pixels per side and 16 megapixels.']);
        }
        $image=@imagecreatefromstring($bytes);
        if (!$image)throw ValidationException::withMessages(['payment_qr'=>'This payment QR image could not be read.']);
        $canvas=imagecreatetruecolor($size[0],$size[1]);
        try {
            imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
            imagecopy($canvas,$image,0,0,0,0,$size[0],$size[1]);
            ob_start();
            try {
                $ok=$webp?imagewebp($canvas,null,defined('IMG_WEBP_LOSSLESS')?IMG_WEBP_LOSSLESS:100):imagejpeg($canvas,null,100);
                $result=ob_get_contents();
            } finally { ob_end_clean(); }
            if (!$ok || !$result)throw ValidationException::withMessages(['payment_qr'=>'The payment QR image could not be converted.']);
            return $result;
        } finally { imagedestroy($canvas);imagedestroy($image); }
    }
}
