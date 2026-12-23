<?php

namespace App\Support;

use App\Models\{WmiCertificateTemplate,WmiRegistration};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class WmiCertificates
{
    public const FIELDS=['student'=>'Student Name','category'=>'Category / Grade Contest','school'=>'School Name'];

    public static function defaults(): array
    {
        return ['student'=>['x'=>64,'y'=>141,'width'=>137,'size'=>16],
            'category'=>['x'=>64,'y'=>154.5,'width'=>137,'size'=>16],
            'school'=>['x'=>64,'y'=>168,'width'=>137,'size'=>13]];
    }

    public static function awardType(?string $award): ?string
    {
        foreach(array_keys(WmiCertificateTemplate::TYPES) as $type)if(preg_match('/\b'.$type.'\b/i',(string)$award))return $type;
        return preg_match('/\bpaticipation\b/i',(string)$award)?'participation':null;
    }

    public function pdf(Collection $records,bool $sample=false,?WmiCertificateTemplate $sampleTemplate=null): string
    {
        $templates=WmiCertificateTemplate::whereIn('wmi_year_id',$records->pluck('wmi_year_id'))->get()->keyBy(fn($t)=>$t->wmi_year_id.':'.$t->award_type);
        $jobs=[];
        if($sample&&$sampleTemplate)$jobs[]=['template'=>$sampleTemplate,'values'=>['student'=>'SAMPLE STUDENT NAME','category'=>'Grade 5','school'=>'WESTERN INTERNATIONAL SCHOOL']];
        else foreach($records as $record){
            if($record->attendance==='absent')continue;
            $type=self::awardType($record->award);
            if(!$type)throw ValidationException::withMessages(['certificate'=>'Set an award for '.$record->student_name.' before printing certificates.']);
            $template=$templates->get($record->wmi_year_id.':'.$type);
            if(!$template)throw ValidationException::withMessages(['certificate'=>'Upload the '.WmiCertificateTemplate::TYPES[$type].' certificate template for WMI '.$record->year->year.' in Settings first.']);
            $jobs[]=['template'=>$template,'values'=>['student'=>$record->student_name,'category'=>'Grade '.$record->grade_contest,
                'school'=>$record->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($record->school?->name_en??'')]];
        }
        if(!$jobs)throw ValidationException::withMessages(['certificate'=>'No present candidates match the selected filters.']);
        foreach($jobs as $job)if(!Storage::disk('local')->exists($job['template']->path))throw ValidationException::withMessages(['certificate'=>'A certificate template file is missing. Please upload it again in Settings.']);
        $dir=storage_path('app/private/wmi-certificate-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['tempDir'=>$dir,'margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0,'default_font'=>'dejavusans']);
        $pdf->SetTitle($sample?'WMI Certificate Template Preview':'WMI Certificates');$pdf->SetAutoPageBreak(false);
        $imported=[];
        foreach($jobs as $job){
            $template=$job['template'];$width=$template->width_mm;$height=$template->height_mm;
            $pdf->AddPageByArray(['orientation'=>$width>$height?'L':'P','sheet-size'=>[$width,$height],'margin-left'=>0,'margin-right'=>0,'margin-top'=>0,'margin-bottom'=>0]);
            $path=Storage::disk('local')->path($template->path);
            if($template->mime==='application/pdf'){
                if(!isset($imported[$template->id])){$pdf->setSourceFile($path);$imported[$template->id]=$pdf->importPage(1);}
                $pdf->useTemplate($imported[$template->id],0,0,$width,$height);
            }else $pdf->Image($path,0,0,$width,$height);
            $layout=$template->layout?:self::defaults();
            foreach(self::FIELDS as $field=>$label){
                $box=$layout[$field];$text=(string)$job['values'][$field];$size=(float)$box['size'];
                $pdf->SetFont('dejavusans','B',$size);
                while($size>6&&$pdf->GetStringWidth($text)>$box['width']){$size-=.5;$pdf->SetFontSize($size);}
                $pdf->SetTextColor(14,68,105);$pdf->SetXY($box['x'],$box['y']);
                $pdf->Cell($box['width'],8,$text,0,0,'L');
            }
        }
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }
}
