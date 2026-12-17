<?php
namespace App\Support;

use Illuminate\Support\Collection;

class WmiRegistrationReport
{
    public const TYPES=['all'=>'Registration List (All)','by-register'=>'Registration List (By Register)',
        'statistics-centers'=>'Statistics (by Exam Center)','statistics-detail'=>'Statistics (Detail)','statistics-summary'=>'Statistics (Summary)'];

    public function data(Collection $records,string $type): array
    {
        if(str_starts_with($type,'statistics-'))return app(WmiRegistrationStatistics::class)->data($records,$type);
        $pages=[];$number=0;
        $groups=$records->groupBy(fn($r)=>$r->wmi_year_id.':'.($type==='all'?$r->grade_contest:($r->registered_by??'online').':'.$r->registration_channel.':'.$r->created_at?->format('Y-m-d')))
            ->sort(function($a,$b)use($type){
                $x=$a->first();$y=$b->first();
                return ($y->year->year<=>$x->year->year)?:($type==='all'
                    ?(($x->grade_contest==='K'?0:(int)$x->grade_contest)<=>($y->grade_contest==='K'?0:(int)$y->grade_contest))
                    :(strcasecmp($x->registered_by_label,$y->registered_by_label)?:strcmp($x->created_at?->format('Y-m-d')??'',$y->created_at?->format('Y-m-d')??'')));
            });
        foreach($groups as $group){
            $first=$group->first();$rows=$group->sort(fn($a,$b)=>strcasecmp($a->student_name,$b->student_name)?:$a->id<=>$b->id)->values();
            $offset=0;
            while($offset<$rows->count()){
                $capacity=$type==='all'?($pages?8:6):5;
                $chunk=$rows->slice($offset,$capacity);$offset+=$chunk->count();
                $students=$chunk->map(function($r)use(&$number){return ['number'=>++$number,'year'=>$r->year->year,'name'=>$r->student_name,
                    'dob'=>$r->date_of_birth?->format('d-M-Y')??'—','gender'=>$r->gender,'studentId'=>$r->student_code??'',
                    'phone'=>$r->phone_number??'','telegram'=>$r->telegram_number??'','email'=>$r->email_address??'',
                    'school'=>$r->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($r->school?->name_en??'—'),
                    'schoolType'=>$r->school?->school_type??'Private','campus'=>$r->campus_study,'grade'=>$r->current_grade,
                    'center'=>$r->center?->name??'—','contestGrade'=>$r->grade_contest,'registeredCampus'=>$r->campus_registered,
                    'registrar'=>$r->registered_by_label,'date'=>$r->created_at?->format('d-M-Y')??'—'];});
                $pages[]=['year'=>$first->year->year,'label'=>$type==='all'?'Grade Contest: '.$first->grade_contest:($first->created_at?->format('d-M-Y')??'Date not recorded'),
                    'groupTotal'=>$rows->count(),'registrar'=>$type==='by-register'?$first->registered_by_label:null,'students'=>$students];
            }
        }
        return ['type'=>$type,'pages'=>$pages,'total'=>$records->count(),'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    public function pdf(array $data): string
    {
        if(str_starts_with($data['type'],'statistics-'))return app(WmiRegistrationStatistics::class)->pdf($data);
        $dir=storage_path('app/private/wmi-registration-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$dir,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>6,'default_font'=>'dejavusans']);
        $pdf->SetTitle(self::TYPES[$data['type']]);
        $pdf->WriteHTML('body{font-family:dejavusans;color:#193c70;font-size:9pt}.report-heading{width:100%;text-align:center;border-collapse:collapse}.report-logo{width:29mm}.report-logo img{width:26mm}.report-heading h1{font-size:20pt;margin:0}.report-heading td{vertical-align:middle}.report-heading td div{font-size:14pt}h2{font-size:12pt;margin:2mm 0}.registration-report-table{width:100%;border-collapse:collapse;table-layout:fixed;color:#111;font-size:9pt;line-height:1.35}.registration-report-table th,.registration-report-table td{border:0.2mm solid #111;padding:1mm;vertical-align:top}.registration-report-table th{background:#dce5f2;height:8mm;text-align:center;font-weight:normal}.registration-group td{color:#193c70;font-weight:bold;padding:0.5mm 1mm}.group-count{float:right}.registration-student td{height:22mm}.is-even td{background:#f1f1f1}.year-cell{text-align:center;color:#193c70}.candidate-number{padding-top:3mm}.school-name{margin-bottom:3mm}.contest-grade{color:#0084c8}.report-footer{width:100%;font-size:9pt;margin-top:2mm}.report-footer td{width:33.33%}.report-footer td:nth-child(2){text-align:center}.report-footer td:last-child{text-align:right}',\Mpdf\HTMLParserMode::HEADER_CSS);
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
            if($data['type']!=='all'||$index===0){
            $rows[]=['height'=>48,'cells'=>[null,$cell('WMI '.$page['year'].' - Preliminary Round - Cambodia',1)]];$merges[]='B'.$start.':D'.$start;
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>100,'height'=>100];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>4,'width'=>100,'height'=>100];
            $rows[]=['height'=>28,'cells'=>[null,$cell('Registration List of WMI '.$page['year'],11)]];$merges[]='B'.($start+1).':D'.($start+1);
            $rows[]=['height'=>24,'cells'=>[$cell('Total Candidates: '.$data['total'],5)]];$merges[]='A'.count($rows).':E'.count($rows);
            }
            $rows[]=['height'=>28,'cells'=>array_map(fn($v)=>$cell($v,2),['YEAR',"STUDENT'S NAME",'Contact Information','Study Information','Registration'])];
            $rows[]=['height'=>22,'cells'=>[$cell($page['label'].' — '.$page['groupTotal'].' candidates',2)]];$merges[]='A'.count($rows).':E'.count($rows);
            foreach($page['students'] as $r)$rows[]=['height'=>$data['type']==='all'&&$index>0?60:64,'cells'=>[
                $cell('WMI '.$r['year']."\n\n".$r['number'],3),
                $cell($r['name']."\nD.O.B: ".$r['dob']."\nGender: ".$r['gender']."\nID: ".$r['studentId']),
                $cell('Phone No.: '.$r['phone']."\nTelegram: ".$r['telegram']."\nEmail: ".$r['email']),
                $cell($r['school']."\nType: ".$r['schoolType'].'   Campus: '.$r['campus']."\nGrade: ".$r['grade']),
                $cell('Exam Center: '.$r['center']."\nGrade Contest: ".$r['contestGrade'].'   Campus Reg.: '.$r['registeredCampus']."\nRegister by: ".$r['registrar']."\nDate: ".$r['date'])]];
            $rows[]=['height'=>25,'cells'=>[$cell('Page '.($index+1).' of '.count($data['pages']).($page['registrar']?'    Registered by: '.$page['registrar']:''),0)]];
            $merges[]='A'.count($rows).':E'.count($rows);$breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>30,'cells'=>[$cell('No registrations match the selected filters.')]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,[12,34,42,43,54],$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-reg-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;$zip->open($path);
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
            array_pop($breaks);$xml='';foreach($breaks as $row)$xml.='<brk id="'.$row.'" max="16383" man="1"/>';
            if($xml)$sheet=str_replace('</worksheet>','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks></worksheet>',$sheet);
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            $book=$zip->getFromName('xl/workbook.xml');$book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$book);
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record','Registration List',$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
