<?php
namespace App\Support;

use App\Models\GepStudent;
use Illuminate\Support\Facades\Storage;

class GepStudentPhotoDownload
{
    public function response(?GepStudent $student)
    {
        $path=$student?->photo_path;
        abort_unless($path&&Storage::disk('public')->exists($path),404,'Student photo not found.');
        $bytes=Storage::disk('public')->get($path);$size=@getimagesizefromstring($bytes);
        abort_unless($size&&$size[0]*$size[1]<=24000000,422,'This photo could not be downloaded.');
        // Preserve original JPEGs; convert other formats without reducing their stored resolution.
        if($size[2]!==IMAGETYPE_JPEG){
            $image=@imagecreatefromstring($bytes);abort_unless($image,422,'This photo format is not supported.');
            $jpg=imagecreatetruecolor($size[0],$size[1]);
            try{
                imagefill($jpg,0,0,imagecolorallocate($jpg,255,255,255));imagecopy($jpg,$image,0,0,0,0,$size[0],$size[1]);
                ob_start();try{imagejpeg($jpg,null,100);$bytes=ob_get_contents();}finally{ob_end_clean();}
            }finally{imagedestroy($image);imagedestroy($jpg);}
        }
        $filename=preg_replace('/[^A-Za-z0-9_-]+/','-',($student->student_identifier?:$student->gep_code).'-'.($student->profile['full_name_en']??'student'));
        return response($bytes)->header('Content-Type','image/jpeg')->header('Content-Disposition','attachment; filename="'.trim($filename,'-').'.jpg"')->header('Cache-Control','private, no-store');
    }
}
