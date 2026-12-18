<?php

namespace App\Support;

use App\Models\G9ExamCandidate;

class G9CertificateFilename
{
    public static function make(G9ExamCandidate $candidate,string $kind,string $extension): string
    {
        $clean=function(string $value,string $fallback,int $bytes): string{
            $value=preg_replace('/[\p{C}<>:"\/\\\\|?*%]+/u','_',trim($value));
            $value=preg_replace('/\s+/u',' ',$value);
            return trim(mb_strcut($value,0,$bytes,'UTF-8'),' ._')?:$fallback;
        };
        // Leave room for the year/candidate/version directories in the 255-character database path.
        $name=$clean((string)($candidate->name_en?:$candidate->name_kh),'Student',80);
        $id=$clean((string)$candidate->student_code,(string)$candidate->id,40);
        return $name.'_'.$id.'_'.($kind==='receipt'?'RCert':'Certificate').'.'.$extension;
    }
}
