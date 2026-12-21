<?php
namespace App\Services;

class StudentDisciplineWorkbook
{
    public function create(array $report): string
    {
        $xml=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_XML1,'UTF-8');
        $col=static function(int $n){$s='';do{$s=chr(65+$n%26).$s;$n=intdiv($n,26)-1;}while($n>=0);return $s;};
        $n=$report['codes']->count();$last=$col(6+$n);
        $cell=static function($ref,$value,$style=0,$formula=null)use($xml){return '<c r="'.$ref.'" s="'.$style.'"'.($formula!==null||is_numeric($value)?'':' t="inlineStr"').'>'.($formula!==null?'<f>'.$xml($formula).'</f><v>'.$value.'</v>':(is_numeric($value)?'<v>'.$value.'</v>':'<is><t xml:space="preserve">'.$xml($value).'</t></is>')).'</c>';};
        $sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="18" customWidth="1"/><col min="2" max="'.(6+$n).'" width="12" customWidth="1"/><col min="'.(7+$n).'" max="'.(7+$n).'" width="28" customWidth="1"/></cols><sheetData>';
        $sheet.='<row r="1">'.$cell('A1','Discipline & Counselling - Campus Summary',1).'</row><row r="2">'.$cell('A2',strtoupper($report['program']).' | '.$report['academic_year_label'].' | '.$report['from'].' to '.$report['to'].' | '.ucfirst($report['case_type'])).'</row>';
        $headers=['Campus','Cases handled','Students','','','','Consequences'];$sheet.='<row r="3">';foreach($headers as $i=>$text)$sheet.=$cell($col($i).'3',$text,1);$sheet.=$cell($last.'3','Remarks',1).'</row><row r="4">';
        $labels=['Campus','Cases handled','Male','Female','Total','Unknown',...$report['codes']->pluck('code')->all(),'Remarks'];foreach($labels as $i=>$label)$sheet.=$cell($col($i).'4',$label,1);$sheet.='</row>';
        foreach($report['rows'] as $i=>$row){$r=$i+5;$values=[$row['campus'],$row['cases'],$row['male'],$row['female'],$row['students'],$row['unknown'],...array_values($row['consequences']),$row['remarks']];$sheet.='<row r="'.$r.'">';foreach($values as $j=>$value)$sheet.=$cell($col($j).$r,$value,0,$j===4?'SUM(C'.$r.':D'.$r.',F'.$r.')':null);$sheet.='</row>';}
        $end=4+$report['rows']->count();$total=$end+1;$sheet.='<row r="'.$total.'">'.$cell('A'.$total,'Total',1);
        for($i=1;$i<6+$n;$i++){$sum=$i<6?($report['totals'][['','cases','male','female','students','unknown'][$i]]??0):$report['rows']->sum(fn($r)=>$r['consequences'][$report['codes'][$i-6]->code]??0);$sheet.=$cell($col($i).$total,$sum,0,'SUM('.$col($i).'5:'.$col($i).max(5,$end).')');}
        $sheet.='</row><row r="'.($total+2).'">'.$cell('A'.($total+2),$report['note']).'</row></sheetData><mergeCells count="5"><mergeCell ref="A1:'.$last.'1"/><mergeCell ref="A2:'.$last.'2"/><mergeCell ref="C3:F3"/><mergeCell ref="G3:'.$col(5+$n).'3"/><mergeCell ref="A'.($total+2).':'.$last.($total+2).'"/></mergeCells><pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
        $path=tempnam(sys_get_temp_dir(),'discipline-summary-');
        try{file_put_contents($path,app(StudentSupportWorkbook::class)->create(collect()));$zip=new \ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Unable to create summary workbook.');$zip->addFromString('xl/worksheets/sheet1.xml',$sheet);$workbook=$zip->getFromName('xl/workbook.xml');$zip->addFromString('xl/workbook.xml',str_replace('name="Student Support"','name="Campus Summary"',$workbook));$zip->close();return file_get_contents($path);}finally{if(is_file($path))unlink($path);}
    }
}
