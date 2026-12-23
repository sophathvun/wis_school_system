<?php

namespace App\Support;

use App\Http\Controllers\WmiRegistrationController;
use Illuminate\Support\Collection;

class WmiMedalStatistics
{
    public function data(Collection $records,string $type='medal-statistics'): array
    {
        $grades=WmiRegistrationController::GRADES;$pages=[];
        foreach($records->groupBy('wmi_year_id')->sortByDesc(fn($group)=>$group->first()->year->year) as $group){
            $year=$group->first()->year;
            $present=$group->filter(fn($r)=>$r->attendance!=='absent');
            $gradeCounts=fn($items)=>array_map(fn($grade)=>$items->where('grade_contest',$grade)->count(),$grades);
            $medals=[];
            foreach(['gold','silver','bronze'] as $medal){
                $students=$present->filter(fn($r)=>preg_match('/\b'.$medal.'\b/i',(string)$r->award));
                $medals[]=['name'=>ucfirst($medal),'grades'=>$gradeCounts($students),'total'=>$students->count()];
            }
            $totalGrades=array_map(fn($i)=>array_sum(array_column(array_column($medals,'grades'),$i)),array_keys($grades));
            $totalMedals=array_sum(array_column($medals,'total'));
            $presentGrades=$gradeCounts($present);
            $ratio=fn($a,$b)=>$b?(int)round($a/$b*100):0;
            $pages[]=['year'=>$year->year,'contestDate'=>$year->contest_date?->format('F d, Y')??'________________',
                'medals'=>$medals,'totalGrades'=>$totalGrades,'totalMedals'=>$totalMedals,'presentGrades'=>$presentGrades,
                'percentages'=>array_map(fn($i)=>$ratio($totalGrades[$i],$presentGrades[$i]),array_keys($grades)),
                'percentage'=>$ratio($totalMedals,$present->count()),'candidates'=>$group->count(),'present'=>$present->count(),
                'absent'=>$group->count()-$present->count()];
        }
        return ['type'=>'medal-statistics','pages'=>$pages,'grades'=>$grades,'date'=>now('Asia/Phnom_Penh')->format('l, F d, Y'),
            'medalIcons'=>array_combine(['Gold','Silver','Bronze'],array_map(fn($tone)=>$this->medalIcon($tone),['gold','silver','bronze'])),
            'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    public function medalIcon(string $tone): string
    {
        static $icons=[];
        if(isset($icons[$tone]))return $icons[$tone];
        $image=imagecreatetruecolor(96,120);imagealphablending($image,false);imagesavealpha($image,true);
        imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
        $color=fn($hex)=>imagecolorallocate($image,hexdec(substr($hex,0,2)),hexdec(substr($hex,2,2)),hexdec(substr($hex,4,2)));
        [$fill,$edge]=match($tone){'silver'=>['dce3eb','7c8c9f'],'bronze'=>['dbaa7b','97562e'],default=>['f4ce59','b78516']};
        imagefilledpolygon($image,[19,3,42,3,60,52,37,62],$color('4378c4'));
        imagefilledpolygon($image,[54,3,77,3,59,62,36,52],$color('d95959'));
        imagefilledellipse($image,48,77,74,74,$color($edge));
        imagefilledellipse($image,48,77,64,64,$color($fill));
        $star=[];for($i=0;$i<10;$i++){
            $angle=-M_PI/2+$i*M_PI/5;$radius=$i%2?10:23;
            $star[]=(int)round(48+cos($angle)*$radius);$star[]=(int)round(77+sin($angle)*$radius);
        }
        imagefilledpolygon($image,$star,$color($edge));
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        return $icons[$tone]='data:image/png;base64,'.base64_encode($bytes);
    }

    public function pdf(array $data): string
    {
        $dir=storage_path('app/private/wmi-medal-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$dir,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>6,'default_font'=>'dejavusans']);
        $pdf->SetTitle('WMI Medal Statistics');
        $css=explode('/* Preview */',file_get_contents(resource_path('css/pages/wmi-medal-statistics.css')),2)[0];
        $pdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
        foreach(['schoolLogo','wmiLogo'] as $key)if(!empty($data[$key])&&preg_match('~^data:image/[\w.+-]+;base64,(.+)$~s',$data[$key],$m)){
            $bytes=base64_decode($m[1],true);if($bytes!==false){$pdf->imageVars[$key]=$bytes;$data[$key]='var:'.$key;}
        }
        foreach($data['medalIcons'] as $name=>$src){
            $key='medal'.$name;$pdf->imageVars[$key]=base64_decode(explode(',',$src,2)[1]);$data['medalIcons'][$name]='var:'.$key;
        }
        foreach($data['pages']?:[null] as $i=>$page){
            if($i)$pdf->AddPage();
            $pdf->WriteHTML(view('wmi.medal-statistics-print',array_replace($data,['pdfExport'=>true,'pages'=>$page?[$page]:[]]))->render());
        }
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }

    public function xlsx(array $data): string
    {
        $rows=[];$merges=[];$images=[];$breaks=[];$cell=fn($v,$s=3)=>['value'=>$v,'style'=>$s];
        foreach($data['pages'] as $page){
            $start=count($rows)+1;
            $rows[]=['height'=>48,'cells'=>[]];
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>82,'height'=>82];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>14,'width'=>82,'height'=>82];
            foreach([['WMI '.$page['year'].' (Medals)',1,30],['Preliminary Round - Cambodia',11,26]] as [$v,$s,$h]){
                $rows[]=['height'=>$h,'cells'=>[null,$cell($v,$s)]];$r=count($rows);$merges[]='B'.$r.':O'.$r;
            }
            $rows[]=['height'=>20,'cells'=>[$cell('No.',10),$cell('Medal',10),$cell('Grade',10),null,null,null,null,null,null,null,null,null,null,null,null,$cell('Total',10)]];
            $r=count($rows);foreach(['A','B','P'] as $col)$merges[]=$col.$r.':'.$col.($r+1);$merges[]='C'.$r.':O'.$r;
            $rows[]=['height'=>20,'cells'=>[null,null,...array_map(fn($g)=>$cell($g,10),$data['grades'])]];
            $rows[]=['height'=>24,'cells'=>[$cell('Contest Date: '.$page['contestDate'],9)]];$r=count($rows);$merges[]='A'.$r.':P'.$r;
            foreach($page['medals'] as $i=>$medal){
                $images[]=['src'=>$data['medalIcons'][$medal['name']],'row'=>count($rows),'column'=>1,'width'=>15,'height'=>19];
                $cells=array_map(fn($v)=>$cell($v),[$i+1,$medal['name'],...$medal['grades'],$medal['total']]);
                $cells[1]=$cell('     '.$medal['name'],4);
                $rows[]=['height'=>24,'cells'=>$cells];
            }
            $rows[]=['height'=>24,'cells'=>[$cell('Total Medals',9),null,...array_map(fn($v)=>$cell($v,9),[...$page['totalGrades'],$page['totalMedals']])]];
            $r=count($rows);$merges[]='A'.$r.':B'.($r+1);
            $rows[]=['height'=>24,'cells'=>[null,null,...array_map(fn($v)=>$cell($v.'%',2),[...$page['percentages'],$page['percentage']])]];
            $rows[]=['height'=>24,'cells'=>[$cell('Number of Students',10),null,...array_map(fn($v)=>$cell($v,10),[...$page['presentGrades'],$page['present']])]];
            $r=count($rows);$merges[]='A'.$r.':B'.$r;
            $rows[]=['height'=>10,'cells'=>[]];
            $rows[]=['height'=>26,'cells'=>[$cell("Registrar's Office",12),null,null,null,null,null,null,null,null,$cell('Total Candidates',12),null,null,null,$cell($page['candidates'],12)]];
            $r=count($rows);$merges[]='A'.$r.':F'.$r;$merges[]='J'.$r.':M'.$r;$merges[]='N'.$r.':P'.$r;
            $rows[]=['height'=>26,'cells'=>[$cell($data['date']),null,null,null,null,null,null,null,null,$cell('Present'),null,null,null,$cell($page['present'])]];
            $r=count($rows);$merges[]='A'.$r.':F'.$r;$merges[]='J'.$r.':M'.$r;$merges[]='N'.$r.':P'.$r;
            $rows[]=['height'=>26,'cells'=>[null,null,null,null,null,null,null,null,null,$cell('Absent'),null,null,null,$cell($page['absent'])]];
            $r=count($rows);$merges[]='J'.$r.':M'.$r;$merges[]='N'.$r.':P'.$r;
            $breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>25,'cells'=>[$cell('No candidates match the selected filters.',0)]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,[6,23,...array_fill(0,13,8),12],$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-medals-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot create medal statistics workbook.');
            $sheet=WmiReportSpreadsheet::worksheet($zip->getFromName('xl/worksheets/sheet1.xml'),6);
            array_pop($breaks);$xml='';foreach($breaks as $r)$xml.='<brk id="'.$r.'" max="16383" man="1"/>';
            if($xml)$sheet=preg_replace('~(?=<drawing\b|</worksheet>)~','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks>',$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            $styles=new \DOMDocument;$styles->loadXML(WmiReportSpreadsheet::styles($zip->getFromName('xl/styles.xml'),false,true));
            foreach($styles->getElementsByTagName('font') as $i=>$font)$font->getElementsByTagName('sz')->item(0)->setAttribute('val',match($i){1=>'22',6=>'16',default=>'12'});
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$zip->getFromName('xl/workbook.xml'));
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record','Medal Statistics',$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
