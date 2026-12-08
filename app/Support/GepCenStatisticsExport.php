<?php
namespace App\Support;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Template-matched CEN workbook. The stored layout contains styles and blank headers only. */
class GepCenStatisticsExport
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    protected array $layout;

    public function xlsx(array $data): string
    {
        $this->layout=json_decode(file_get_contents(resource_path('report-templates/gep/cen-statistics-layout.json')),true,512,JSON_THROW_ON_ERROR);
        $sheets=[['name'=>'Statistics',...$this->statistics($data)]];$used=['statistics'];
        foreach($data['campusRows'] as $campus){
            $campusId=$campus['rows'][0]['campus_id'];
            $records=$data['listRecords']->where('campus_id',$campusId)->sort(function($a,$b){
                $order=($a->level?->sort_order??0)<=>($b->level?->sort_order??0);
                if($order)return $order;
                foreach([[$a->level?->level_name,$b->level?->level_name],[$a->schoolClass?->class_name,$b->schoolClass?->class_name],[$a->group?->group_code,$b->group?->group_code],[$a->classType?->type_name,$b->classType?->type_name],[$a->gepStudent->profile['full_name_en']??'',$b->gepStudent->profile['full_name_en']??'']] as [$left,$right]){
                    if($comparison=strnatcasecmp((string)$left,(string)$right))return $comparison;
                }
                return $a->id<=>$b->id;
            })->values();
            $name=trim(str_replace(['\\','/',':','?','*','[',']'], ' ', $campus['name'])," '\t\n\r");$name=mb_substr($name?:'Campus',0,31);$base=$name;$suffix=1;
            while(in_array(mb_strtolower($name),$used,true)){$tail=' '.++$suffix;$name=mb_substr($base,0,31-mb_strlen($tail)).$tail;}
            $used[]=mb_strtolower($name);
            $sheets[]=['name'=>$name,...$this->roster($data,$campus['name'],$records)];
        }
        return $this->package($data,$sheets);
    }

    protected function package(array $data,array $sheets): string
    {
        $base=app(AttendanceRecordExport::class)->tableXlsx('','',[''],[],[10],$data['logo']);
        $path=tempnam(sys_get_temp_dir(),'gep-cen-');file_put_contents($path,$base);$zip=new ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot open the CEN report workbook.');
            $zip->addFromString('xl/styles.xml',$this->layout['styles']);$zip->addFromString('xl/theme/theme1.xml',$this->layout['theme']);
            $workbook='<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><sheets>';
            $relationships='<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';$defined='';
            $types=new DOMDocument;$types->loadXML($zip->getFromName('[Content_Types].xml'));
            $addType=function($part,$type)use($types){
                $node=$types->createElementNS($types->documentElement->namespaceURI,'Override');$node->setAttribute('PartName',$part);$node->setAttribute('ContentType',$type);$types->documentElement->appendChild($node);
            };
            foreach($sheets as $index=>$sheet){
                $id=$index+1;$name=$this->escape($sheet['name']);$quoted="'".str_replace("'","''",$sheet['name'])."'";
                $workbook.='<sheet name="'.$name.'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
                $relationships.='<Relationship Id="rId'.$id.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
                $defined.='<definedName name="_xlnm.Print_Area" localSheetId="'.$index.'">'.$this->escape($quoted.'!$A$1:$'.$sheet['lastColumn'].'$'.$sheet['lastRow']).'</definedName>';
                $defined.='<definedName name="_xlnm.Print_Titles" localSheetId="'.$index.'">'.$this->escape($quoted.'!$1:$'.$sheet['headerRows']).'</definedName>';
                $zip->addFromString('xl/worksheets/sheet'.$id.'.xml',$sheet['xml']);
                if($id>1){
                    $addType('/xl/worksheets/sheet'.$id.'.xml','application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
                    if($data['logo']){
                        $zip->addFromString('xl/worksheets/_rels/sheet'.$id.'.xml.rels',str_replace('drawing1.xml','drawing'.$id.'.xml',$zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels')));
                        $zip->addFromString('xl/drawings/drawing'.$id.'.xml',$zip->getFromName('xl/drawings/drawing1.xml'));
                        $zip->addFromString('xl/drawings/_rels/drawing'.$id.'.xml.rels',$zip->getFromName('xl/drawings/_rels/drawing1.xml.rels'));
                        $addType('/xl/drawings/drawing'.$id.'.xml','application/vnd.openxmlformats-officedocument.drawing+xml');
                    }
                }
            }
            $id=count($sheets)+1;
            $relationships.='<Relationship Id="rId'.$id.'" Type="'.self::REL.'/styles" Target="styles.xml"/><Relationship Id="rId'.($id+1).'" Type="'.self::REL.'/theme" Target="theme/theme1.xml"/></Relationships>';
            $workbook.='</sheets><definedNames>'.$defined.'</definedNames><calcPr calcMode="autoNoTable" fullCalcOnLoad="1" forceFullCalc="1" iterate="1" iterateCount="100" iterateDelta="0.001"/></workbook>';
            $addType('/xl/theme/theme1.xml','application/vnd.openxmlformats-officedocument.theme+xml');
            $zip->addFromString('[Content_Types].xml',$types->saveXML());$zip->addFromString('xl/workbook.xml',$workbook);$zip->addFromString('xl/_rels/workbook.xml.rels',$relationships);
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }

    private function statistics(array $data): array
    {
        $layout=$this->layout['statistics'];$rows='';$merges=$layout['merges'];$rn=9;$subtotals=[];
        $keys=['m_total','m_female','a_total','a_female','e_total','e_female','total','female','old','new','monthly','cumulative'];
        foreach($data['campusRows'] as $campus){
            $rows.=$this->row(++$rn,[$campus['name']],$layout['sectionStyles'],$layout['sectionHeight']);$merges[]='A'.$rn.':P'.$rn;$first=$rn+1;
            foreach($campus['rows'] as $i=>$record){
                $counts=$record['counts'];$values=[$i+1,$record['level']];
                foreach($keys as $key)$values[]=$counts[$key];
                $values[]=$record['campus'];$values[]='';++$rn;
                $values[8]=['formula'=>'SUM(C'.$rn.',E'.$rn.',G'.$rn.')','value'=>$counts['total']];
                $values[9]=['formula'=>'SUM(D'.$rn.',F'.$rn.',H'.$rn.')','value'=>$counts['female']];
                foreach(['m','a','e'] as $iGroup=>$group)if($counts[$group.'_total']===0){$values[2+$iGroup*2]='';$values[3+$iGroup*2]='';}
                $rows.=$this->row($rn,$values,$layout['bodyStyles'],$layout['bodyHeight']);
            }
            $last=$rn;$values=['S. Total',''];++$rn;
            foreach($keys as $index=>$key){$col=chr(67+$index);$values[]=['formula'=>$last>=$first?'SUM('.$col.$first.':'.$col.$last.')':'SUM(0)','value'=>$campus['counts'][$key]];}
            $values[]='';$values[]='';$rows.=$this->row($rn,$values,$layout['subtotalStyles'],$layout['subtotalHeight']);$merges[]='A'.$rn.':B'.$rn;$subtotals[]=$rn;
        }
        $values=['Grand Total',''];++$rn;
        foreach($keys as $index=>$key){$col=chr(67+$index);$values[]=['formula'=>$subtotals?'SUM('.implode(',',array_map(fn($n)=>$col.$n,$subtotals)).')':'SUM(0)','value'=>$data['grand'][$key]];}
        $values[]='';$values[]='';$rows.=$this->row($rn,$values,$layout['grandStyles'],$layout['grandHeight']);$merges[]='A'.$rn.':B'.$rn;
        $this->appendSignatories($data,$rows,$merges,$rn,16);
        return $this->sheet($layout,['A6'=>$data['title'],'A7'=>$data['termLabel']],$rows,$merges,'P',$rn,9,'landscape',(bool)$data['logo']);
    }

    protected function appendSignatories(array $data,string &$rows,array &$merges,int &$rn,int $columns): void
    {
        $styles=new DOMDocument;$styles->loadXML($this->layout['styles']);$xp=new DOMXPath($styles);$xp->registerNamespace('s',self::NS);
        $formats=$xp->query('//s:cellXfs')->item(0);$format=$formats->childNodes->item(66)->cloneNode(true);
        $format->setAttribute('borderId','0');$format->setAttribute('fillId','0');
        $alignment=$format->getElementsByTagName('alignment')->item(0);
        if(!$alignment){$alignment=$styles->createElementNS(self::NS,'alignment');$format->appendChild($alignment);}
        $alignment->setAttribute('horizontal','center');$alignment->setAttribute('vertical','center');$alignment->setAttribute('wrapText','1');
        $styleId=$formats->childNodes->length;$formats->appendChild($format);$formats->setAttribute('count',(string)$formats->childNodes->length);
        $this->layout['styles']=$styles->saveXML();$cellStyles=[];
        for($column=0;$column<$columns;$column++)$cellStyles[chr(65+$column)]=$styleId;
        foreach(GepStatisticsSignatories::excelRows($data,$columns) as $line){
            $rows.=$this->row(++$rn,$line['values'],$cellStyles,$line['height']);
            foreach($line['merges'] as [$first,$last])$merges[]=chr(65+$first).$rn.':'.chr(65+$last).$rn;
        }
    }

    private function roster(array $data,string $campus,$records): array
    {
        $layout=$this->layout['roster'];$rows='';$rn=7;
        foreach($records as $i=>$record){
            $profile=$record->gepStudent->profile??[];$dob=null;$age='';
            try{if(!empty($profile['date_of_birth']))$dob=CarbonImmutable::createFromFormat('!Y-m-d',$profile['date_of_birth']);}catch(\Throwable){}
            $serial=$dob?(int)CarbonImmutable::parse('1899-12-30')->diffInDays($dob,false):'';
            if($dob && $dob<=CarbonImmutable::today('Asia/Bangkok'))$age=(int)$dob->diffInYears(CarbonImmutable::today('Asia/Bangkok'));
            $gender=match(strtolower(trim($profile['gender']??''))){'female','f'=>'F','male','m'=>'M',default=>''};
            ++$rn;$type=match(strtolower(trim($record->classType?->type_name??''))){'full time','full-time'=>'FT','part time','part-time'=>'PT',default=>$record->classType?->type_name??''};
            $values=[$i+1,$profile['full_name_en']??'',$gender,$serial,['formula'=>'IF(OR(D'.$rn.'="",D'.$rn.'>TODAY()),"",DATEDIF(D'.$rn.',TODAY(),"Y"))','value'=>$age],
                (string)($record->gepStudent->student_identifier?:$record->gepStudent->gep_code),trim(($record->level?->short_name?:$record->level?->level_name).' - '.$record->schoolClass?->class_name,' -'),$record->group?->group_code??'',$type,$record->notes??''];
            $rows.=$this->row($rn,$values,$layout['bodyStyles'],$layout['bodyHeight']);
        }
        if($records->isEmpty())$rows.=$this->row(++$rn,['','No students'], $layout['bodyStyles'],$layout['bodyHeight']);
        $last=$rn;++$rn;$styles=$this->layout['statistics']['subtotalStyles'];
        $rows.=$this->row($rn,['Total Students','','','','',['formula'=>'COUNTA(F8:F'.$last.')','value'=>$records->count()],'','','',''],$styles,22);
        $merges=[...$layout['merges'],'A'.$rn.':E'.$rn];
        return $this->sheet($layout,['A6'=>'Student Name List ('.$campus.')'],$rows,$merges,'J',$rn,7,'portrait',(bool)$data['logo']);
    }

    protected function sheet(array $layout,array $titles,string $rows,array $merges,string $lastColumn,int $lastRow,int $headerRows,string $orientation,bool $logo): array
    {
        $header=new DOMDocument;$header->loadXML('<sheetData xmlns="'.self::NS.'">'.implode('',$layout['header']).'</sheetData>');$xp=new DOMXPath($header);$xp->registerNamespace('s',self::NS);
        foreach($titles as $ref=>$title){$cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);if(!$cell)continue;while($cell->firstChild)$cell->removeChild($cell->firstChild);$cell->setAttribute('t','inlineStr');$is=$header->createElementNS(self::NS,'is');$text=$header->createElementNS(self::NS,'t');$text->appendChild($header->createTextNode($title));$is->appendChild($text);$cell->appendChild($is);}
        $headerXml='';foreach($header->documentElement->childNodes as $row)$headerXml.=$header->saveXML($row);
        $mergeXml=implode('',array_map(fn($ref)=>'<mergeCell ref="'.$ref.'"/>',$merges));
        $xml='<worksheet xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$lastColumn.$lastRow.'"/><sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="'.$headerRows.'" topLeftCell="A'.($headerRows+1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'.$layout['cols'].'<sheetData>'.$headerXml.$rows.'</sheetData><mergeCells count="'.count($merges).'">'.$mergeXml.'</mergeCells><pageMargins left="0.25" right="0.25" top="0.25" bottom="0.25" header="0.1" footer="0.1"/><pageSetup paperSize="9" orientation="'.$orientation.'" fitToWidth="1" fitToHeight="0"/>'.($logo?'<drawing r:id="rId1"/>':'').'</worksheet>';
        return compact('xml','lastColumn','lastRow','headerRows');
    }

    protected function row(int $number,array $values,array $styles,float $height): string
    {
        $xml='<row r="'.$number.'" ht="'.$height.'" customHeight="1">';
        foreach($values as $index=>$value){
            $col=chr(65+$index);$formula=is_array($value)?$value['formula']:null;$cached=is_array($value)?$value['value']:$value;
            $numeric=is_int($cached)||is_float($cached);$xml.='<c r="'.$col.$number.'" s="'.($styles[$col]??66).'"'.(!$numeric?' t="'.($formula?'str':'inlineStr').'"':'').'>';
            if($formula)$xml.='<f>'.$this->escape($formula).'</f>';
            $xml.=$numeric||$formula?'<v>'.$this->escape((string)$cached).'</v>':'<is><t xml:space="preserve">'.$this->escape((string)$cached).'</t></is>';
            $xml.='</c>';
        }
        return $xml.'</row>';
    }

    protected function escape(string $value): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',$value),ENT_XML1|ENT_QUOTES,'UTF-8'); }
}
