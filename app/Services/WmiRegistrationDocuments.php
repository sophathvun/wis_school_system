<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class WmiRegistrationDocuments
{
    public function store(array $files): array
    {
        $documents=[];$paths=[];
        try{
            foreach($files as $file){
                $pdf=$file->getMimeType()==='application/pdf';
                $bytes=$pdf?$file->getContent():WmiReferenceImage::webp($file->getContent());
                $extension=$pdf?'pdf':'webp';$path='wmi-registration-reference-documents/'.Str::uuid().'.'.$extension;$paths[]=$path;
                if(!Storage::disk('local')->put($path,$bytes,'private'))throw new \RuntimeException('Unable to save reference document.');
                $documents[]=['path'=>$path,'name'=>pathinfo($file->getClientOriginalName(),PATHINFO_FILENAME).'.'.$extension,'size'=>strlen($bytes)];
            }
            return $documents;
        }catch(\Throwable $error){Storage::disk('local')->delete($paths);throw $error;}
    }
}
