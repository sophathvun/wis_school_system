<?php
namespace App\Support;

use Illuminate\Support\Collection;

class WmiRegistrationStatistics
{
    private const GRADES=['K','1','2','3','4','5','6','7','8','9','10','11','12'];

    private function counts(Collection $records): array
    {
        return array_map(fn($grade)=>$records->filter(fn($r)=>(string)$r->grade_contest===$grade)->count(),self::GRADES);
    }

    public function data(Collection $records,string $type): array
    {
        $pages=[];
        foreach($records->groupBy('wmi_year_id')->sort(fn($a,$b)=>$b->first()->year->year<=>$a->first()->year->year) as $yearRecords){
            $rows=[];$centerNumber=0;
            $append=function(string $label,Collection $group)use(&$rows,$type,&$centerNumber){
                $rows[]=['kind'=>'group','label'=>$label];
                $items=$type==='statistics-centers'?$group->groupBy('wmi_exam_center_id')
                    :($label==='WESTERN INTERNATIONAL SCHOOL'?$group->groupBy(fn($r)=>trim((string)$r->campus_study)?:'Unassigned')
                        :($type==='statistics-summary'?collect(['Other'=>$group]):$group->groupBy(fn($r)=>mb_strtoupper(trim($r->school?->name_en??'Unknown school')))));
                $items=$items->sort(function($a,$b)use($type,$label){
                    $name=fn($items)=>$type==='statistics-centers'?$items->first()->center?->name:($label==='WESTERN INTERNATIONAL SCHOOL'?$items->first()->campus_study:($items->first()->school?->name_en??'Unknown school'));
                    return strnatcasecmp((string)$name($a),(string)$name($b));
                });
                $number=0;
                foreach($items as $key=>$itemsRecords){
                    $first=$itemsRecords->first();$name=$type==='statistics-centers'?($first->center?->name??'Unassigned')
                        :($label==='WESTERN INTERNATIONAL SCHOOL'?(trim((string)$first->campus_study)?:'Unassigned'):($type==='statistics-summary'?'Other':($first->school?->name_en??'Unknown school')));
                    $rows[]=['kind'=>'data','number'=>$type==='statistics-centers'?++$centerNumber:++$number,'label'=>$name,'counts'=>$this->counts($itemsRecords),'total'=>$itemsRecords->count()];
                }
                $rows[]=['kind'=>'subtotal','label'=>'Total','counts'=>$this->counts($group),'total'=>$group->count()];
            };
            if($type==='statistics-centers'){
                foreach($yearRecords->groupBy(fn($r)=>trim((string)$r->center?->location)?:'Unassigned')->sortKeys(SORT_NATURAL|SORT_FLAG_CASE) as $location=>$group)$append($location,$group);
            }else{
                $western=$yearRecords->where('student_source','western');$other=$yearRecords->where('student_source','!=','western');
                if($western->isNotEmpty())$append('WESTERN INTERNATIONAL SCHOOL',$western);
                if($other->isNotEmpty())$append('OTHER SCHOOL',$other);
            }
            $rows[]=['kind'=>'grand','label'=>'Grand Total','counts'=>$this->counts($yearRecords),'total'=>$yearRecords->count()];
            $chunks=[];$chunk=[];$used=0;$heading=null;
            foreach($rows as $i=>$row){
                $cost=$row['kind']==='group'||$row['kind']==='grand'?2:max(1,(int)ceil(mb_strlen($row['label'])/44));
                $next=$rows[$i+1]??null;
                $reserve=$row['kind']==='group'?2:($next&&in_array($next['kind'],['subtotal','grand'],true)?2:0);
                // Continuations have no logo/title block. Keep the final totals,
                // Registrar's Office block and page footer within the A4 page.
                if($row['kind']==='grand')$reserve=5;
                elseif(($next['kind']??null)==='grand')$reserve=7;
                elseif(($next['kind']??null)==='subtotal'&&($rows[$i+2]['kind']??null)==='grand')$reserve=8;
                $limit=$type==='statistics-detail'?(($pages||$chunks)?34:26):25;
                if($chunk&&$used+$cost+$reserve>$limit){
                    $chunks[]=$chunk;$chunk=[];$used=0;
                    if($heading&&$row['kind']!=='group'){$chunk[]=['kind'=>'group','label'=>$heading.' (continued)'];$used=2;}
                }
                if($row['kind']==='group')$heading=$row['label'];
                $chunk[]=$row;$used+=$cost;
            }
            if($chunk)$chunks[]=$chunk;
            $summary=WmiRegistrationMetrics::build($yearRecords);
            foreach($chunks as $index=>$chunk)$pages[]=['year'=>$yearRecords->first()->year->year,'total'=>$yearRecords->count(),'summary'=>$summary,'rows'=>$chunk,'last'=>$index===count($chunks)-1];
        }
        return ['type'=>$type,'pages'=>$pages,'grades'=>self::GRADES,'date'=>now('Asia/Phnom_Penh')->format('F d, Y'),
            'columnLabel'=>$type==='statistics-centers'?'Exam Center':($type==='statistics-detail'?'School Name / Campus':'Campus'),
            'schoolLogo'=>app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    public function pdf(array $data): string
    {
        $dir=storage_path('app/private/wmi-registration-pdf');if(!is_dir($dir))mkdir($dir,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$dir,'margin_left'=>5,'margin_right'=>5,'margin_top'=>5,'margin_bottom'=>5,'default_font'=>'dejavusans']);
        $pdf->SetTitle(WmiRegistrationReport::TYPES[$data['type']]);
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/wmi-registration-statistics-pdf.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/wmi-report-summary.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('wmi.registration-statistics-print',$data+['pdfExport'=>true])->render());
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }

