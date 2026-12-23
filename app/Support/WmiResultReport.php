<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** One page model shared by the browser preview, PDF and editable Excel export. */
class WmiResultReport
{
    public const TYPES=['grade'=>'Result List by Grade','campus'=>'Result List by Campus','medal-statistics'=>'Medal Statistics'];

    public function data(Collection $records,string $type): array
    {
        $campus=$type==='campus';
        $records=$records->filter(fn($r)=>$r->attendance!=='absent'&&$this->medalRank((string)$r->award)!==null)
            ->sort(function($a,$b)use($campus){
                return ($campus?strnatcasecmp(trim((string)$a->school_name),trim((string)$b->school_name)):0)
                    ?:($this->medalRank((string)$a->award)<=>$this->medalRank((string)$b->award))
                    ?:($campus?$this->compareStudyGrades((string)$a->current_grade,(string)$b->current_grade):0)
                    ?:(((float)$b->score_a+(float)$b->score_b)<=>((float)$a->score_a+(float)$a->score_b))
                    ?:($a->room_no<=>$b->room_no)?:($a->seat_no<=>$b->seat_no)?:($a->id<=>$b->id);
            })->values();
        $headers=$campus?['NO.','NAME','GENDER','SCHOOL','CAMPUS REGISTERED','CAMPUS STUDY','GRADE','AWARD','SEAT NO.','PHONE NUMBER','TELEGRAM NUMBER']
            :['NO.','SEAT NO.','NAME','GENDER','SCHOOL','GRADE CONTEST','AWARD'];
        $widths=$campus?[4,20,6,21,8,7,5,8,5,8,8]:[5,7,26,7,34,9,12];
        $capacities=$campus?[5,27,2,39,9,9,6,13,5,14,14]:[5,7,37,2,58,6,17];
        $pages=[];
        $groups=$records->groupBy(fn($r)=>$r->wmi_year_id.':'.($campus?($r->campus_study?:'Other'):$r->grade_contest))
            ->sort(function($a,$b)use($campus){
                $x=$a->first();$y=$b->first();
                return ($y->year->year<=>$x->year->year)?:($campus?strnatcasecmp($x->campus_study?:'Other',$y->campus_study?:'Other')
                    :(($x->grade_contest==='K'?0:(int)$x->grade_contest)<=>($y->grade_contest==='K'?0:(int)$y->grade_contest)));
            });
        foreach($groups as $group){
            $first=$group->first();$students=collect();$number=0;
            foreach($group as $r){
                $award=$r->attendance==='absent'?'ABSENT':strtoupper($r->award??'');
                $values=$campus?[++$number,$r->student_name,$r->gender,$r->school_name??'',
                    $r->registration_channel==='online'?'Online':($r->campus_registered??''),$r->campus_study?:'Other',
                    $r->current_grade??'',$award,$r->seat_no??'',$r->phone_number??'',$r->telegram_number??'']
                    :[++$number,$r->seat_no??'',$r->student_name,$r->gender,$r->school_name??'',$r->grade_contest,$award];
                $lines=1;
                foreach($values as $i=>$value)$lines=max($lines,(int)ceil(mb_strlen((string)$value)/$capacities[$i]));
                $students->push(['values'=>$values,'awardTone'=>['gold','silver','bronze'][$this->medalRank((string)$r->award)],'topScorer'=>(bool)$r->top_scorer,'height'=>max($r->top_scorer?8.4:4.8,$lines*3.6+1.2)]);
            }
            $chunks=[];$chunk=collect();$height=0;
            foreach($students as $student){
                // Continuation pages have no logo/title block; use its space for rows.
                // Keep room for the column headers and final committee signature on every page.
                $continuation=count($chunks)>0;
                $rowLimit=$continuation?34:28;
                $heightBudget=$continuation?163.2:134.4;
                if($chunk->isNotEmpty()&&($chunk->count()>=$rowLimit||$height+$student['height']>$heightBudget+.01)){
                    $chunks[]=$chunk;$chunk=collect();$height=0;
                }
                $chunk->push($student);$height+=$student['height'];
            }
            if($chunk->isNotEmpty())$chunks[]=$chunk;
            foreach($chunks as $index=>$chunk)$pages[]=[
                'year'=>$first->year->year,
                'contestDate'=>$first->year->contest_date?->format('F d, Y')??'________________',
                'issueDate'=>$first->year->issue_exam_result_date?->format('F d, Y')??'________________',
                'label'=>$campus?'Campus Study: '.($first->campus_study?:'Other'):'GRADE CONTEST: GRADE '.$first->grade_contest,
                'students'=>$chunk,'total'=>$group->count(),'last'=>$index===count($chunks)-1,'showHeading'=>$index===0,
            ];
        }
        return ['type'=>$type,'title'=>self::TYPES[$type],'headers'=>$headers,'widths'=>$widths,'pages'=>$pages,
            'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    private function compareStudyGrades(string $a,string $b): int
    {
        $normalize=fn($grade)=>preg_replace('/\s+/','',preg_replace('/^GRADE\s*/i','',strtoupper(trim($grade))));
        $a=$normalize($a);$b=$normalize($b);
        $group=fn($grade)=>$grade===''?2:(str_starts_with($grade,'K')?0:1);
        return ($group($a)<=>$group($b))?:strnatcasecmp($a,$b);
    }

    private function medalRank(string $award): ?int
    {
        foreach(['gold','silver','bronze'] as $rank=>$medal)if(preg_match('/\b'.$medal.'\b/i',$award))return $rank;
        return null;
    }

    public function pdf(array $data): string
    {
        $dir=storage_path('app/private/wmi-result-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$dir,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>6,'default_font'=>'dejavusans']);
        $pdf->SetTitle('WMI - '.$data['title']);
        // Browser-only preview framing must not affect mPDF's page measurements.
        $css=explode('.result-preview',file_get_contents(resource_path('css/pages/wmi-result-report.css')),2)[0];
        $pdf->WriteHTML(preg_replace('/@page\s*\{[^}]*\}/','',$css),\Mpdf\HTMLParserMode::HEADER_CSS);
        // Keep repeated base64 logos out of the HTML parser input.
        foreach(['schoolLogo','wmiLogo'] as $key){
            if(!empty($data[$key])&&preg_match('~^data:image/[\w.+-]+;base64,(.+)$~s',$data[$key],$match)){
                $bytes=base64_decode($match[1],true);
                if($bytes!==false){$pdf->imageVars[$key]=$bytes;$data[$key]='var:'.$key;}
            }
        }
        // mPDF does not round inline span backgrounds. Rasterize only the small badges
        // at high resolution; the report text and tables remain native PDF content.
        $data['pdfBadges']=[];
        foreach($data['pages'] as $page)foreach($page['students'] as $student){
            $label=(string)$student['values'][$data['type']==='campus'?7:6];
            foreach([[$label,$student['awardTone']],...($student['topScorer']?[['TOP SCORER','top']]:[])] as [$text,$tone]){
                $key=hash('sha256',$tone.':'.$text);
                if(isset($data['pdfBadges'][$key]))continue;
                $badge=$this->pdfBadge($text,$tone,$data['type']==='campus');
                $pdf->imageVars[$key]=$badge['bytes'];
                $data['pdfBadges'][$key]=['src'=>'var:'.$key,'width'=>$badge['width'],'height'=>$badge['height']];
            }
        }
        // Render complete physical pages separately instead of exceeding PCRE's HTML limit.
        foreach($data['pages']?:[null] as $index=>$page){
            if($index)$pdf->AddPage();
            $pdf->WriteHTML(view('wmi.result-report-print',array_replace($data,['pdfExport'=>true,'pages'=>$page?[$page]:[]]))->render());
        }
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }

    private function pdfBadge(string $text,string $tone,bool $campus): array
    {
        $colors=match($tone){
            'silver'=>['edf0f5','bdc7d5','4f6075'],
            'bronze'=>['fae8d9','d6ae90','87512c'],
            'top'=>['fff0bd','dfbd60','79530d'],
            default=>['fff2c7','d5b85c','765410'],
        };
        $font=base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans-Bold.ttf');
        $size=($tone==='top'?6.5:($campus?7:8))*4;
        $bounds=imagettfbbox($size,0,$font,$text);
        $textWidth=$bounds[2]-$bounds[0];$textHeight=$bounds[1]-$bounds[7];
        $width=$textWidth+36;$height=$textHeight+14;$radius=(int)floor($height/2);
        $image=imagecreatetruecolor($width,$height);
        imagealphablending($image,false);imagesavealpha($image,true);
        imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
        $color=fn($hex)=>imagecolorallocate($image,hexdec(substr($hex,0,2)),hexdec(substr($hex,2,2)),hexdec(substr($hex,4,2)));
        $pill=function(int $inset,int $fill)use($image,$width,$height,$radius){
            $r=$radius-$inset;$diameter=$r*2;
            imagefilledrectangle($image,$radius,$inset,$width-$radius-1,$height-$inset-1,$fill);
            imagefilledellipse($image,$radius,$radius,$diameter,$diameter,$fill);
            imagefilledellipse($image,$width-$radius-1,$radius,$diameter,$diameter,$fill);
        };
        $pill(0,$color($colors[1]));$pill(2,$color($colors[0]));
        imagealphablending($image,true);
        imagettftext($image,$size,0,18-$bounds[0],7-$bounds[7],$color($colors[2]),$font,$text);
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        return ['bytes'=>$bytes,'width'=>min($campus?22:30,$width/15.118),'height'=>$height/15.118];
    }

    public function xlsx(array $data): string
    {
        $rows=[];$merges=[];$images=[];$breaks=[];$campus=$data['type']==='campus';
        $widths=$campus?[6,29,8,33,11,10,8,14,9,14,14]:[7,10,36,10,48,12,18];
        $col=fn($n)=>chr(64+$n);
        $last=$col(count($widths));$beforeLast=$col(count($widths)-1);
        $cell=fn($value,$style=3)=>['value'=>$value,'style'=>$style];
        foreach($data['pages'] as $page){
            $start=count($rows)+1;
            if($page['showHeading']){
            foreach(['RESULT OF WMI '.$page['year'].' PRELIMINARY ROUND - CAMBODIA','CONTEST DATE: '.strtoupper($page['contestDate']),$page['label']] as $index=>$heading){
                $rows[]=['height'=>$index===0?27:22,'cells'=>[null,$cell($heading,$index===0?1:11)]];
                $merges[]='B'.count($rows).':'.$beforeLast.count($rows);
            }
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>64,'height'=>78];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>count($widths)-1,'width'=>78,'height'=>78];
            }
            $rows[]=['height'=>30,'cells'=>array_map(fn($value)=>$cell($value,16),$data['headers'])];
            foreach($page['students'] as $index=>$student){
                $cells=[];
                foreach($student['values'] as $i=>$value){
                    $left=$campus?in_array($i,[1,3]):$i===2;
                    if($i===($campus?7:6)&&$student['topScorer'])$value.="\nTOP SCORER";
                    $cells[]=$cell($value,$index%2?($left?14:13):($left?4:3));
                }
                $rows[]=['height'=>max(14,ceil($student['height']*72/25.4)),'cells'=>$cells];
            }
            if($page['last']){
                $signatureStart=$campus?'H':'F';$totalEnd=$campus?'G':'E';
                $cells=[$cell($page['total'].' students',0)];
                $cells[$campus?7:5]=$cell('DATE: '.strtoupper($page['issueDate'])."\nWMI ORGANIZING COMMITTEE",11);
                $rows[]=['height'=>38,'cells'=>$cells];$r=count($rows);
                $merges[]='A'.$r.':'.$totalEnd.$r;$merges[]=$signatureStart.$r.':'.$last.$r;
            }
            $breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>30,'cells'=>[$cell('No saved results match the selected filters.',0)]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,$widths,$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-result-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot create result workbook.');
            $sheet=WmiReportSpreadsheet::worksheet($zip->getFromName('xl/worksheets/sheet1.xml'),6);
            array_pop($breaks);$xml='';foreach($breaks as $row)$xml.='<brk id="'.$row.'" max="16383" man="1"/>';
            if($xml)$sheet=preg_replace('~(?=<drawing\b|</worksheet>)~','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks>',$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            $styles=new \DOMDocument;$styles->loadXML(WmiReportSpreadsheet::styles($zip->getFromName('xl/styles.xml'),false,true));
            foreach($styles->getElementsByTagName('font') as $index=>$font)$font->getElementsByTagName('sz')->item(0)->setAttribute('val',match($index){1=>'13',6=>'11',default=>$campus?'8':'9'});
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$zip->getFromName('xl/workbook.xml'));
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record',$data['title'],$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
