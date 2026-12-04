<?php
namespace App\Services;
use App\Support\G9CandidateReport;
use DOMDocument;
use DOMXPath;
use ZipArchive;

class G12ExamLanguageMoeysWorkbook
{
    protected string $module='g12';
    protected ?string $templatePath=null;
    protected int $sheetNumber=1;
    protected bool $compactRows=false;
    protected ?int $listStartRow=null;
    protected $contextEnrollment=null;
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    protected function xml(string $xml): array{$doc=new DOMDocument;$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('s',self::NS);return [$doc,$xp];}
    protected function put($doc,$xp,string $ref,$value): void
    {
        $cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);
        if(!$cell){
            preg_match('/^([A-Z]+)(\d+)$/',$ref,$match);$rn=$match[2];$row=$xp->query('//s:row[@r="'.$rn.'"]')->item(0);
            if(!$row)return;
            $cell=$doc->createElementNS(self::NS,'c');$cell->setAttribute('r',$ref);
            // Excel requires cells in ascending column order. Row 19 in the
            // supplied template begins at D, so B19 must be inserted before D19.
            $columnNumber=static function(string $address): int{$column=0;foreach(str_split(preg_replace('/\d+$/','',$address)) as $letter)$column=$column*26+ord($letter)-64;return $column;};
            $before=null;
            foreach($row->childNodes as $existing)if($existing instanceof \DOMElement&&$existing->localName==='c'&&$columnNumber($existing->getAttribute('r'))>$columnNumber($ref)){$before=$existing;break;}
            $row->insertBefore($cell,$before);
        }
        while($cell->firstChild)$cell->removeChild($cell->firstChild);
        $cell->removeAttribute('t');
        if(is_int($value)||is_float($value)){$node=$doc->createElementNS(self::NS,'v');$node->appendChild($doc->createTextNode((string)$value));$cell->appendChild($node);}
        else{$cell->setAttribute('t','inlineStr');$is=$doc->createElementNS(self::NS,'is');$text=$doc->createElementNS(self::NS,'t');$text->appendChild($doc->createTextNode((string)$value));$is->appendChild($text);$cell->appendChild($is);}
    }
    /** Use the 11pt heading font, retaining the template's other formatting. */
    protected function styleTitle(ZipArchive $zip, DOMXPath $sheetXp, string $ref): void
    {
        $cell=$sheetXp->query('//s:c[@r="'.$ref.'"]')->item(0);
        if(!$cell)return;
        // Some libzip versions cannot read an entry replaced by addFromString
        // until the archive is committed. Body styling has just replaced styles.xml.
        $path=$zip->filename;
        if(!$zip->close()||$zip->open($path)!==true)throw new \RuntimeException('Unable to reopen the MoEYS workbook before formatting its title.');
        [$doc,$xp]=$this->xml($zip->getFromName('xl/styles.xml'));
        $formats=$xp->query('//s:cellXfs')->item(0);
        $fonts=$xp->query('//s:fonts')->item(0);
        $style=$formats->childNodes->item((int)$cell->getAttribute('s'))->cloneNode(true);
        $font=$fonts->childNodes->item((int)$style->getAttribute('fontId'))->cloneNode(true);
        $name=$font->getElementsByTagNameNS(self::NS,'name')->item(0);
        $size=$font->getElementsByTagNameNS(self::NS,'sz')->item(0);
        if($name?->getAttribute('val')==='Khmer OS Muol Light'&&(float)$size?->getAttribute('val')===11.0)return;
        if(!$size){$size=$doc->createElementNS(self::NS,'sz');$font->insertBefore($size,$font->firstChild);}
        $size->setAttribute('val','11');
        if(!$name){$name=$doc->createElementNS(self::NS,'name');$font->appendChild($name);}
        $name->setAttribute('val','Khmer OS Muol Light');
        $style->setAttribute('fontId',(string)$fonts->childNodes->length);
        $fonts->appendChild($font);$fonts->setAttribute('count',(string)$fonts->childNodes->length);
        $style->setAttribute('applyFont','1');
        $cell->setAttribute('s',(string)$formats->childNodes->length);
        $formats->appendChild($style);$formats->setAttribute('count',(string)$formats->childNodes->length);
        $zip->addFromString('xl/styles.xml',$doc->saveXML());
    }
    public function generate($rows,string $year,string $stream,string $language='khmer'): string
    {
        $grade=$this->module==='g9'?9:12;$start=$this->listStartRow??($grade===9?7:8);$footer=$start+22;
        $rows=$rows->sortBy(fn($enrollment)=>trim((string)$enrollment->student->full_name_kh),SORT_STRING)->values();
        $path=tempnam(sys_get_temp_dir(),$this->module.'-moeys-');copy($this->templatePath??resource_path('templates/'.$this->module.'-exam-language-moeys.xlsx'),$path);
        try{
            $zip=new ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Cannot open MoEYS template.');
            [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet'.$this->sheetNumber.'.xml'));
            [$styleDoc,$styleXp]=$this->xml($zip->getFromName('xl/styles.xml'));
            $formats=$styleXp->query('//s:cellXfs')->item(0);
            $bodyStyle=$formats->childNodes->item(1)->cloneNode(true);
            $bodyStyle->setAttribute('fontId','1');$bodyStyle->setAttribute('applyFont','1');
            $bodyStyleId=$formats->childNodes->length;$formats->appendChild($bodyStyle);$formats->setAttribute('count',(string)$formats->childNodes->length);
            $centerStyle=$bodyStyle->cloneNode(true);
            $alignment=$centerStyle->getElementsByTagNameNS(self::NS,'alignment')->item(0);
            if(!$alignment){$alignment=$styleDoc->createElementNS(self::NS,'alignment');$centerStyle->appendChild($alignment);}
            $alignment->setAttribute('horizontal','center');$alignment->setAttribute('vertical','center');$centerStyle->setAttribute('applyAlignment','1');
            $centerStyleId=$formats->childNodes->length;$formats->appendChild($centerStyle);$formats->setAttribute('count',(string)$formats->childNodes->length);
            $zip->addFromString('xl/styles.xml',$styleDoc->saveXML());
            $data=$xp->query('//s:sheetData')->item(0);$prototype=$xp->query('//s:row[@r="'.$start.'"]')->item(0)->cloneNode(true);
            $count=$this->compactRows?$rows->count():max(21,$rows->count());$shift=$count-21;
            $footers=[];
            foreach(iterator_to_array($xp->query('//s:sheetData/s:row[number(@r)>='.$start.']')) as $row){if((int)$row->getAttribute('r')>=$footer)$footers[]=$row->cloneNode(true);$data->removeChild($row);}
            for($i=0;$i<$count;$i++){
                $rn=$i+$start;$r=$prototype->cloneNode(true);$r->setAttribute('r',(string)$rn);
                foreach($r->childNodes as $cell)if($cell instanceof \DOMElement&&$cell->localName==='c'){
                    $cell->setAttribute('r',preg_replace('/\d+$/',(string)$rn,$cell->getAttribute('r')));
                    if(preg_match('/^[BC]\d+$/',$cell->getAttribute('r')))$cell->setAttribute('s',(string)$bodyStyleId);
                    if(preg_match('/^[ACDE]\d+$/',$cell->getAttribute('r')))$cell->setAttribute('s',(string)$centerStyleId);
                }
                $data->appendChild($r);$e=$rows->values()->get($i);
                $gender=$e?match(mb_strtolower(trim((string)$e->student->gender))){'male','m','ប្រុស'=>'ប','female','f','ស្រី'=>'ស',default=>''}:'';
                $class=$e?preg_replace('/^(?:GRADE\s*|G)?'.$grade.'\s*[-_]?\s*/i','',trim((string)$e->schoolClass?->class_name)):'';
                $values=$e?[$i+1,$e->student->full_name_kh,$gender,$e->student->date_of_birth?->format('d/m/Y')??'',$class,'']:array_fill(0,6,'');
                foreach($values as $ci=>$value)$this->put($doc,$xp,chr(65+$ci).$rn,$value??'');
            }
            foreach($footers as $r){$rn=(int)$r->getAttribute('r')+$shift;$r->setAttribute('r',(string)$rn);foreach($r->childNodes as $cell)if($cell instanceof \DOMElement&&$cell->localName==='c')$cell->setAttribute('r',preg_replace('/\d+$/',(string)$rn,$cell->getAttribute('r')));$data->appendChild($r);}
            foreach($xp->query('//s:mergeCell') as $merge)if(preg_match('/^C(\d+):F(\d+)$/',$merge->getAttribute('ref'),$m))$merge->setAttribute('ref','C'.((int)$m[1]+$shift).':F'.((int)$m[2]+$shift));
            $context=$rows->first()??$this->contextEnrollment;
            $campus=$context->campus;
            // Remove the sample district; use the selected campus's recorded district.
            $district=trim((string)$campus?->addressDistrict?->district_name_kh);
            if($district!==''&&!preg_match('/^(ខណ្ឌ|ស្រុក|ក្រុង)/u',$district))$district='ខណ្ឌ'.$district;
            $this->put($doc,$xp,'A3',$district);
            $campusName=preg_replace('/^(?:សាខា\s*)+/u','',trim((string)($campus?->campus_name_kh?:$campus?->campus_name_en)));
            $campusName=preg_replace('/^បឹងត្របែក\s*[៣3]$/u','បឹងត្របែក',$campusName);
            $campusName=preg_replace('/^ចំការដូង\s*[១1]$/u','ចំការដូង',$campusName);
            $schoolName=preg_replace('/\s*សាខា.*$/u','',trim((string)($campus?->school_name_kh?:'វិទ្យាល័យ វេស្ទើនអន្តរជាតិ')));
            if($grade===12)$schoolName='វិទ្យាល័យ វេស្ទើនអន្តរជាតិ';
            $this->put($doc,$xp,'A4',$schoolName.' សាខា'.$campusName.($language==='english'?' (អង់គ្លេស)':''));
            if($grade===12)$this->put($doc,$xp,'A5',$stream==='science'?'ថ្នាក់វិទ្យាសាស្ត្រ':'ថ្នាក់វិទ្យាសាស្ត្រសង្គម');
            $this->put($doc,$xp,'A'.($start-2),'បញ្ជីឈ្មោះសិស្សថ្នាក់ទី'.G9CandidateReport::digits((string)$grade).' ចំណេះទូទៅ សម្រាប់ឆ្នាំសិក្សា '.G9CandidateReport::digits($year));
            $signoff=app(ExamLanguageSignoffs::class)->get($this->module,(int)$context->academic_year_id,(int)$context->campus_id);
            $dates=!empty($signoff['approved_date'])
                ?app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines($signoff['approved_date'],$campus)
                :['ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........','ធ្វើនៅ.......... ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........'];
            $this->put($doc,$xp,'C'.($footer+$shift),$dates[0]);
            $this->put($doc,$xp,'C'.($footer+1+$shift),$dates[1]);
            $xp->query('//s:dimension')->item(0)->setAttribute('ref','A1:F'.($footer+2+$shift));
            $this->styleTitle($zip,$xp,$grade===9?'A5':'A6');
            $zip->addFromString('xl/worksheets/sheet'.$this->sheetNumber.'.xml',$doc->saveXML());
            $this->repeatPrintHeader($zip,$start-1);
            \App\Support\ExcelTemplateCompatibility::clean($zip);$zip->close();return file_get_contents($path);
        }finally{unlink($path);}
    }

    protected function repeatPrintHeader(ZipArchive $zip,int $headerRow): void
    {
        [$doc,$xp]=$this->xml($zip->getFromName('xl/workbook.xml'));
        $sheetIndex=$this->sheetNumber-1;
        $sheet=$xp->query('//s:sheets/s:sheet')->item($sheetIndex);
        $names=$xp->query('/s:workbook/s:definedNames')->item(0);
        if(!$names){
            $names=$doc->createElementNS(self::NS,'definedNames');
            $before=$xp->query('/s:workbook/*[self::s:calcPr or self::s:oleSize or self::s:customWorkbookViews or self::s:pivotCaches or self::s:smartTagPr or self::s:smartTagTypes or self::s:webPublishing or self::s:fileRecoveryPr or self::s:webPublishObjects or self::s:extLst]')->item(0);
            $doc->documentElement->insertBefore($names,$before);
        }
        foreach(iterator_to_array($xp->query('/s:workbook/s:definedNames/s:definedName[@name="_xlnm.Print_Titles"]')) as $name){
            if((int)$name->getAttribute('localSheetId')===$sheetIndex)$names->removeChild($name);
        }
        $name=$doc->createElementNS(self::NS,'definedName');
        $name->setAttribute('name','_xlnm.Print_Titles');$name->setAttribute('localSheetId',(string)$sheetIndex);
        $name->appendChild($doc->createTextNode("'".str_replace("'","''",$sheet->getAttribute('name'))."'!\$".$headerRow.':$'.$headerRow));
        $names->appendChild($name);
        $zip->addFromString('xl/workbook.xml',$doc->saveXML());
    }
}
