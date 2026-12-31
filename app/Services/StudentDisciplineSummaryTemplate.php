<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;

class StudentDisciplineSummaryTemplate
{
    public function create(array $report): string
    {
        $xml=fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_XML1,'UTF-8');
        $col=static function(int $n){$s='';do{$s=chr(65+$n%26).$s;$n=intdiv($n,26)-1;}while($n>=0);return $s;};
        $cell=static fn($ref,$value,$style,$formula=null)=>'<c r="'.$ref.'" s="'.$style.'"'.($formula!==null||is_int($value)?'':' t="inlineStr"').'>'.($formula!==null?'<f>'.$xml($formula).'</f><v>'.(int)$value.'</v>':(is_int($value)?'<v>'.$value.'</v>':'<is><t xml:space="preserve">'.$xml($value).'</t></is>')).'</c>';
        $n=$report['codes']->count();$last=$col(5+$n);
        $title=match($report['case_type']){'counselling'=>'Counselling Cases - Campus Summary','all'=>'Discipline & Counselling - Campus Summary',default=>'Discipline Cases - Campus Summary'};
        $sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetViews><sheetView workbookViewId="0"><pane ySplit="8" topLeftCell="A9" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="22.8"/><cols><col min="1" max="1" width="18" customWidth="1"/><col min="2" max="'.(5+$n).'" width="12" customWidth="1"/><col min="'.(6+$n).'" max="'.(6+$n).'" width="28" customWidth="1"/></cols><sheetData>';
        foreach([1=>22.05,2=>22.05,3=>22.05,4=>7.95] as $r=>$height)$sheet.='<row r="'.$r.'" ht="'.$height.'" customHeight="1"/>';
        $sheet.='<row r="5" ht="40.2" customHeight="1">'.$cell('A5',$title,2).'</row><row r="6" ht="22.8" customHeight="1">'.$cell('A6',strtoupper($report['program']).' | '.$report['academic_year_label'].' | '.$report['from'].' to '.$report['to'].' | '.ucfirst($report['case_type']),4).'</row>';
        $sheet.='<row r="7" ht="45.6" customHeight="1">'.$cell('A7','Campus',5).$cell('B7','Cases handled',5).$cell('C7','Students',7).($n?$cell('F7','Consequences',15):'').$cell($last.'7','Remarks',6).'</row><row r="8" ht="22.8" customHeight="1">';
        foreach(['Male','Female','Total'] as $i=>$label)$sheet.=$cell($col($i+2).'8',$label,[8,8,9][$i]);
        foreach($report['codes'] as $i=>$code)$sheet.=$cell($col($i+5).'8',$code->code,17);$sheet.='</row>';
        foreach($report['rows']->values() as $i=>$row){
            $r=$i+9;$sheet.='<row r="'.$r.'" ht="22.8" customHeight="1">';$values=[$row['campus'],(int)$row['cases'],(int)$row['male'],(int)$row['female'],(int)$row['students']];
            foreach($report['codes'] as $code)$values[]=(int)($row['consequences'][$code->code]??0);$values[]=$row['remarks'];
            foreach($values as $j=>$value)$sheet.=$cell($col($j).$r,$value,$j===0?11:($j===5+$n?13:12),$j===4?'SUM(C'.$r.':D'.$r.')+'.(int)$row['unknown']:null);$sheet.='</row>';
        }
        $end=8+$report['rows']->count();$total=$end+1;$sheet.='<row r="'.$total.'" ht="36.6" customHeight="1">'.$cell('A'.$total,'Total',22);
        for($i=1;$i<5+$n;$i++){
            $value=$i<5?($report['totals'][['','cases','male','female','students'][$i]]??0):$report['rows']->sum(fn($row)=>$row['consequences'][$report['codes'][$i-5]->code]??0);
            $sheet.=$cell($col($i).$total,(int)$value,match($i){1=>23,2,3=>21,4=>20,default=>18},$end>=9?'SUM('.$col($i).'9:'.$col($i).$end.')':'0');
        }
        $sheet.=$cell($last.$total,'',24).'</row></sheetData>';
        $merges=['A5:'.$last.'5','A6:'.$last.'6','C7:E7','A7:A8','B7:B8',$last.'7:'.$last.'8'];if($n)$merges[]='F7:'.$col(4+$n).'7';
        $sheet.='<mergeCells count="'.count($merges).'">';foreach($merges as $merge)$sheet.='<mergeCell ref="'.$merge.'"/>';
        $sheet.='</mergeCells><pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/><headerFooter><oddFooter>&amp;CPage &amp;P of &amp;N</oddFooter></headerFooter><drawing r:id="rId1"/></worksheet>';
        $path=tempnam(sys_get_temp_dir(),'discipline-summary-');
        try{
            copy(resource_path('templates/student-support/discipline-campus-summary.xlsx'),$path);$zip=new \ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Unable to open the campus summary template.');
            try{
                $logo=$report['logo_path']??null;
                if($logo&&Storage::disk('public')->exists($logo)){
                    $image=@imagecreatefromstring(Storage::disk('public')->get($logo));
                    if($image){ob_start();imagepng($image);$png=ob_get_clean();$scale=min(208/imagesx($image),80/imagesy($image));$cx=(int)round(imagesx($image)*$scale*9525);$cy=(int)round(imagesy($image)*$scale*9525);imagedestroy($image);$zip->addFromString('xl/media/image1.png',$png);
                        $zip->addFromString('xl/drawings/drawing1.xml',preg_replace('/<((?:xdr|a):ext) cx="\d+" cy="\d+"\/>/','<$1 cx="'.$cx.'" cy="'.$cy.'"/>',$zip->getFromName('xl/drawings/drawing1.xml')));
                    }
                }
                $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
                $zip->addFromString('xl/sharedStrings.xml','<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="0" uniqueCount="0"/>');
                $workbook=new \DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));$xpath=new \DOMXPath($workbook);$xpath->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach(iterator_to_array($xpath->query('//s:definedNames')) as $node)$node->parentNode->removeChild($node);
                $names=$workbook->createElementNS($workbook->documentElement->namespaceURI,'definedNames');$sheetName=str_replace("'","''",$xpath->query('//s:sheet')->item(0)->getAttribute('name'));
                foreach(['_xlnm.Print_Area'=>"'".$sheetName."'!\$A\$1:\$".$last.'$'.$total,'_xlnm.Print_Titles'=>"'".$sheetName."'!\$7:\$8"] as $key=>$value){$name=$workbook->createElementNS($workbook->documentElement->namespaceURI,'definedName');$name->setAttribute('name',$key);$name->setAttribute('localSheetId','0');$name->appendChild($workbook->createTextNode($value));$names->appendChild($name);}
                $calc=$xpath->query('//s:calcPr')->item(0);if($calc){$calc->setAttribute('fullCalcOnLoad','1');$calc->setAttribute('forceFullCalc','1');}$workbook->documentElement->insertBefore($names,$calc);$zip->addFromString('xl/workbook.xml',$workbook->saveXML());
                $zip->deleteName('xl/calcChain.xml');foreach(['xl/_rels/workbook.xml.rels','[Content_Types].xml'] as $part)$zip->addFromString($part,preg_replace('/<(?:Relationship|Override)\b[^>]*calcChain[^>]*\/>/','',$zip->getFromName($part)));
            }finally{$zip->close();}
            return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
