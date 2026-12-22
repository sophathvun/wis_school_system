<?php
namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class WmiReceiptCheck
{
    public const VERSION='v8';

    public function inspect(UploadedFile $file,bool $fresh=false): array
    {
        $hash=hash_file('sha256',$file->getRealPath());
        $key='wmi-receipt-check-'.self::VERSION.':'.$hash;
        if($fresh)Cache::forget($key);
        return Cache::remember($key,now()->addMinutes(30),function()use($file,$hash){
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
                $scale=min(3,2400/max($size[0],$size[1]));$width=max(1,(int)($size[0]*$scale));$height=max(1,(int)($size[1]*$scale));
                $canvas=imagecreatetruecolor($width,$height);imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
                imagecopyresampled($canvas,$image,0,0,0,0,$width,$height,$size[0],$size[1]);imagepng($canvas,$path);
                $portrait=app(WmiReceiptFaceCheck::class)->portrait($path);
                $text=$this->readText($path);
                $passes=['full'=>['readable'=>$text!==null,'signals'=>$text!==null?$this->classify($text)['signals']:[]]];
                $assessment=$text!==null?$this->classify($text):[...$result,'reason'=>'ocr_unavailable'];
                // Light text on dark bank themes can need a grayscale/inverted OCR pass.
                if($text!==null&&$assessment['status']!=='receipt_like'){
                    imagefilter($canvas,IMG_FILTER_GRAYSCALE);imagefilter($canvas,IMG_FILTER_NEGATE);imagepng($canvas,$path);
                    $alternate=$this->readText($path,11,'eng');
                    $passes['inverted_english']=['readable'=>$alternate!==null,'signals'=>$alternate!==null?$this->classify($alternate)['signals']:[]];
                    if($alternate!==null)$assessment=$this->classify($text."\n".$alternate);
                }
                // Phone status bars and decorative themes can dominate full-screen OCR.
                // Re-read the middle receipt panel in English to recover currency and account labels.
                if($text!==null&&$assessment['status']!=='receipt_like'&&$height>$width){
                    $top=(int)($height*0.28);$panelHeight=(int)($height*0.43);
                    $panel=imagecreatetruecolor($width,$panelHeight);
                    try{
                        imagefill($panel,0,0,imagecolorallocate($panel,255,255,255));
                        imagecopyresampled($panel,$image,0,0,0,(int)($size[1]*0.28),$width,$panelHeight,$size[0],max(1,(int)($size[1]*0.43)));
                        imagefilter($panel,IMG_FILTER_GRAYSCALE);imagefilter($panel,IMG_FILTER_CONTRAST,-35);imagepng($panel,$path);
                        $focused=$this->readText($path,6,'eng');
                        $passes['panel_english']=['readable'=>$focused!==null,'signals'=>$focused!==null?$this->classify($focused)['signals']:[]];
                        if($focused!==null)$assessment=$this->classify($text."\n".($alternate??'')."\n".$focused);
                    }finally{imagedestroy($panel);}
                }
                if($text!==null&&$assessment['status']!=='receipt_like'&&$height>$width){
                    // Receipt values are pale gray on white in some Khmer banking apps.
                    // Isolate the right-hand values column, enlarge it and binarize the text.
                    $cropWidth=max(1,(int)($size[0]*0.51));$cropHeight=max(1,(int)($size[1]*0.38));
                    $valueWidth=min(1800,$cropWidth*4);$valueHeight=max(1,(int)($cropHeight*$valueWidth/$cropWidth));
                    $values=imagecreatetruecolor($valueWidth,$valueHeight);
                    try{
                        imagecopyresampled($values,$image,0,0,(int)($size[0]*0.43),(int)($size[1]*0.32),$valueWidth,$valueHeight,$cropWidth,$cropHeight);
                        imagefilter($values,IMG_FILTER_GRAYSCALE);
                        $histogram=array_fill(0,256,0);
                        for($y=0;$y<$valueHeight;$y+=3)for($x=0;$x<$valueWidth;$x+=3)$histogram[imagecolorat($values,$x,$y)&255]++;
                        // White receipt panels need a high cutoff to retain faint account text.
                        // Dark panels instead need inversion, preserving bright receipt values.
                        $light=array_sum(array_slice($histogram,225));$dark=array_sum(array_slice($histogram,0,80));
                        $white=imagecolorallocate($values,255,255,255);$black=imagecolorallocate($values,0,0,0);
                        for($y=0;$y<$valueHeight;$y++)for($x=0;$x<$valueWidth;$x++){
                            $gray=imagecolorat($values,$x,$y)&255;
                            $ink=$light>$dark?$gray<225:$gray>135;
                            imagesetpixel($values,$x,$y,$ink?$black:$white);
                        }
                        imagepng($values,$path);$valueText=$this->readText($path,6,'eng');
                        $passes['receipt_values']=['readable'=>$valueText!==null,'signals'=>$valueText!==null?$this->classify($valueText)['signals']:[]];
                        if($valueText!==null)$assessment=$this->classify($text."\n".($alternate??'')."\n".($focused??'')."\n".$valueText);
                    }finally{imagedestroy($values);}
                }
                if($portrait===true&&$assessment['status']!=='receipt_like')return ['status'=>'blocked_personal_photo','manual_review_required'=>false,'reason'=>'portrait_detected','sha256'=>$hash];
                return [...$assessment,'sha256'=>$hash,'face_check_available'=>$portrait!==null,'diagnostics'=>['version'=>self::VERSION,'width'=>$size[0],'height'=>$size[1],'passes'=>$passes]];
            }catch(\Throwable){return [...$result,'reason'=>'ocr_unavailable'];}
            finally{if($canvas)imagedestroy($canvas);if($image)imagedestroy($image);if(is_file($path))unlink($path);}
        });
    }

    protected function readText(string $path,int $mode=11,?string $language=null): ?string
    {
        try{
            $process=new Process([config('services.wmi_receipt_ocr.binary','tesseract'),$path,'stdout','-l',$language??config('services.wmi_receipt_ocr.language','eng'),'--psm',(string)$mode]);
            $process->setTimeout(12);$process->run();
            if(!$process->isSuccessful()&&PHP_OS_FAMILY==='Windows'){
                $process=new Process(['powershell.exe','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-File',base_path('scripts/wmi-receipt-ocr.ps1'),'-ImagePath',$path]);
                $process->setTimeout(12);$process->run();
            }
            return $process->isSuccessful()?$process->getOutput():null;
        }catch(\Throwable){return null;}
    }

    public function classify(string $text): array
    {
        $payment=(bool)preg_match('/\b(transfer|payment|paid|transaction|receipt|sent|received)\b/i',$text);
        $amount=(bool)preg_match('/(?:USD|KHR|US\$|\$)\s*[\d,.]+|[\d,.]+\s*(?:USD|KHR)|\bamount\b/i',$text);
        $details=(bool)preg_match('/\b(success(?:ful(?:ly)?)?|completed|transaction\s*(?:id|no|number|ref)|reference|recipient|beneficiary|bank|ABA|ACLEDA|Wing|Chip\s*Mong)\b|\d{1,4}[-\/]\d{1,2}[-\/]\d{1,4}/i',$text);
        // Khmer bank screens often retain English account labels but no English payment heading.
        $account=(bool)preg_match('/\b(?:mobile\s+)?savings\b/i',$text);
        $currencyAmount=(bool)preg_match('/(?:USD|KHR|US\$|\$)\s*-?\s*\d[\d,.]*|-?\d[\d,.]*\s*(?:USD|KHR)\b/i',$text);
        $accountNumber=(bool)preg_match('/\b(?:mobile\s+)?savings\s*\(\s*\d[\d\s-]{5,}\)/i',$text);
        $transactionNumber=(bool)preg_match('/(?<![\d.(])\b\d{9,16}\b(?![\d)])/',$text);
        $time=(bool)preg_match('/\b\d{1,2}[:.]\d{2}\s*(?:AM|PM)\b/i',$text);
        $date=(bool)preg_match('/\b20\d{2}\b|\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{1,2},?\s+20\d{2}/i',$text);
        $bankLayout=$currencyAmount&&$account&&$transactionNumber&&(($time&&$date)||$accountNumber);
        // Chip Mong's Khmer merchant receipts have no English transfer/savings heading.
        // Require the bank footer, long transaction ID, account/reference number and date/time.
        $chipMong=(bool)preg_match('/\bChip\s*Mong\s*Bank\b/i',$text);
        $merchantTransaction=(bool)preg_match('/(?<!\d)\b\d{17,20}\b(?!\d)/',$text);
        $merchantAccount=(bool)preg_match('/(?<!\d)\b\d{8}\b(?!\d)/',$text);
        $receiptDate=(bool)preg_match('/\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{1,2},?\s+20\d{2}\b|\b\d{1,2}[-\/]\d{1,2}[-\/]20\d{2}\b|\b20\d{2}[-\/]\d{1,2}[-\/]\d{1,2}\b/i',$text);
        $merchantLayout=$chipMong&&$currencyAmount&&$merchantTransaction&&$merchantAccount&&$time&&$receiptDate;
        $recognized=($payment&&$amount&&$details)||$bankLayout||$merchantLayout;
        return ['status'=>$recognized?'receipt_like':'needs_review','manual_review_required'=>!$recognized,'reason'=>$recognized?'receipt_text_found':'receipt_not_recognized',
            'signals'=>['payment_word'=>$payment,'currency_amount'=>$currencyAmount,'savings_label'=>$account,'account_number'=>$accountNumber||($chipMong&&$merchantAccount),'transaction_number'=>$transactionNumber||($chipMong&&$merchantTransaction),'time'=>$time,'date'=>$date,'chip_mong_bank'=>$chipMong]];
    }

    public static function message(array $result): string
    {
        if($result['status']==='blocked_personal_photo')return 'This appears to be a personal photo, not a bank transfer receipt. Please upload a screenshot or photo of your successful bank transfer.';
        return $result['manual_review_required']
            ? 'We could not recognize a bank transfer receipt in this file. Upload a clearer receipt or submit it for accountant review.'
            : 'Receipt details detected. The accountant will still verify your payment.';
    }
}