    public function xlsx(array $data): string
    {
        $rows=[];$merges=[];$images=[];$breaks=[];$cell=fn($value,$style=3)=>['value'=>$value,'style'=>$style];
        foreach($data['pages'] as $index=>$page){
            $start=count($rows)+1;
            if($data['type']!=='statistics-detail'||$index===0){
            $rows[]=['height'=>45,'cells'=>[null,null,$cell('WMI '.$page['year'].' - Preliminary Round - Cambodia',1)]];$merges[]='C'.$start.':O'.$start;
            $rows[]=['height'=>25,'cells'=>[null,null,$cell('Statistics of Students Who Registered for WMI '.$page['year'],11)]];$merges[]='C'.($start+1).':O'.($start+1);
            if($data['schoolLogo'])$images[]=['src'=>$data['schoolLogo'],'row'=>$start-1,'column'=>0,'width'=>100,'height'=>85];
            $images[]=['src'=>$data['wmiLogo'],'row'=>$start-1,'column'=>15,'width'=>85,'height'=>85];
            [$candidates,$registration,$schools]=WmiRegistrationMetrics::excelCards($page['summary']);
            $cells=array_fill(0,16,null);$cells[0]=$cell($candidates,15);$cells[6]=$cell($registration,15);$cells[11]=$cell($schools,15);
            $rows[]=['height'=>48,'cells'=>$cells];$summaryRow=count($rows);
            foreach(['A:F','G:K','L:P'] as $range){[$from,$to]=explode(':',$range);$merges[]=$from.$summaryRow.':'.$to.$summaryRow;}
            }
            $headers=array_map(fn($text)=>$cell($text,2),['No.',$data['columnLabel'],...array_map(fn($g)=>$g==='K'?'K':'G'.$g,$data['grades']),'Total']);$headers[15]=$cell('Total',12);
            $rows[]=['height'=>28,'cells'=>$headers];
            foreach($page['rows'] as $rowIndex=>$row){
                $number=count($rows)+1;
                if($row['kind']==='group'){
                    $rows[]=['height'=>24,'cells'=>[$cell($row['label'],10)]];$merges[]='A'.$number.':P'.$number;continue;
                }
                $striped=$rowIndex%2===1;
                $style=match($row['kind']){'subtotal'=>10,'grand'=>7,default=>$striped?13:3};
                $cells=[$cell($row['number']??'',$style),$cell($row['label'],$row['kind']==='data'?($striped?14:4):$style)];
                if($row['kind']!=='data'){$cells[0]=$cell($row['label'],$style);$cells[1]=$cell('',$style);$merges[]='A'.$number.':B'.$number;}
                foreach($row['counts'] as $value)$cells[]=$cell($row['kind']==='data'&&$value===0?'':$value,$style);
                $cells[]=$cell($row['total'],$row['kind']==='grand'?12:($row['kind']==='subtotal'?10:2));
                $rows[]=['height'=>$row['kind']==='grand'?28:max(18,14*(int)ceil(mb_strlen($row['label'])/44)),'cells'=>$cells];
            }
            if($page['last']){
                $number=count($rows)+1;$rows[]=['height'=>24,'cells'=>[$cell("Registrar's Office",12)]];$merges[]='A'.$number.':B'.$number;
                $number=count($rows)+1;$rows[]=['height'=>24,'cells'=>[$cell($data['date'],3)]];$merges[]='A'.$number.':B'.$number;
            }
            $number=count($rows)+1;$rows[]=['height'=>22,'cells'=>[$cell('Page '.($index+1).' of '.count($data['pages']).'    Date: '.$data['date'],0)]];$merges[]='A'.$number.':P'.$number;$breaks[]=count($rows);
        }
        if(!$rows)$rows[]=['height'=>30,'cells'=>[$cell('No registrations match the selected filters.',4)]];
        $bytes=app(AttendanceRecordExport::class)->structuredXlsx($rows,$merges,[4.8,39.6,...array_fill(0,13,6.85),10.2],$images);
        $path=tempnam(sys_get_temp_dir(),'wmi-stat-');
        try{
            file_put_contents($path,$bytes);$zip=new \ZipArchive;$zip->open($path);
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');array_pop($breaks);$xml='';
            foreach($breaks as $row)$xml.='<brk id="'.$row.'" max="16383" man="1"/>';
            // SpreadsheetML requires rowBreaks before drawing, even when the XML is well formed.
            if($xml)$sheet=preg_replace('~(?=<drawing\b|</worksheet>)~','<rowBreaks count="'.count($breaks).'" manualBreakCount="'.count($breaks).'">'.$xml.'</rowBreaks>',$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',WmiReportSpreadsheet::worksheet($sheet,5));
            $zip->addFromString('xl/styles.xml',WmiReportSpreadsheet::styles($zip->getFromName('xl/styles.xml'),true));
            $book=preg_replace('~<definedName name="_xlnm.Print_Titles".*?</definedName>~','',$zip->getFromName('xl/workbook.xml'));
            $zip->addFromString('xl/workbook.xml',str_replace('Attendance Record','WMI Statistics',$book));
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
