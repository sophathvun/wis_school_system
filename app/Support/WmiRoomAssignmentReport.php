<?php

namespace App\Support;

use Illuminate\Support\Collection;
use App\Http\Controllers\WmiRegistrationController;

class WmiRoomAssignmentReport
{
    public function data(Collection $records): array
    {
        $pages=[];$grades=WmiRegistrationController::GRADES;
        $summary=function(Collection $students)use($grades){
            return ['total'=>$students->count(),'counts'=>array_map(fn($grade)=>$students->where('grade_contest',$grade)->count(),$grades)];
        };
        foreach($records->groupBy('wmi_year_id')->sortByDesc(fn($group)=>$group->first()->year->year) as $yearRecords){
            $year=$yearRecords->first()->year->year;$rows=[];$used=0;
            $flush=function()use(&$pages,&$rows,&$used,$year){
                if($rows)$pages[]=['year'=>$year,'rows'=>$rows,'last'=>false];
                $rows=[];$used=0;
            };
            $centers=$yearRecords->groupBy('wmi_exam_center_id')->sortBy(fn($group)=>mb_strtolower($group->first()->center?->name??''));
            foreach($centers as $centerRecords){
                $name=$centerRecords->first()->center?->name??'Not assigned';
                $grandReserve=$centerRecords===$centers->last()?5:0;
                if($used+13>232)$flush();
                $rows[]=['kind'=>'center','label'=>'Exam Center: '.$name];$used+=5;
                $rooms=$centerRecords->groupBy(fn($r)=>$r->room_no??'unassigned')->sortBy(fn($group)=>$group->first()->room_no??PHP_INT_MAX);
                foreach($rooms as $roomRecords){
                    if($used+8.9+$grandReserve>232){$flush();$rows[]=['kind'=>'center','label'=>'Exam Center: '.$name.' (continued)'];$used+=5;}
                    $room=$roomRecords->first()->room_no;
                    $rows[]=['kind'=>'room','label'=>$room??'—','remarks'=>$room===null?'Unassigned':'',...$summary($roomRecords)];$used+=3.9;
                }
                $rows[]=['kind'=>'total','label'=>'Total','remarks'=>'',...$summary($centerRecords)];$used+=5;
            }
            if($used+5>232)$flush();
            $rows[]=['kind'=>'grand','label'=>'G.Total','remarks'=>'',...$summary($yearRecords)];
            $flush();$pages[array_key_last($pages)]['last']=true;
        }
        return ['pages'=>$pages,'grades'=>$grades,'date'=>now('Asia/Phnom_Penh')->format('d-M-Y'),
            'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    public function pdf(array $data): string
    {
        $dir=storage_path('app/private/wmi-room-assignment-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4','tempDir'=>$dir,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>6,'default_font'=>'dejavusans']);
        $pdf->SetTitle('WMI Room Assignment');
        $css=explode('/* Preview */',file_get_contents(resource_path('css/pages/wmi-room-assignment.css')),2)[0];
        $pdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
        foreach(['schoolLogo','wmiLogo'] as $key)if(!empty($data[$key])&&preg_match('~^data:image/[\w.+-]+;base64,(.+)$~s',$data[$key],$m)){
            $bytes=base64_decode($m[1],true);
            if($bytes!==false){$pdf->imageVars[$key]=$bytes;$data[$key]='var:'.$key;}
        }
        foreach($data['pages']?:[null] as $i=>$page){
            if($i)$pdf->AddPage();
            $pdf->WriteHTML(view('wmi.room-assignment-print',array_replace($data,['pdfExport'=>true,'pages'=>$page?[$page]:[]]))->render());
        }
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }

    public function xlsx(array $data): string
    {
        $rows=[];$merges=[];$images=[];$breaks=[];
        $cell=fn($value,$style=3)=>['value'=>$value,'style'=>$style];
        foreach($data['pages'] as $page){
            $start=count($rows)+1;
            $rows[]=['height'=>42,'cells'=>[]];
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>52,'height'=>52];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>14,'width'=>52,'height'=>52];
            $rows[]=['height'=>22,'cells'=>[$cell('Rooms Assignment for WMI '.$page['year'].' Contest',1)]];
            $r=count($rows);$merges[]='A'.$r.':P'.$r;
            $rows[]=['height'=>15,'cells'=>[$cell('Room #',10),$cell('Total',10),$cell('Grade',10),null,null,null,null,null,null,null,null,null,null,null,null,$cell('Remarks',10)]];
            $r=count($rows);$merges[]='A'.$r.':A'.($r+1);$merges[]='B'.$r.':B'.($r+1);$merges[]='P'.$r.':P'.($r+1);$merges[]='C'.$r.':O'.$r;
            $rows[]=['height'=>15,'cells'=>[null,null,...array_map(fn($grade)=>$cell($grade,10),$data['grades'])]];
            foreach($page['rows'] as $row){
                if($row['kind']==='center'){
                    $rows[]=['height'=>14,'cells'=>[$cell($row['label'],2)]];$r=count($rows);$merges[]='A'.$r.':P'.$r;continue;
                }
                $style=match($row['kind']){'grand'=>10,'total'=>2,default=>3};
                $rows[]=['height'=>$row['kind']==='room'?11:14,'cells'=>array_map(fn($v)=>$cell($v,$style),[$row['label'],$row['total'],...array_map(fn($count)=>$count?:'', $row['counts']),$row['remarks']])];
            }
            if($page['last']){
                $rows[]=['height'=>18,'cells'=>[$cell("Registrar's Office",12)]];$r=count($rows);$merges[]='A'.$r.':F'.$r;
                $rows[]=['height'=>15,'cells'=>[$cell($data['date'],3)]];$r=count($rows);$merges[]='A'.$r.':F'.$r;
            }
            $breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>25,'cells'=>[$cell('No candidates match the selected filters.',0)]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,[8,8,...array_fill(0,13,6),10],$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-rooms-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot create room assignment workbook.');
            $sheet=WmiReportSpreadsheet::worksheet($zip->getFromName('xl/worksheets/sheet1.xml'),6);
            $sheet=str_replace('orientation="landscape"','orientation="portrait"',$sheet);
            array_pop($breaks);$xml='';foreach($breaks as $r)$xml.='<brk id="'.$r.'" max="16383" man="1"/>';
            if($xml)$sheet=preg_replace('~(?=<drawing\b|</worksheet>)~','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks>',$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            $styles=new \DOMDocument;$styles->loadXML(WmiReportSpreadsheet::styles($zip->getFromName('xl/styles.xml'),false,true));
            foreach($styles->getElementsByTagName('font') as $i=>$font)$font->getElementsByTagName('sz')->item(0)->setAttribute('val',$i===1?'15':'9');
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$zip->getFromName('xl/workbook.xml'));
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record','Room Assignment',$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
