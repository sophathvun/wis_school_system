<?php

namespace App\Support;

/** Use the application's bundled fonts, including its shared certificate catalog. */
class StudentReferralFonts
{
    public static function bundled(): array
    {
        return array_values(array_filter([
            ...array_values(ScholarshipCertificateLayout::fonts()),
            ['label'=>'Noto Sans Khmer','directory'=>'khmer','file'=>'NotoSansKhmer-Regular.woff2'],
            ['label'=>'Tacteing','directory'=>'khmer','file'=>'Tacteing.ttf'],
        ],fn($font)=>is_file(public_path('fonts/'.$font['directory'].'/'.$font['file']))));
    }

    public static function groups(): array
    {
        $groups=['Khmer'=>[],'English'=>['Arial','Times New Roman','Georgia']];
        foreach(self::bundled() as $font)$groups[$font['directory']==='khmer'?'Khmer':'English'][]=$font['label'];
        foreach($groups as &$names){$names=array_values(array_unique($names));natcasesort($names);$names=array_values($names);}
        return $groups;
    }

    public static function families(): array
    {
        // Retain the previously supported font in older saved referrals.
        return [...array_merge(...array_values(self::groups())),'Kantumruy Pro'];
    }
}
