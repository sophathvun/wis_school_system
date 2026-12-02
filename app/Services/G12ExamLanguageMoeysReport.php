<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use ZipArchive;

class G12ExamLanguageMoeysReport
{
    protected string $module='g12';

    protected function workbook($rows,string $year,string $language): string
    {
        return $this->module==='g9'
            ?app(G9ExamLanguageMoeysWorkbook::class)->generate($rows,$year,'',$language)
            :app(G12ExamLanguageMoeysCombinedWorkbook::class)->combined($rows,$year,$language);
    }
    /** Read the generated workbook so printed values always match the Excel lists. */
    public function pages($rows,string $year,string $language): array
    {
        $bytes=$this->workbook($rows,$year,$language);
        $path=tempnam(sys_get_temp_dir(),'moeys-print-');file_put_contents($path,$bytes);
        $zip=new ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot read MoEYS lists.');
            $strings=[];$shared=new DOMDocument;$shared->loadXML($zip->getFromName('xl/sharedStrings.xml'));
            foreach($shared->getElementsByTagName('si') as $item)$strings[]=$item->textContent;
            $pages=[];
            foreach(range(1,$this->module==='g9'?1:($language==='khmer'?2:1)) as $sheet){
                $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.$sheet.'.xml'));
                $xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $value=function(string $ref)use($xp,$strings): string{
                    $cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);if(!$cell)return '';
                    if($cell->getAttribute('t')==='s')return $strings[(int)$cell->textContent]??'';
                    return $cell->textContent;
                };
                $start=$this->module==='g9'?7:8;
                $records=[];
                foreach($xp->query('//s:sheetData/s:row[number(@r)>='.$start.']') as $row){
                    $rn=$row->getAttribute('r');
                    if(ctype_digit($value('A'.$rn))&&$value('A'.$rn)!=='')$records[]=array_map(fn($column)=>$value($column.$rn),range('A','F'));
                }
                $lastRow=(int)$xp->query('//s:sheetData/s:row[last()]')->item(0)->getAttribute('r');
                $footer=[$value('C'.($lastRow-2)),$value('C'.($lastRow-1)),$value('C'.$lastRow)];
                // The first page reserves room for the letterhead. Continuation
                // pages use that space for more students, keeping room for dates.
                $chunks=[array_slice($records,0,22),...array_chunk(array_slice($records,22),30)];
                foreach($chunks as $index=>$chunk)$pages[]=[
                    'report_title'=>$this->module==='g9'?'បញ្ជីឈ្មោះសិស្សថ្នាក់ទី៩ (MoEYS)':'បញ្ជីឈ្មោះសិស្ស (MoEYS)',
                    'show_heading'=>$index===0,
                    'heading'=>$this->module==='g9'?[$value('A1'),$value('A2'),$value('A3'),$value('A4'),'',$value('A5')]:array_map(fn($rn)=>$value('A'.$rn),range(1,6)),
                    'headers'=>array_map(fn($column)=>$value($column.($start-1)),range('A','F')),
                    'rows'=>$chunk,'footer'=>$index===count($chunks)-1?$footer:[],
                ];
            }
            return $pages;
        }finally{$zip->close();unlink($path);}
    }

    public function statistics($rows,string $year,string $language,bool $repeater=false): array
    {
        $bytes=$this->workbook($rows,$year,$language);
        $path=tempnam(sys_get_temp_dir(),'moeys-stats-');file_put_contents($path,$bytes);$zip=new ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot read MoEYS statistics.');
            $shared=new DOMDocument;$shared->loadXML($zip->getFromName('xl/sharedStrings.xml'));$strings=[];
            foreach($shared->getElementsByTagName('si') as $item)$strings[]=$item->textContent;
            $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.($this->module==='g9'?2:(($language==='khmer'?3:2)+($repeater?1:0))).'.xml'));
            $xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $value=function(string $ref)use($xp,$strings): string{
                $cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);if(!$cell)return '';
                return $cell->getAttribute('t')==='s'?($strings[(int)$cell->textContent]??''):$cell->textContent;
            };
            $offset=$repeater?1:0;
            $firstHeader=$this->module==='g9'?9:8+$offset;
            $lastHeader=11+$offset;$lastColumn=$this->module==='g9'?'K':'V';
            $merges=[];$covered=[];
            foreach($xp->query('//s:mergeCell') as $merge){
                if(!preg_match('/^([A-V])(\d+):([A-V])(\d+)$/',$merge->getAttribute('ref'),$m)||(int)$m[2]<$firstHeader||(int)$m[4]>$lastHeader)continue;
                $merges[$m[1].$m[2]]=['colspan'=>ord($m[3])-ord($m[1])+1,'rowspan'=>(int)$m[4]-(int)$m[2]+1];
                for($rn=(int)$m[2];$rn<=(int)$m[4];$rn++)for($cn=ord($m[1]);$cn<=ord($m[3]);$cn++)if(chr($cn).$rn!==$m[1].$m[2])$covered[chr($cn).$rn]=true;
            }
            $headers=[];
            foreach(range($firstHeader,$lastHeader) as $rn){$header=[];foreach(range('A',$lastColumn) as $column){$ref=$column.$rn;if(!isset($covered[$ref]))$header[]=['value'=>$value($ref),...($merges[$ref]??['colspan'=>1,'rowspan'=>1])];}$headers[]=$header;}
            return [[
                'report_title'=>$this->module==='g9'?'ស្ថិតិសិស្សថ្នាក់ទី៩ (MoEYS)':($repeater?'ស្ថិតិសិស្សត្រួតថ្នាក់ទី១២ (MoEYS)':'ស្ថិតិសិស្សប្រឡងថ្នាក់ទី១២ (MoEYS)'),
                'grade_level'=>$this->module==='g9'?9:12,
                'orientation'=>$this->module==='g9'?'portrait':'landscape',
                'caption'=>$this->module==='g9'?$value('A8'):'',
                'heading'=>array_map(fn($rn)=>$value(($this->module==='g9'&&$rn<=2?'G':'A').$rn),range(1,7)),
                'headers'=>$headers,'counts'=>array_map(fn($column)=>$value($column.(12+$offset)),range('A',$lastColumn)),
                'footer'=>array_map(fn($rn)=>$value(($this->module==='g9'?'F':'O').$rn),range(14+$offset,16+$offset)),
            ]];
        }finally{$zip->close();unlink($path);}
    }

    public function pdf(array $pages,bool $statistics=false): string
    {
        $folder=storage_path('app/private/g12-moeys-pdf');if(!is_dir($folder))mkdir($folder,0755,true);
        $pdf=new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>$statistics&&($pages[0]['orientation']??'landscape')==='landscape'?'A4-L':'A4','tempDir'=>$folder,
            'margin_left'=>9,'margin_right'=>9,'margin_top'=>8,'margin_bottom'=>8,
            'fontDir'=>[...(new \Mpdf\Config\ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new \Mpdf\Config\FontVariables)->getDefaults()['fontdata']+[
                'moeysbody'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF],
                'moeysheading'=>['R'=>'KhmerOSmuollight.ttf','useOTL'=>0xFF],
                'moeysornament'=>['R'=>'Tacteing.ttf']],
            'default_font'=>'moeysbody','default_font_size'=>10]);
        $pdf->SetTitle($pages[0]['report_title']??($statistics?'ស្ថិតិសិស្សប្រឡងថ្នាក់ទី១២ (MoEYS)':'បញ្ជីឈ្មោះសិស្ស (MoEYS)'));
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/g12-moeys-list.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        if($statistics)$pdf->WriteHTML(file_get_contents(resource_path('css/pages/g12-moeys-statistics.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        foreach($pages as $index=>$page){if($index)$pdf->AddPage();$pdf->WriteHTML(view($statistics?'g12-national-exams.moeys-statistics-page':'g12-national-exams.moeys-list-page',compact('page'))->render());}
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }
}
