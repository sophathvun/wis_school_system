<?php
namespace App\Services;

use Symfony\Component\Process\Process;

class WmiReceiptFaceCheck
{
    public function portrait(string $path): ?bool
    {
        try{
            $command=PHP_OS_FAMILY==='Windows'
                ?['powershell.exe','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',base_path('scripts/wmi-receipt-ocr.ps1'),'-ImagePath',$path,'-DetectFaces']
                :[config('services.wmi_receipt_ocr.python','python3'),base_path('scripts/wmi-receipt-face-check.py'),$path];
            $process=new Process($command);$process->setTimeout(15);$process->run();
            if(!$process->isSuccessful())return null;
            $result=json_decode($process->getOutput(),true);
            return ($result['available']??false)?(bool)$result['portrait']:null;
        }catch(\Throwable){return null;}
    }
}
