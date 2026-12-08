<?php
namespace App\Support;

use DOMDocument;
use DOMXPath;
use ZipArchive;

class GepStatisticsDetailExport
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function xlsx(array $data): string
    {
        $headers=['No.','Level','Class Type','Group M','','Group A','','Group E','','Grand Total','','Old','New',"Monthly\nDrop-Out","Cumulative\nDrop-Out",'Payment','','Campus'];
        $bytes=app(AttendanceRecordExport::class)->tableXlsx($data['title'],$data['termLabel'],$headers,[],[6,24,10,10,10,10,10,10,10,12,10,10,10,14,16,10,10,12],$data['logo']);
        $path=tempnam(sys_get_temp_dir(),'gep-statistics-xlsx-');file_put_contents($path,$bytes);$zip=new ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot open statistics workbook.');
            $styles=new DOMDocument;$styles->loadXML($zip->getFromName('xl/styles.xml'));$sx=new DOMXPath($styles);$sx->registerNamespace('s',self::NS);
            $fills=$sx->query('//s:fills')->item(0);$formats=$sx->query('//s:cellXfs')->item(0);$ids=[];
            foreach(['header'=>'8EB4DF','level'=>'E1E1E1','payment'=>'F9C89B','campus'=>'DCE6BD','section'=>'205B69','grand'=>'EFEFDF'] as $key=>$color){
                $fill=$styles->createElementNS(self::NS,'fill');$pattern=$styles->createElementNS(self::NS,'patternFill');$pattern->setAttribute('patternType','solid');
                $fg=$styles->createElementNS(self::NS,'fgColor');$fg->setAttribute('rgb','FF'.$color);$pattern->appendChild($fg);$fill->appendChild($pattern);
                $fillId=$fills->childNodes->length;$fills->appendChild($fill);
                $xf=$formats->childNodes->item(in_array($key,['header','section','grand'])?2:3)->cloneNode(true);$xf->setAttribute('fillId',(string)$fillId);
                if($key==='section'){
                    $fonts=$sx->query('//s:fonts')->item(0);$font=$fonts->childNodes->item(2)->cloneNode(true);$white=$styles->createElementNS(self::NS,'color');$white->setAttribute('rgb','FFFFFFFF');$font->appendChild($white);
                    $xf->setAttribute('fontId',(string)$fonts->childNodes->length);$fonts->appendChild($font);$fonts->setAttribute('count',(string)$fonts->childNodes->length);
                    $xf->getElementsByTagName('alignment')->item(0)->setAttribute('horizontal','left');
                }
                $ids[$key]=$formats->childNodes->length;$formats->appendChild($xf);
            }
            $fills->setAttribute('count',(string)$fills->childNodes->length);$formats->setAttribute('count',(string)$formats->childNodes->length);
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new DOMXPath($doc);$xp->registerNamespace('s',self::NS);
            $sheetData=$xp->query('//s:sheetData')->item(0);$merges=$xp->query('//s:mergeCells')->item(0);
            foreach(iterator_to_array($xp->query('//s:sheetData/s:row[number(@r)>=4]')) as $row)$sheetData->removeChild($row);
            // The subtitle is the selected term, in 14pt and centered.
            $xp->query('//s:c[@r="A3"]')->item(0)->setAttribute('s','11');
            $rn=3;
            $addRow=function(array $values,array $cellStyles=[],int $height=24)use(&$rn,$doc,$sheetData){
                $rn++;$row=$doc->createElementNS(self::NS,'row');$row->setAttribute('r',(string)$rn);$row->setAttribute('ht',(string)$height);$row->setAttribute('customHeight','1');
                foreach($values as $index=>$value){
                    $cell=$doc->createElementNS(self::NS,'c');$cell->setAttribute('r',chr(65+$index).$rn);$cell->setAttribute('s',(string)($cellStyles[$index]??3));
                    if(is_int($value)){$v=$doc->createElementNS(self::NS,'v');$v->appendChild($doc->createTextNode((string)$value));$cell->appendChild($v);}
                    else{$cell->setAttribute('t','inlineStr');$is=$doc->createElementNS(self::NS,'is');$t=$doc->createElementNS(self::NS,'t');$t->appendChild($doc->createTextNode((string)$value));$is->appendChild($t);$cell->appendChild($is);}
                    $row->appendChild($cell);
                }$sheetData->appendChild($row);
            };
            $merge=function(string $ref)use($doc,$merges){$m=$doc->createElementNS(self::NS,'mergeCell');$m->setAttribute('ref',$ref);$merges->appendChild($m);};
            // Keep numeric cached results for previewers and recalculate when edited in Excel.
            $formula=function(string $ref,string $expression)use($doc,$xp){
                $cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);
                $f=$doc->createElementNS(self::NS,'f');$f->appendChild($doc->createTextNode($expression));
                $cell->insertBefore($f,$cell->firstChild);
            };
            $headerStyles=array_fill(0,18,$ids['header']);$headerStyles[15]=$headerStyles[16]=$ids['payment'];$headerStyles[17]=$ids['campus'];
            $addRow($headers,$headerStyles,30);$second=array_fill(0,18,'');
            foreach([3,5,7,9] as $i){$second[$i]='Total';$second[$i+1]='Female';}$second[15]='Paid';$second[16]='Unpaid';$addRow($second,$headerStyles,24);
            foreach(['A','B','C','L','M','N','O','R'] as $col)$merge($col.'4:'.$col.'5');
            foreach(['D4:E4','F4:G4','H4:I4','J4:K4','P4:Q4'] as $ref)$merge($ref);
            $subtotalRows=[];
            foreach($data['campusRows'] as $campus){
                $addRow([$campus['name']],[$ids['section']],26);$merge('A'.$rn.':R'.$rn);
                $firstDataRow=$rn+1;
                foreach($campus['rows'] as $i=>$row){
                    $cellStyles=[1=>$ids['level'],2=>$ids['level'],15=>$ids['payment'],16=>$ids['payment'],17=>$ids['campus']];
                    $counts=$row['counts'];
                    foreach(['m','a','e'] as $group)if($counts[$group.'_total']===0){$counts[$group.'_total']='';$counts[$group.'_female']='';}
                    $addRow([$i+1,$row['level'],$row['class_type'],...array_values($counts),$row['campus']],$cellStyles);
                    $formula('J'.$rn,'SUM(D'.$rn.',F'.$rn.',H'.$rn.')');
                    $formula('K'.$rn,'SUM(E'.$rn.',G'.$rn.',I'.$rn.')');
                }
                $lastDataRow=$rn;
                $addRow(['S. Total','','',...array_values($campus['counts']),''],array_fill(0,18,$ids['header']));$merge('A'.$rn.':C'.$rn);
                foreach(range('D','Q') as $column)$formula($column.$rn,$lastDataRow>=$firstDataRow?'SUM('.$column.$firstDataRow.':'.$column.$lastDataRow.')':'0');
                $subtotalRows[]=$rn;
            }
            $addRow(['Grand Total','','',...array_values($data['grand']),''],array_fill(0,18,$ids['grand']));$merge('A'.$rn.':C'.$rn);
            foreach(range('D','Q') as $column)$formula($column.$rn,$subtotalRows?'SUM('.implode(',',array_map(fn($r)=>$column.$r,$subtotalRows)).')':'0');
            $formats=$sx->query('//s:cellXfs')->item(0);$signStyle=$formats->childNodes->item(3)->cloneNode(true);
            $signStyle->setAttribute('borderId','0');$signStyle->setAttribute('fillId','0');
            $signStyle->getElementsByTagName('alignment')->item(0)->setAttribute('horizontal','center');
            $signStyleId=$formats->childNodes->length;$formats->appendChild($signStyle);$formats->setAttribute('count',(string)$formats->childNodes->length);
            foreach(GepStatisticsSignatories::excelRows($data,18) as $line){
                $addRow($line['values'],array_fill(0,18,$signStyleId),$line['height']);
                foreach($line['merges'] as [$first,$last])$merge(chr(65+$first).$rn.':'.chr(65+$last).$rn);
            }
            $zip->addFromString('xl/styles.xml',$styles->saveXML());
            $merges->setAttribute('count',(string)$merges->childNodes->length);$xp->query('//s:dimension')->item(0)->setAttribute('ref','A1:R'.$rn);
            $pane=$xp->query('//s:pane')->item(0);$pane->setAttribute('ySplit','5');$pane->setAttribute('topLeftCell','A6');
            $zip->addFromString('xl/worksheets/sheet1.xml',$doc->saveXML());
            $workbook=new DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));$wx=new DOMXPath($workbook);$wx->registerNamespace('s',self::NS);
            $wx->query('//s:sheet')->item(0)->setAttribute('name','Student Statistics');
            foreach($wx->query('//s:definedName') as $name)$name->nodeValue="'Student Statistics'!".($name->getAttribute('name')==='_xlnm.Print_Titles'?'$4:$5':'$A$1:$R$'.$rn);
            $calc=$workbook->createElementNS(self::NS,'calcPr');$calc->setAttribute('calcMode','auto');$calc->setAttribute('fullCalcOnLoad','1');$workbook->documentElement->appendChild($calc);
            $zip->addFromString('xl/workbook.xml',$workbook->saveXML());$zip->close();return file_get_contents($path);
        }finally{unlink($path);}
    }
}
