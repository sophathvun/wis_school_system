<?php
namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class WmiReceiptCheck
{
    public function inspect(UploadedFile $file): array
    {
        $hash=hash_file('sha256',$file->getRealPath());
        return Cache::remember('wmi-receipt-check-v2:'.$hash,now()->addMinutes(30),function()use($file,$hash){
            $result=['status'=>'needs_review','manual_review_required'=>true,'reason'=>'receipt_not_recognized','sha256'=>$hash];
            if($file->getMimeType()==='application/pdf')return [...$result,'reason'=>'pdf_manual_review'];
            $size=@getimagesize($file->getRealPath());
            if(!$size||$size[0]*$size[1]>16000000)return [...$result,'reason'=>'image_not_readable'];
            $directory=storage_path('app/private/wmi-ocr-tmp');
            if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))return [...$result,'reason'=>'ocr_unavailable'];
            $path=$directory.'/'.bin2hex(random_bytes(20)).'.png';$image=null;$canvas=null;
            try{
                $image=@imagecreatefromstring($file->getContent());
                if(!$image)return [...$result,'reason'=>'image_not_readable'];
                $scale=min(1,2400/max($size[0],$size[1]));$width=max(1,(int)($size[0]*$scale));$height=max(1,(int)($size[1]*$scale));
                $canvas=imagecreatetruecolor($width,$height);imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
                imagecopyresampled($canvas,$image,0,0,0,0,$width,$height,$size[0],$size[1]);imagepng($canvas,$path);
                $portrait=app(WmiReceiptFaceCheck::class)->portrait($path);
                $command=[config('services.wmi_receipt_ocr.binary','tesseract'),$path,'stdout','-l',config('services.wmi_receipt_ocr.language','eng'),'--psm','11'];
                $process=new Process($command);$process->setTimeout(20);$process->run();
                if(!$process->isSuccessful()&&PHP_OS_FAMILY==='Windows'){
                    $process=new Process(['powershell.exe','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',base_path('scripts/wmi-receipt-ocr.ps1'),'-ImagePath',$path]);
                    $process->setTimeout(20);$process->run();
                }
                $assessment=$process->isSuccessful()?$this->classify($process->getOutput()):[...$result,'reason'=>'ocr_unavailable'];
                if($portrait===true&&$assessment['status']!=='receipt_like')return ['status'=>'blocked_personal_photo','manual_review_required'=>false,'reason'=>'portrait_detected','sha256'=>$hash];
                return [...$assessment,'sha256'=>$hash,'face_check_available'=>$portrait!==null];
            }catch(\Throwable){return [...$result,'reason'=>'ocr_unavailable'];}
            finally{if($canvas)imagedestroy($canvas);if($image)imagedestroy($image);if(is_file($path))unlink($path);}
        });
    }

    public function classify(string $text): array
    {
        $payment=(bool)preg_match('/\b(transfer|payment|paid|transaction|receipt|sent|received)\b/i',$text);
        $amount=(bool)preg_match('/(?:USD|KHR|US\$|\$)\s*[\d,.]+|[\d,.]+\s*(?:USD|KHR)|\bamount\b/i',$text);
        $details=(bool)preg_match('/\b(success(?:ful(?:ly)?)?|completed|transaction\s*(?:id|no|number|ref)|reference|recipient|beneficiary|bank|ABA|ACLEDA|Wing|Chip\s*Mong)\b|\d{1,4}[-\/]\d{1,2}[-\/]\d{1,4}/i',$text);
        $recognized=$payment&&$amount&&$details;
        return ['status'=>$recognized?'receipt_like':'needs_review','manual_review_required'=>!$recognized,'reason'=>$recognized?'receipt_text_found':'receipt_not_recognized'];
    }

    public static function message(array $result): string
    {
        if($result['status']==='blocked_personal_photo')return 'This appears to be a personal photo, not a bank transfer receipt. Please upload a screenshot or photo of your successful bank transfer.';
        return $result['manual_review_required']
            ? 'We could not recognize a bank transfer receipt in this file. Upload a clearer receipt or submit it for accountant review.'
            : 'Receipt details detected. The accountant will still verify your payment.';
    }
}
