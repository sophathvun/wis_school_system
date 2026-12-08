<?php
namespace App\Support;

class GepCertificateQr
{
    public static function url(string $token): string
    {
        return DocumentVerificationUrl::route('gep-certificate.verify',['token'=>$token]);
    }

    public static function image(string $token): string
    {
        return G9CertificateQr::imageForUrl(self::url($token));
    }
}
