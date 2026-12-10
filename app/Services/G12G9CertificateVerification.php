<?php
namespace App\Services;

use App\Support\{ExcelTemplateCompatibility,G9CandidateReport};
use ZipArchive;

class G12G9CertificateVerification extends G12ExamLanguageMoeysWorkbook
{
    public const TITLE='បញ្ជីឈ្មោះសិស្សបញ្ជាក់ភាពត្រឹមត្រូវសញ្ញាបត្រទី៩ (MoEYS)';
    public const PROVINCIAL_TITLE='បញ្ជីឈ្មោះសិស្សបញ្ជាក់ភាពត្រឹមត្រូវសញ្ញាបត្រទី៩ មកពីខេត្ត (MoEYS)';
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private function date(?string $date): string
    {
        $date=trim((string)$date);
        if(preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/',$date,$m))$date="$m[3]-$m[2]-$m[1]";
        if(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$date,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]))return "$m[3]/$m[2]/$m[1]";
        return $date;
    }

    public function pages($enrollments,string $year,bool $provincial=false): array
    {
        $examSelections=\App\Models\G12ExamLanguageSelection::whereIn('academic_year_id',$enrollments->pluck('academic_year_id')->unique())
            ->whereIn('student_id',$enrollments->pluck('student_id'))
            ->whereIn('exam_language',['english','khmer'])->get(['academic_year_id','student_id'])
            ->keyBy(fn($selection)=>$selection->academic_year_id.':'.$selection->student_id);
        $enrollments=$enrollments->filter(fn($enrollment)=>$examSelections->has($enrollment->academic_year_id.':'.$enrollment->student_id));
        abort_if($enrollments->isEmpty(),422,'No students with English or Khmer exam language selected match the selected filters.');
        $history=app(G12G9ExamHistory::class)->forEnrollments($enrollments);
        $enrollments=$enrollments->filter(function($enrollment)use($history,$provincial){
            $location=$history[$enrollment->id]??[];
            $kh=trim((string)($location['province_kh']??''));$en=trim((string)($location['province_en']??''));
            $blank=blank($location['province_id']??null)&&$kh===''&&$en==='';
            $phnomPenh=in_array($kh,['រាជធានីភ្នំពេញ','ភ្នំពេញ'],true) || strcasecmp($en,'Phnom Penh')===0;
            return $provincial?!$blank&&!$phnomPenh:$blank||$phnomPenh;
        });
        abort_if($enrollments->isEmpty(),422,$provincial?'No students with a G9 province outside Phnom Penh match the selected filters.':'No students with Phnom Penh or blank G9 Province/City match the selected filters.');
        $examDate=\Illuminate\Support\Facades\DB::table('g12_exam_date_settings')->where('academic_year_id',$enrollments->first()->academic_year_id)->value('exam_date');
        $examSession=$examDate?G9CandidateReport::khmerDate($examDate):'..........';
        return $enrollments->groupBy('campus_id')->map(function($rows)use($history,$year,$examSession,$provincial){
            $context=$rows->first();$campus=$context->campus;
            $school=trim((string)($campus?->school_name_kh?:$campus?->school_name_en));
            $school=preg_replace('/^វិទ្យាល័យ\s*[៖:]\s*/u','',$school);
            $school=trim(preg_replace('/\s*សាខា.*$/u','',$school));
            $branch=trim((string)($campus?->campus_name_kh?:$campus?->campus_name_en));
            $branch=preg_replace('/^(?:សាខា\s*)+/u','',$branch);
            $schoolHeading='វិទ្យាល័យ៖ '.trim($school.($branch!==''?' សាខា'.$branch:''));
            $signoff=app(ExamLanguageSignoffs::class)->get('g12',(int)$context->academic_year_id,(int)$context->campus_id);
            $dates=!empty($signoff['approved_date'])?app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines($signoff['approved_date'],$campus):['ថ្ងៃ.......... ខែ.......... ឆ្នាំ..........','ធ្វើនៅ.......... ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........'];
            $records=$rows->sortBy(fn($e)=>trim((string)$e->student->full_name_kh),SORT_STRING)->values()->map(function($e,$i)use($history,$provincial){
                $h=$history[$e->id]??[];
                $gender=match(mb_strtolower(trim((string)$e->student->gender))){'male','m','ប្រុស'=>'ប','female','f','ស្រី'=>'ស',default=>''};
                return [$i+1,$e->student->full_name_kh??'',$gender,$this->date($e->student->date_of_birth?->format('Y-m-d')),
                    $this->date($h['exam_date']??''),...($provincial?[trim((string)($h['province_kh']?:($h['province_en']??'')))]:[]),$h['exam_center']??'',$h['room_number']??'',$h['seat_number']??'',G12ExamLanguageChoices::classLabel($e->schoolClass?->class_name??'')];
            })->all();
            $female=collect($records)->where(2,'ស')->count();
            return ['report_title'=>$provincial?self::PROVINCIAL_TITLE:self::TITLE,'title_font'=>'moeysheading','verification'=>true,'provincial'=>$provincial,
                'heading'=>['ព្រះរាជាណាចក្រកម្ពុជា','ជាតិ សាសនា ព្រះមហាក្សត្រ','ក្រសួងអប់រំ យុវជន និងកីឡា',
                    'មន្ទីរអប់រំ យុវជន និងកីឡា '.app(\App\Http\Controllers\ReportsController::class)->moeysLocation($campus),
                    $schoolHeading,
                    'បញ្ជីរាយនាមបេក្ខជនបញ្ជាក់ភាពត្រឹមត្រូវលើវិញ្ញាបនបត្របណ្ដោះអាសន្នមធ្យមសិក្សា បឋមភូមិ'.($provincial?' (សិស្សតាមខេត្ត)':'')."\nសម្រាប់ការប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិ សម័យប្រឡង៖ ".$examSession],
                'headers'=>['ល.រ','គោត្តនាម និង នាម','ភេទ','ថ្ងៃខែឆ្នាំកំណើត','សម័យប្រឡង',...($provincial?['ខេត្ត']:[]),'មណ្ឌលប្រឡង','លេខបន្ទប់','លេខតុ','ផ្សេងៗ'],
                'widths'=>$provincial?[4,16,4,11,11,12,23,7,5,7]:[4,17,4,12,12,32,7,5,7],'rows'=>$records,
                'summary'=>'- បញ្ឈប់បញ្ជីត្រឹមចំនួន ៖ '.G9CandidateReport::digits((string)count($records)).' នាក់ ស្រី ៖ '.G9CandidateReport::digits((string)$female).' នាក់',
                'footer'=>[...$dates,'នាយកសាលា']];
        })->values()->all();
    }

    public function excel(array $pages): string
    {
        $provincial=$pages[0]['provincial']??false;
        $lastColumn=$provincial?'J':'I';$mottoColumn=$provincial?'H':'G';$centerColumn=$provincial?'G':'F';$roomColumn=$provincial?'H':'G';
        $path=tempnam(sys_get_temp_dir(),'g12-g9-verify-');
        copy(resource_path('templates/g12-g9-certificate-verification'.($provincial?'-provinces':'').'.xlsx'),$path);
        $zip=new ZipArchive;$opened=false;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot open certificate verification template.');$opened=true;
            [$original,$originalXp]=$this->xml($zip->getFromName('xl/worksheets/sheet1.xml'));
            [$stringsDoc]=$this->xml($zip->getFromName('xl/sharedStrings.xml'));
            $strings=[];foreach($stringsDoc->getElementsByTagName('si') as $si)$strings[]=$si->textContent;
            // Inline the template headings; discard every sample student and cached formula.
            foreach(iterator_to_array($originalXp->query('//s:c[@t="s"]')) as $cell){
                $this->put($original,$originalXp,$cell->getAttribute('r'),$strings[(int)$cell->textContent]??'');
            }
            $data=$originalXp->query('//s:sheetData')->item(0);
            $prototype=$originalXp->query('//s:row[@r="7"]')->item(0)->cloneNode(true);
            [$styles,$stylesXp]=$this->xml($zip->getFromName('xl/styles.xml'));
            $formats=$stylesXp->query('//s:cellXfs')->item(0);
            $centerCell=$originalXp->query('//s:c[@r="'.$centerColumn.'7"]')->item(0);
            $centerStyle=$formats->childNodes->item((int)$centerCell->getAttribute('s'))->cloneNode(true);
            $alignment=$centerStyle->getElementsByTagNameNS(self::NS,'alignment')->item(0);
            if(!$alignment){$alignment=$styles->createElementNS(self::NS,'alignment');$centerStyle->appendChild($alignment);}
            $alignment->setAttribute('wrapText','0');$alignment->setAttribute('shrinkToFit','1');$alignment->setAttribute('horizontal','left');
            $centerStyle->setAttribute('applyAlignment','1');$centerStyleId=$formats->childNodes->length;
            $formats->appendChild($centerStyle);$formats->setAttribute('count',(string)$formats->childNodes->length);
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $header=$originalXp->query('//s:c[@r="'.$roomColumn.'6"]')->item(0);
            $headerStyle=$formats->childNodes->item((int)$header->getAttribute('s'))->cloneNode(true);
            $headerAlignment=$headerStyle->getElementsByTagNameNS(self::NS,'alignment')->item(0);
            if(!$headerAlignment){$headerAlignment=$styles->createElementNS(self::NS,'alignment');$headerStyle->appendChild($headerAlignment);}
            $headerAlignment->setAttribute('wrapText','0');$headerAlignment->setAttribute('shrinkToFit','1');
            $headerStyle->setAttribute('applyAlignment','1');$header->setAttribute('s',(string)$formats->childNodes->length);
            $formats->appendChild($headerStyle);$formats->setAttribute('count',(string)$formats->childNodes->length);
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            foreach(iterator_to_array($originalXp->query('//s:sheetData/s:row[number(@r)>6]')) as $row)$data->removeChild($row);
            foreach(iterator_to_array($originalXp->query('//s:mergeCell')) as $merge){
                preg_match('/^[A-Z]+(\d+)/',$merge->getAttribute('ref'),$match);
                if((int)($match[1]??0)>6)$merge->parentNode->removeChild($merge);
            }
            $merges=$originalXp->query('//s:mergeCells')->item(0);
            $last=6;
            foreach($pages as $pi=>$page){
                if($pi){
                    // A separate sheet per campus keeps each campus's heading and numbering.
                    throw new \LogicException('Export one campus per workbook.');
                }
                foreach([$mottoColumn.'1'=>$page['heading'][0],$mottoColumn.'2'=>$page['heading'][1],'A2'=>$page['heading'][2],'A3'=>$page['heading'][3],'A4'=>$page['heading'][4],'A5'=>$page['heading'][5]] as $ref=>$value)$this->put($original,$originalXp,$ref,$value);
                $titleRow=$originalXp->query('//s:row[@r="5"]')->item(0);$titleRow->setAttribute('ht','54');$titleRow->setAttribute('customHeight','1');
                foreach($page['rows'] as $values){
                    $last++;$row=$prototype->cloneNode(true);$row->setAttribute('r',(string)$last);$row->setAttribute('ht','30');$row->setAttribute('customHeight','1');
                    foreach($row->getElementsByTagName('c') as $cell){$cell->setAttribute('r',preg_replace('/\d+$/',(string)$last,$cell->getAttribute('r')));}
                    $data->appendChild($row);
                    foreach($values as $ci=>$value)$this->put($original,$originalXp,chr(65+$ci).$last,$value);
                    $originalXp->query('//s:c[@r="'.$centerColumn.$last.'"]')->item(0)->setAttribute('s',(string)$centerStyleId);
                }
                foreach([$page['summary'],...$page['footer']] as $fi=>$value){
                    $last++;$row=$original->createElementNS(self::NS,'row');$row->setAttribute('r',(string)$last);$row->setAttribute('ht','27');$row->setAttribute('customHeight','1');$data->appendChild($row);
                    $col=$fi===0?'A':$centerColumn;$this->put($original,$originalXp,$col.$last,$value);
                    $cell=$originalXp->query('//s:c[@r="'.$col.$last.'"]')->item(0);$cell->setAttribute('s',(string)($fi===0?($provincial?17:16):($fi===3?($provincial?11:10):($provincial?16:15))));
                    $merge=$original->createElementNS(self::NS,'mergeCell');$merge->setAttribute('ref',$col.$last.':'.$lastColumn.$last);$merges->appendChild($merge);
                }
            }
            $merges->setAttribute('count',(string)$merges->childNodes->length);
            $originalXp->query('//s:dimension')->item(0)->setAttribute('ref','A1:'.$lastColumn.$last);
            foreach(iterator_to_array($originalXp->query('//s:autoFilter|//s:sortState|//s:rowBreaks|//s:colBreaks')) as $node)$node->parentNode->removeChild($node);
            $setup=$originalXp->query('//s:pageSetup')->item(0);$setup->setAttribute('fitToWidth','1');$setup->setAttribute('fitToHeight','0');$setup->removeAttribute('scale');
            $properties=$originalXp->query('//s:sheetPr')->item(0);
            if(!$properties){$properties=$original->createElementNS(self::NS,'sheetPr');$original->documentElement->insertBefore($properties,$original->documentElement->firstChild);}
            $fit=$originalXp->query('//s:sheetPr/s:pageSetUpPr')->item(0);
            if(!$fit){$fit=$original->createElementNS(self::NS,'pageSetUpPr');$properties->appendChild($fit);}
            $fit->setAttribute('fitToPage','1');
            foreach(['A2','A3',$centerColumn.$last] as $ref)$this->styleTitle($zip,$originalXp,$ref);
            $zip->addFromString('xl/worksheets/sheet1.xml',$original->saveXML());
            $zip->addFromString('xl/sharedStrings.xml','<?xml version="1.0" encoding="UTF-8"?><sst xmlns="'.self::NS.'" count="0" uniqueCount="0"/>');
            $this->repeatPrintHeader($zip,6);
            if(!$zip->close()||$zip->open($path)!==true)throw new \RuntimeException('Cannot finalize certificate verification workbook.');
            // Remove the sample print/filter ranges; print every generated row.
            [$workbook,$xp]=$this->xml($zip->getFromName('xl/workbook.xml'));
            foreach(iterator_to_array($xp->query('//s:definedName[@name="_xlnm._FilterDatabase" or @name="_xlnm.Print_Area"]')) as $node)$node->parentNode->removeChild($node);
            $area=$workbook->createElementNS(self::NS,'definedName');$area->setAttribute('name','_xlnm.Print_Area');$area->setAttribute('localSheetId','0');
            $sheetName=$xp->query('//s:sheets/s:sheet')->item(0)->getAttribute('name');
            $area->appendChild($workbook->createTextNode("'".str_replace("'","''",$sheetName)."'!\$A\$1:\$".$lastColumn.'$'.$last));
            $xp->query('//s:definedNames')->item(0)->appendChild($area);
            $zip->addFromString('xl/workbook.xml',$workbook->saveXML());
            // All sample formulas have been replaced with report values. Excel
            // repairs a calculation chain that still points to those old cells.
            $zip->deleteName('xl/calcChain.xml');
            foreach(['xl/_rels/workbook.xml.rels','[Content_Types].xml'] as $part){
                [$document]=$this->xml($zip->getFromName($part));
                foreach(iterator_to_array($document->documentElement->childNodes) as $node){
                    if(!$node instanceof \DOMElement)continue;
                    if(str_ends_with($node->getAttribute('Type'),'/calcChain') || $node->getAttribute('PartName')==='/xl/calcChain.xml')$node->parentNode->removeChild($node);
                }
                $zip->addFromString($part,$document->saveXML());
            }
            ExcelTemplateCompatibility::clean($zip);$zip->close();$opened=false;
            return file_get_contents($path);
        }finally{if($opened)$zip->close();unlink($path);}
    }
}
