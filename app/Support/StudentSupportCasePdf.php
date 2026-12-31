<?php
namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Mpdf\Config\{ConfigVariables,FontVariables};
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class StudentSupportCasePdf
{
    public function render(array $data,string $view='student-support.case-summary-pdf',?string $title=null): string
    {
        $temp=storage_path('app/private/student-support-pdf');
        if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new Mpdf(['mode'=>'utf-8','format'=>'A4','tempDir'=>$temp,'margin_left'=>14,'margin_right'=>14,'margin_top'=>14,'margin_bottom'=>16,
            ...array_intersect_key($data['pdfMargins']??[],array_flip(['margin_left','margin_right','margin_top','margin_bottom'])),
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['casekhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF],'casemuol'=>['R'=>'KhmerOSmuollight.ttf','useOTL'=>0xFF]],'default_font'=>'dejavusans','default_font_size'=>10]);
        $pdf->SetTitle($title??'Case Summary - Case '.$data['record']->id);
        $pdf->shrink_tables_to_fit=1;
        $footerAlignment=($data['consequences']??false)||in_array($view,['student-support.specific-issues-print','student-support.levels-print'],true)?'center':'right';
        $pdf->SetHTMLFooter('<div style="text-align:'.$footerAlignment.';font-size:8pt;color:#687b73">Page {PAGENO} of {nbpg}</div>');
        $data['pdfImage']=static function(?string $path): ?string {
            $photos=app(\App\Services\StudentPhotoCloud::class);
            if($path && config('student_photos.cloud_serve') && $photos->cloudPath($path))return $photos->reportDataUri($path);
            if(!$path||!Storage::disk('public')->exists($path))return null;
            $mime=Storage::disk('public')->mimeType($path);
            if(!in_array($mime,['image/png','image/jpeg','image/webp','image/svg+xml'],true))return null;
            return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
        };
        $pdf->WriteHTML(view($view,$data)->render());
        return $pdf->Output('',Destination::STRING_RETURN);
    }
}
