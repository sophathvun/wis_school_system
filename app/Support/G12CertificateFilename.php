<?php

namespace App\Support;

use App\Models\G12ExamRecord;

class G12CertificateFilename
{
    public const SUFFIXES=['hard_certificate'=>'Diploma','hard_certificate_received'=>'RDiploma',
        'soft_certificate'=>'Cert','soft_certificate_received'=>'RCert'];

    public static function make(G12ExamRecord $record,string $kind,string $extension): string
    {
        $clean=function(string $value,string $fallback,int $bytes): string{
            $value=preg_replace('/[\p{C}<>:"\/\\\\|?*%]+/u','_',trim($value));
            return trim(mb_strcut(preg_replace('/\s+/u',' ',$value),0,$bytes,'UTF-8'),' ._')?:$fallback;
        };
        return $clean((string)($record->name_en?:$record->name_kh),'Student',80).'_'
            .$clean((string)$record->student_code,(string)$record->id,40).'_'.self::SUFFIXES[$kind].'.'.$extension;
    }
}
