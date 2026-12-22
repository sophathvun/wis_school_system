<?php
namespace App\Support;

use Illuminate\Support\Collection;

class WmiRegistrationReport
{
    public const TYPES=['all'=>'Registration List (All)','by-register'=>'Registration List (By Register)',
        'statistics-centers'=>'Statistics (by Exam Center)','statistics-detail'=>'Statistics (Detail)','statistics-summary'=>'Statistics (Summary)'];

    public function data(Collection $records,string $type,bool $packGrades=false,bool $groupByDate=false): array
    {
        if(str_starts_with($type,'statistics-'))return app(WmiRegistrationStatistics::class)->data($records,$type);
        $pages=[];$number=0;
        $groups=$records->groupBy(fn($r)=>$r->wmi_year_id.':'.($groupByDate?$r->created_at?->format('Y-m-d'):($type==='all'?$r->grade_contest:($r->registered_by??'online').':'.$r->registration_channel.':'.$r->created_at?->format('Y-m-d'))))
            ->sort(function($a,$b)use($type,$groupByDate){
                $x=$a->first();$y=$b->first();
                if($groupByDate)return strcmp($y->created_at?->format('Y-m-d')??'',$x->created_at?->format('Y-m-d')??'');
                return ($y->year->year<=>$x->year->year)?:($type==='all'
                    ?(($x->grade_contest==='K'?0:(int)$x->grade_contest)<=>($y->grade_contest==='K'?0:(int)$y->grade_contest))
                    :(strcasecmp($x->registered_by_label,$y->registered_by_label)?:strcmp($x->created_at?->format('Y-m-d')??'',$y->created_at?->format('Y-m-d')??'')));
            });
        foreach($groups as $group){
            $first=$group->first();$rows=$group->sort(fn($a,$b)=>($groupByDate?($b->created_at<=>$a->created_at):0)?:strcasecmp($a->student_name,$b->student_name)?:$a->id<=>$b->id)->values();
            $offset=0;
            while($offset<$rows->count()){
                $capacity=$type==='all'?($pages?8:6):5;
                $budget=$type==='all'?($pages?168:132):120;
                $chunk=collect();$used=0;
                foreach($rows->slice($offset,$capacity) as $candidate){
                    $height=$this->rowHeight($candidate);
                    if($chunk->isNotEmpty()&&$used+$height>$budget)break;
                    $chunk->push($candidate);$used+=$height;
                }
                $offset+=$chunk->count();
                $students=$chunk->map(function($r)use(&$number){return ['number'=>++$number,'year'=>$r->year->year,'name'=>$r->student_name,
                    'heightMm'=>$this->rowHeight($r),'dob'=>$r->date_of_birth?->format('d-M-Y')??'—','gender'=>$r->gender,'studentId'=>$r->student_code??'',
                    'phone'=>$r->phone_number??'','telegram'=>$r->telegram_number??'','email'=>$r->email_address??'',
                    'school'=>$r->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($r->school?->name_en??'—'),
                    'schoolType'=>$r->school?->school_type??'Private','campus'=>$r->campus_study,'grade'=>$r->current_grade,
                    'center'=>$r->center?->name??'—','contestGrade'=>$r->grade_contest,'registeredCampus'=>$r->campus_registered,
                    'registrar'=>$r->registered_by_label,'date'=>$r->created_at?->format('d-M-Y')??'—'];});
                $pages[]=['year'=>$first->year->year,'label'=>$groupByDate?'Registered Date: '.($first->created_at?->format('d-M-Y')??'Not recorded'):($type==='all'?'Grade Contest: '.$first->grade_contest:($first->created_at?->format('d-M-Y')??'Date not recorded')),
                    'groupTotal'=>$rows->count(),'registrar'=>$type==='by-register'?$first->registered_by_label:null,'students'=>$students];
            }
        }
        if($packGrades)$pages=$this->packGradePages($pages);
        return ['type'=>$type,'pages'=>$pages,'total'=>$records->count(),'summary'=>WmiRegistrationMetrics::build($records),'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    /** Share a physical page between grade groups, retaining a heading on continuation pages. */
    private function packGradePages(array $source): array
    {
        $pages=[];$page=null;$used=0;
        foreach($source as $group){
            foreach($group['students'] as $student){
                $last=$page?array_key_last($page['groups']):null;
                $newGroup=$last===null||$page['groups'][$last]['label']!==$group['label'];
                $height=$student['heightMm']+($newGroup?6:0);
                $budget=count($pages)===0?132:168;
                if($page&&($page['year']!==$group['year']||$used+$height>$budget)){
                    $pages[]=$page;$page=null;$used=0;$newGroup=true;
                }
                if(!$page)$page=['year'=>$group['year'],'registrar'=>null,'students'=>collect(),'groups'=>[]];
                if($newGroup)$page['groups'][]=['label'=>$group['label'],'groupTotal'=>$group['groupTotal'],'students'=>collect()];
                $last=array_key_last($page['groups']);$page['groups'][$last]['students']->push($student);$page['students']->push($student);
                $used+=$student['heightMm']+($newGroup?6:0);
            }
        }
        if($page)$pages[]=$page;
        return $pages;
    }

    /** Reserve space for wrapped values instead of assuming every candidate has four short lines. */
    private function rowHeight($record): float
    {
        $lines=fn($text,$width)=>max(1,(int)ceil(mb_strlen((string)$text)/$width));
        $school=$record->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($record->school?->name_en??'');
        $nameHeight=($lines($record->student_name,25)+3)*4.7+2;
        $contactHeight=($lines('Phone No.: '.$record->phone_number,36)+$lines('Telegram: '.$record->telegram_number,36)+$lines('Email: '.$record->email_address,36))*4.7+2;
        $schoolHeight=max(8,$lines($school,36)*4.7)+($lines('Type: '.($record->school?->school_type??'Private').' Campus: '.$record->campus_study,36)+$lines('Grade: '.$record->current_grade,36))*4.7+2;
        $registrationHeight=($lines('Exam Center: '.$record->center?->name,48)+$lines('Grade Contest: '.$record->grade_contest.' Campus Reg.: '.$record->campus_registered,48)+$lines('Register by: '.$record->registered_by_label,48)+1)*4.7+2;
        return max(21,$nameHeight,$contactHeight,$schoolHeight,$registrationHeight);
    }

    private function excelRowHeight(array $cells): float
    {
        $capacity=[9,25,33,33,44];$max=1;
        foreach($cells as $column=>$cell){
            $lines=0;
            foreach(explode("\n",(string)($cell['value']??'')) as $line)$lines+=max(1,(int)ceil(mb_strlen($line)/$capacity[$column]));
            $max=max($max,$lines);
        }
        return $max*12+8;
    }

    public function pdf(array $data): string
    {
        if(str_starts_with($data['type'],'statistics-'))return app(WmiRegistrationStatistics::class)->pdf($data);
        $dir=storage_path('app/private/wmi-registration-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$dir,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>6,'default_font'=>'dejavusans']);
        $pdf->SetTitle($data['reportTitle']??self::TYPES[$data['type']]);
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/wmi-registration-report-layout.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/wmi-report-summary.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('wmi.registration-report-print',$data+['pdfExport'=>true])->render());
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }

    public function xlsx(array $data): string
    {
        if(str_starts_with($data['type'],'statistics-'))return app(WmiRegistrationStatistics::class)->xlsx($data);
        $rows=[];$merges=[];$images=[];$breaks=[];
        $cell=fn($value,$style=4)=>['value'=>$value,'style'=>$style];
        foreach($data['pages'] as $index=>$page){
            $start=count($rows)+1;
            if($index===0){
            $rows[]=['height'=>48,'cells'=>[null,$cell('WMI '.$page['year'].' - Preliminary Round - Cambodia',1)]];$merges[]='B'.$start.':D'.$start;
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>54,'height'=>72];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>4,'width'=>72,'height'=>72];
            $rows[]=['height'=>28,'cells'=>[null,$cell(($data['reportSubtitle']??'Registration List of WMI').' '.$page['year'],11)]];$merges[]='B'.($start+1).':D'.($start+1);
            [$candidates,$registration,$schools]=WmiRegistrationMetrics::excelCards($data['summary']);
            $rows[]=['height'=>isset($data['summary']['reviewStatuses'])?65:48,'cells'=>[$cell($candidates,15),null,$cell($registration,15),$cell($schools,15)]];
            $merges[]='A'.count($rows).':B'.count($rows);$merges[]='D'.count($rows).':E'.count($rows);
            }
            $rows[]=['height'=>28,'cells'=>array_map(fn($v)=>$cell($v,16),['YEAR',"STUDENT'S NAME",'Contact Information','Study Information','Registration'])];
            foreach($page['groups']??[$page] as $group){
            $rows[]=['height'=>16,'cells'=>[$cell($group['label'],4),null,null,null,$cell($group['groupTotal'],3)]];$merges[]='A'.count($rows).':D'.count($rows);
            foreach($group['students'] as $studentIndex=>$r){
            $firstRow=count($rows);$striped=$studentIndex%2===1;
            $rows[]=['height'=>ceil(($r['heightMm']??21)*72/25.4),'cells'=>[
                $cell('WMI '.$r['year']."\n\n".$r['number'],3),
                $cell($r['name']."\nD.O.B: ".$r['dob']."\nGender: ".$r['gender']."\nID: ".$r['studentId']),
                $cell('Phone No.: '.$r['phone']."\nTelegram: ".$r['telegram']."\nEmail: ".$r['email']),
                $cell($r['school']."\nType: ".$r['schoolType'].'   Campus: '.$r['campus']."\nGrade: ".$r['grade']),
                $cell('Exam Center: '.$r['center']."\nGrade Contest: ".$r['contestGrade'].'   Campus Reg.: '.$r['registeredCampus']."\nRegister by: ".$r['registrar']."\nDate: ".$r['date'])]];
            $rows[$firstRow]['height']=max($rows[$firstRow]['height'],$this->excelRowHeight($rows[$firstRow]['cells']));
            if($striped)foreach($rows[$firstRow]['cells'] as &$value)$value['style']=$value['style']===3?13:14;
            unset($value);
            }
            }
            $rows[]=['height'=>25,'cells'=>[null,$cell('Page '.($index+1).' of '.count($data['pages']),0),null,null,$cell($page['registrar']?'Registered by: '.$page['registrar']:'',0)]];
            $merges[]='B'.count($rows).':D'.count($rows);$breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>30,'cells'=>[$cell($data['emptyMessage']??'No registrations match the selected filters.')]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,[8.5,27,34.7,34.7,45.5],$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-reg-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;$zip->open($path);
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
            array_pop($breaks);$xml='';foreach($breaks as $row)$xml.='<brk id="'.$row.'" max="16383" man="1"/>';
            // SpreadsheetML requires rowBreaks before drawing, even when the XML is well formed.
            if($xml)$sheet=preg_replace('~(?=<drawing\b|</worksheet>)~','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks>',$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',WmiReportSpreadsheet::worksheet($sheet,6));
            $zip->addFromString('xl/styles.xml',WmiReportSpreadsheet::styles($zip->getFromName('xl/styles.xml'),false,true));
            $book=$zip->getFromName('xl/workbook.xml');$book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$book);
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record',$data['reportTitle']??'Registration List',$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
