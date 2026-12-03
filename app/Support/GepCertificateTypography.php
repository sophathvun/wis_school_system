<?php
namespace App\Support;

class GepCertificateTypography extends G9CertificateTypography
{
    public static function fields(): array
    {
        $fields=[
            'number'=>['Certificate Number','times',9,'#171775'],
            'title'=>['Certificate of Completion','old_english',26,'#171775'],
            'heading'=>['This is to certify that','old_english',22,'#000000'],
            'student_name'=>['Student Name','arial',18,'#171775'],
            'completion'=>['Completion Text','arial',15,'#000000'],
            'course'=>['Course / Level','arial',18,'#000000'],
            'program'=>['Program','arial',15,'#000000'],
            'given_date'=>['Issue Date','arial',15,'#000000'],
            'chairman'=>['Vice President, Academics','times',12,'#000000'],
            'director'=>['GEP Director','times',12,'#000000'],
        ];
        return collect($fields)->map(fn($f,$key)=>['label'=>$f[0],'font'=>$f[1],'size'=>$f[2],'color'=>$f[3],'class'=>'gepc-'.$key])->all();
    }
}
