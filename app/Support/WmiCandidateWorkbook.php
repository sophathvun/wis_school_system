<?php

namespace App\Support;

use ZipArchive;

/** Native XLSX pages: editable cells, room totals, two logos, and A4 print areas. */
class WmiCandidateWorkbook
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public function xlsx(array $data): string
    {
        if(in_array($data['type'],['seat-labels','room-plan'],true))return app(ScholarshipSeatWorkbook::class)->generate($data);
        if($data['type']==='exam-card')return app(WmiExamCards::class)->xlsx($data);
        $path = tempnam(sys_get_temp_dir(), 'wmi-report-');
        file_put_contents($path, app(AttendanceRecordExport::class)->tableXlsx('', '', [''], [], [10], $data['schoolLogo']));
        $zip = new ZipArchive;
        try {
            if ($zip->open($path) !== true) throw new \RuntimeException('Cannot create candidate workbook.');
            $types = new \DOMDocument; $types->loadXML($zip->getFromName('[Content_Types].xml'));
            $addType = function ($part, $mime) use ($types) {
                foreach ($types->documentElement->childNodes as $child) if ($child instanceof \DOMElement && $child->getAttribute('PartName') === $part) return;
                $node = $types->createElementNS($types->documentElement->namespaceURI, 'Override'); $node->setAttribute('PartName', $part); $node->setAttribute('ContentType', $mime); $types->documentElement->appendChild($node);
            };
            $hasPng = false;
            foreach ($types->documentElement->childNodes as $node) if ($node instanceof \DOMElement && $node->getAttribute('Extension') === 'png') $hasPng = true;
            if (!$hasPng) { $node = $types->createElementNS($types->documentElement->namespaceURI, 'Default'); $node->setAttribute('Extension','png'); $node->setAttribute('ContentType','image/png'); $types->documentElement->appendChild($node); }
            $zip->addFromString('xl/media/wmi.png', file_get_contents(public_path('images/wmi_logo.png')));
            $drawingBase = $data['schoolLogo'] ? $zip->getFromName('xl/drawings/drawing1.xml') : '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="'.self::REL.'"></xdr:wsDr>';
            $drawingRels = $data['schoolLogo'] ? $zip->getFromName('xl/drawings/_rels/drawing1.xml.rels') : '<Relationships xmlns="'.self::PKG.'"></Relationships>';
            $drawingRels = str_replace('</Relationships>', '<Relationship Id="rIdWmi" Type="'.self::REL.'/image" Target="../media/wmi.png"/></Relationships>', $drawingRels);
            $workbook = '<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><sheets>';
            $rels = '<Relationships xmlns="'.self::PKG.'">'; $names = ''; $used = [];
            $styles = new \DOMDocument; $styles->loadXML($this->styles($data['type']==='candidates')); $frameStyles = [];
            $pages = $data['pages'] ?: [['year'=>'','center'=>'','room'=>'','grades'=>'','students'=>collect(),'offset'=>0,'total'=>0,'part'=>1,'parts'=>1,'contestDate'=>'________________','issueDate'=>'________________','examTime'=>'________________']];
            foreach ($pages as $index => $page) {
                $id = $index + 1; $name = $data['type']==='candidates'?'ROOM '.$page['room']:mb_substr('Room '.$page['room'].' '.$page['center'], 0, 26);
                $name = str_replace(['\\','/',':','?','*','[',']'], '-', $name); $base = $name;
                for ($n=2; in_array(strtolower($name), $used, true); $n++) $name = $base.' '.$n;
                $used[] = strtolower($name);
                [$sheet, $last, $lastRow, $anchorColumn, $anchorOffset] = $this->sheet($data, $page);
                if ($data['type'] === 'envelope') $sheet = $this->frame($sheet, $lastRow, $styles, $frameStyles);
                $workbook .= '<sheet name="'.$this->xml($name).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
                $rels .= '<Relationship Id="rId'.$id.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
                $names .= '<definedName name="_xlnm.Print_Area" localSheetId="'.$index.'">'.$this->xml("'".str_replace("'","''",$name)."'!\$A\$1:\$".$last.'$'.$lastRow).'</definedName>';
                $zip->addFromString('xl/worksheets/sheet'.$id.'.xml', $sheet);
                $zip->addFromString('xl/worksheets/_rels/sheet'.$id.'.xml.rels', '<Relationships xmlns="'.self::PKG.'"><Relationship Id="rId1" Type="'.self::REL.'/drawing" Target="../drawings/drawing'.$id.'.xml"/></Relationships>');
                $drawing=$data['type']==='candidates'?$this->candidateLogo($drawingBase):$drawingBase;
                $logoSize=$data['type']==='candidates'?1008000:838200;
                $logoTop=$data['type']==='candidates'?0:38100;
                $anchor = '<xdr:oneCellAnchor><xdr:from><xdr:col>'.$anchorColumn.'</xdr:col><xdr:colOff>'.(int)($anchorOffset*9525).'</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>'.$logoTop.'</xdr:rowOff></xdr:from><xdr:ext cx="'.$logoSize.'" cy="'.$logoSize.'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="WMI Logo"/><xdr:cNvPicPr/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rIdWmi"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$logoSize.'" cy="'.$logoSize.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor>';
                $zip->addFromString('xl/drawings/drawing'.$id.'.xml', str_replace('</xdr:wsDr>', $anchor.'</xdr:wsDr>', $drawing));
                $zip->addFromString('xl/drawings/_rels/drawing'.$id.'.xml.rels', $drawingRels);
                $addType('/xl/worksheets/sheet'.$id.'.xml','application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
                $addType('/xl/drawings/drawing'.$id.'.xml','application/vnd.openxmlformats-officedocument.drawing+xml');
            }
            $rels .= '<Relationship Id="rId'.(count($pages)+1).'" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>';
            $workbook .= '</sheets><definedNames>'.$names.'</definedNames><calcPr calcMode="autoNoTable" fullCalcOnLoad="1" forceFullCalc="1" iterate="1" iterateCount="100" iterateDelta="0.001"/></workbook>';
            $zip->addFromString('xl/workbook.xml', $workbook); $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
            $zip->addFromString('xl/styles.xml', $styles->saveXML()); $zip->addFromString('[Content_Types].xml', $types->saveXML());
            $zip->close(); return file_get_contents($path);
        } finally { if (is_file($path)) unlink($path); }
    }

    private function sheet(array $data, array $page): array
    {
        if($data['type']==='candidates')return $this->candidateSheet($data,$page);
        $list = in_array($data['type'], ['candidates','attendance'], true); $attendance = $data['type'] === 'attendance';
        $widths = $attendance ? [5,9,38,10,10,22] : ($list ? [6,9,34,9,12,52,10] : array_fill(0,8,$data['type']==='envelope'?12:16));
        $last = $this->col(count($widths)); $rows = []; $merges = [];
        $add = function ($text, $style=0, $height=26) use (&$rows, &$merges, $last) {
            $rows[] = ['height'=>$height,'cells'=>[['value'=>$text,'style'=>$style]]];
            $r=count($rows); $merges[]='A'.$r.':'.$last.$r;
        };
        $add('',0,$attendance?94.7:72);
        if ($attendance) { $add('WMI '.$page['year'].' - PRELIMINARY ROUND - CAMBODIA',10,30); $add('ATTENDANCE LIST',0,24); }
        elseif ($list) { $add('WMI '.$page['year'].' - Preliminary Round - Cambodia',1,36); $add($data['title'].' of WMI '.$page['year'],2,30); }
        elseif ($data['type'] === 'attendance-cover') { $add('WMI '.$page['year'],1,48); $add('Attendance List',1,48); }
        elseif ($data['type'] === 'envelope') { $add('WMI '.$page['year'],1,42); $add('Preliminary Round - Cambodia',10,36); }
        else { $add('WMI '.$page['year'],7,85); $add('Preliminary Round - Cambodia',9,42); }
        $add('Contest Date: '.$page['contestDate'],0,26); $add('Exam Center: '.$page['center'],0,$attendance?16:26);
        if ($list) {
            $add('Room: '.$page['room'].($attendance?'     |     Grade: '.$page['grades']:'').($page['parts']>1?'     |     Part '.$page['part'].' / '.$page['parts']:''),2,$attendance?22:28);
            $headers = $attendance ? ['NO.','SEAT NO.','NAME','GENDER','GRADE CONTEST','SIGNATURE'] : ['NO.','SEAT NO.','NAME','GENDER','CAMPUS','SCHOOL','GRADE CONTEST'];
            $rows[]=['height'=>30,'cells'=>array_map(fn($v)=>['value'=>$v,'style'=>3],$headers)]; $start=count($rows)+1;
            foreach ($page['students'] as $i=>$student) {
                $values=$attendance ? [$page['offset']+$i+1,$student->seat_no??'',$student->student_name,$student->gender,$student->grade_contest,''] :
                    [$page['offset']+$i+1,$student->seat_no??'', $student->student_name,$student->gender,$student->campus_study,
                    $student->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':$student->school?->name_en,$student->grade_contest];
                $rows[]=['height'=>max($attendance?23:20,14*(int)ceil(mb_strlen($values[5]??'')/45),14*(int)ceil(mb_strlen($student->student_name)/29)),
                    'cells'=>array_map(fn($v,$c)=>['value'=>$v,'style'=>$c===2?5:4],$values,array_keys($values))];
            }
            $end=count($rows);
            if($attendance)foreach(['NUMBER OF ABSENT STUDENTS','INVIGILATOR’S SIGNATURE (1)','INVIGILATOR’S SIGNATURE (2)','CONTROLLER’S SIGNATURE'] as $index=>$label){
                if(in_array($index,[1,2])&&!empty($page['invigilators'][$index-1]['name']))$label.="\n".$page['invigilators'][$index-1]['name'].($page['invigilators'][$index-1]['substitute']?' (Substitute)':'');
                $cells=[];foreach(range(0,4) as $column)$cells[$column]=['value'=>$column===0?$label:'','style'=>21];
                $cells[5]=['value'=>'','style'=>4];$rows[]=['height'=>str_contains($label,"\n")?30:19.84,'cells'=>$cells];
                $r=count($rows);$merges[]='A'.$r.':E'.$r;
            }
            if(!$attendance){
                $rows[]=['height'=>26,'cells'=>[['value'=>'Candidates on this page','style'=>6],null,['formula'=>$end>=$start?'COUNT(A'.$start.':A'.$end.')':'0','cached'=>$page['students']->count(),'style'=>6]]];
                $r=count($rows); $merges[]='A'.$r.':B'.$r;
                $add('Date: '.$page['issueDate'].'     |     WMI Organizing Committee',0,28);
            }
        } elseif (!$data['pages']) {
            $add('No candidates found for the selected filters.',2,60);
        } elseif ($data['type']==='room-label') {
            $add('ROOM: '.$page['room'],7,230); $add('Grade: '.$page['grades'],2,40);
        } elseif ($data['type']==='envelope') {
            $add('Time: '.$page['examTime'],0,26);
            $add('Room: '.$page['room'],7,80); $add('Grade: '.$page['grades'],1,42);
            $add('Number of Candidates: '.$page['total'],2,35); $add('Absent Students: ____',2,35);
            $this->invigilators($rows,$merges,$page['invigilators']??[]);
            $add('For central exam committee',6,32);
            $add('Number of exam papers received: ______',8,32);
            $add('Received by   Name: _______________   Signature: _______________',8,40);
        } else {
            $add('Room: '.$page['room'],7,90); $add('Grade: '.$page['grades'],1,42);
            $add('Number of Candidates: '.$page['total'],2,35); $add('Absent Students: ______',2,35);
            $this->invigilators($rows,$merges,$page['invigilators']??[]);
            $add('Meaning of the Bell Ringing',2,36);
            foreach (['1. First Ring: The bell will ring in 5 minutes. Allow students to enter the room.','2. Second Ring: The bell rings 3 times. Start the exam.','3. Third Ring: The bell rings 1 time. Only 15 minutes remain.','4. Fourth Ring: The bell rings 3 times. Time is up; submit your papers.'] as $line) $add($line,8,30);
        }
        return $this->worksheet($widths,$rows,$merges,$data['orientation']);
    }

    private function worksheet(array $widths,array $rows,array $merges,string $orientation,float $logoWidth=100,float $margin=0.3): array
    {
        $last=$this->col(count($widths));
        $xml='<worksheet xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$last.count($rows).'"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews><cols>';
        foreach($widths as $i=>$w)$xml.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$w.'" customWidth="1"/>';
        $xml.='</cols><sheetData>';
        foreach($rows as $i=>$row){$r=$i+1;$xml.='<row r="'.$r.'" ht="'.$row['height'].'" customHeight="1">';
            foreach($row['cells'] as $c=>$cell){if($cell===null)continue;$xml.='<c r="'.$this->col($c+1).$r.'" s="'.$cell['style'].'"';
                if(isset($cell['formula']))$xml.=(is_string($cell['cached'])?' t="str"':'').'><f>'.$this->xml($cell['formula']).'</f><v>'.$this->xml((string)$cell['cached']).'</v>';
                elseif(is_int($cell['value']))$xml.='><v>'.$cell['value'].'</v>';
                else $xml.=' t="inlineStr"><is><t xml:space="preserve">'.$this->xml((string)$cell['value']).'</t></is>';
                $xml.='</c>';
            }$xml.='</row>';
        }
        $xml.='</sheetData><mergeCells count="'.count($merges).'">';foreach($merges as $merge)$xml.='<mergeCell ref="'.$merge.'"/>';
        $xml.='</mergeCells><printOptions horizontalCentered="1"/><pageMargins left="'.$margin.'" right="'.$margin.'" top="'.$margin.'" bottom="'.$margin.'" header="0" footer="0"/><pageSetup paperSize="9" orientation="'.$orientation.'" fitToWidth="1" fitToHeight="1"/><drawing r:id="rId1"/></worksheet>';
        return [$xml,$last,count($rows),count($widths)-2,max(0,array_sum(array_slice($widths,-2))*7+10-$logoWidth)];
    }

    /** Split the School column so the footer can occupy the rightmost 35%, as in A4. */
    private function candidateSheet(array $data,array $page): array
    {
        $widths=[6,9,37.5,10.5,12,22.5,40.5,12];$rows=[];$merges=[];
        $heading=function(string $text,int $style,float $height)use(&$rows,&$merges){
            $rows[]=['height'=>$height,'cells'=>[2=>['value'=>$text,'style'=>$style]]];$r=count($rows);$merges[]="C$r:G$r";
        };
        $rows[]=['height'=>22.68,'cells'=>[]];
        $heading('WMI '.$page['year'].' - Preliminary Round - Cambodia',1,26.84);
        $heading($data['title'].' of WMI '.$page['year'],2,19.52);
        $heading('Contest Date: '.$page['contestDate'],11,18.3);
        $heading('Exam Center: '.$page['center'],11,18.3);
        $rows[]=['height'=>20.5,'cells'=>[['value'=>'Room: '.$page['room'],'style'=>12]]];$merges[]='A6:F6';
        if($page['parts']>1){$rows[5]['cells'][6]=['value'=>'Part '.$page['part'].' / '.$page['parts'],'style'=>16];$merges[]='G6:H6';}
        $headers=['NO.','SEAT NO.','NAME','GENDER','CAMPUS','SCHOOL',"GRADE\nCONTEST"];
        $columns=[0,1,2,3,4,5,7];$cells=[];foreach($headers as $i=>$value){
            $cells[$columns[$i]]=['value'=>$value,'style'=>13];
            if($columns[$i]===5)$cells[6]=['value'=>'','style'=>13];
        }
        $rows[]=['height'=>22.68,'cells'=>$cells];$merges[]='F7:G7';$start=8;
        foreach($page['students'] as $i=>$student){
            $school=$student->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':$student->school?->name_en;
            $values=[$page['offset']+$i+1,$student->seat_no??'',$student->student_name,$student->gender,$student->campus_study,$school,$student->grade_contest];
            $cells=[];foreach($values as $c=>$value){
                $style=$c===2?($i%2?20:15):($i%2?19:14);
                $cells[$columns[$c]]=['value'=>$value,'style'=>$style];
                // Excel needs styled cells on both edges of the merged School column.
                if($columns[$c]===5)$cells[6]=['value'=>'','style'=>$style];
            }
            $lines=max(1,(int)ceil(mb_strlen($student->student_name)/32),(int)ceil(mb_strlen($school??'')/60));
            $rows[]=['height'=>max(11.91,10.08*$lines+1.2),'cells'=>$cells];$r=count($rows);$merges[]="F$r:G$r";
        }
        $end=count($rows);$count=$end>=$start?'COUNT(A'.$start.':A'.$end.')':'0';
        $suffix=$page['parts']>1?' students in room ('.$page['students']->count().' on this page)':' students in room';
        $formula=$page['parts']>1?$page['total'].'&" students in room ("&'.$count.'&" on this page)"':$count.'&" students in room"';
        $rows[]=['height'=>18,'cells'=>[0=>['formula'=>$formula,'cached'=>($page['parts']>1?$page['total']:$page['students']->count()).$suffix,'style'=>17],6=>['value'=>'Date: '.$page['issueDate'],'style'=>16]]];
        $r=count($rows);$merges[]="A$r:F$r";$merges[]="G$r:H$r";
        $rows[]=['height'=>16,'cells'=>[6=>['value'=>'WMI Organizing Committee','style'=>18]]];$r=count($rows);$merges[]="G$r:H$r";
        return $this->worksheet($widths,$rows,$merges,'landscape',1008000/9525,0.31496);
    }

    private function candidateLogo(string $drawing): string
    {
        $doc=new \DOMDocument;$doc->loadXML($drawing);$xp=new \DOMXPath($doc);
        $xp->registerNamespace('xdr','http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');$xp->registerNamespace('a','http://schemas.openxmlformats.org/drawingml/2006/main');
        $ext=$xp->query('//xdr:oneCellAnchor/xdr:ext')->item(0);
        if($ext){
            $width=(int)$ext->getAttribute('cx');$height=(int)$ext->getAttribute('cy');$scale=min(1152000/max(1,$width),1044000/max(1,$height));
            foreach($xp->query('//xdr:ext|//a:xfrm/a:ext') as $node){$node->setAttribute('cx',(int)round($width*$scale));$node->setAttribute('cy',(int)round($height*$scale));}
            foreach($xp->query('//xdr:from/xdr:colOff|//xdr:from/xdr:rowOff') as $node)$node->nodeValue='0';
        }
        return $doc->saveXML();
    }

    private function styles(bool $candidate=false): string
    {
        $fontDefinitions=[[11,false,'1E3B6D'],[22,true,'1E3B6D'],[16,false,'1E3B6D'],[11,true,'1E3B6D'],[64,true,'1E3B6D'],[22,true,'E32323'],[14,true,'1E3B6D'],[15,false,'1E3B6D'],[15,true,'1E3B6D'],[9,false,'111111'],[10,false,'1E3B6D'],[10,false,'111111'],[10,true,'1E3B6D']];
        if($candidate)$fontDefinitions[0]=[9,false,'111111'];
        $fonts=''; foreach($fontDefinitions as [$size,$bold,$color]) $fonts.='<font>'.($bold?'<b/>':'').'<sz val="'.$size.'"/><color rgb="FF'.$color.'"/><name val="Arial"/></font>';
        $styleDefinitions=[[0,0,0,'center'],[1,0,0,'center'],[2,0,0,'center'],[3,2,1,'center'],[0,0,1,'center'],[0,0,1,'left'],[3,2,1,'center'],[4,0,0,'center'],[0,0,0,'left'],[5,0,0,'center'],[6,0,0,'center'],[7,0,0,'center'],[8,0,0,'left'],[9,2,1,'center'],[9,0,1,'center'],[9,0,1,'left'],[10,0,0,'center'],[11,0,0,'left'],[12,0,0,'center'],[9,3,1,'center'],[9,3,1,'left']];
        $styleDefinitions[]=[9,2,1,'right'];
        $xfs='';foreach($styleDefinitions as [$font,$fill,$border,$align])$xfs.='<xf numFmtId="0" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="'.$align.'" vertical="center" wrapText="1"/></xf>';
        return '<styleSheet xmlns="'.self::NS.'"><fonts count="'.count($fontDefinitions).'">'.$fonts.'</fonts><fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFDCE5F1"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border/><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="'.count($styleDefinitions).'">'.$xfs.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function invigilators(array &$rows,array &$merges,array $invigilators=[]): void
    {
        $rows[]=['height'=>30,'cells'=>[['value'=>'Invigilator(s)','style'=>3],null,null,null,['value'=>'Contact Number','style'=>3]]];
        $r=count($rows);$merges[]='A'.$r.':D'.$r;$merges[]='E'.$r.':H'.$r;
        for($i=0;$i<2;$i++){
            $person=$invigilators[$i]??['name'=>'','phone'=>'','substitute'=>false];
            $name=$person['name'].($person['substitute']?' (Substitute)':'');
            $rows[]=['height'=>max(28,14*(int)ceil(mb_strlen($name)/28)),'cells'=>[['value'=>$name,'style'=>4],null,null,null,['value'=>$person['phone'],'style'=>4]]];$r=count($rows);$merges[]='A'.$r.':D'.$r;$merges[]='E'.$r.':H'.$r;
        }
    }

    private function frame(string $xml, int $lastRow, \DOMDocument $styles, array &$cache): string
    {
        $doc=new \DOMDocument;$doc->loadXML($xml);$xp=new \DOMXPath($doc);$xp->registerNamespace('s',self::NS);
        $borders=$styles->getElementsByTagName('borders')->item(0);$xfs=$styles->getElementsByTagName('cellXfs')->item(0);
        foreach($xp->query('//s:sheetData/s:row') as $row){
            $r=(int)$row->getAttribute('r');
            foreach(range(1,8) as $column){
                $sides=[];if($column===1)$sides[]='left';if($column===8)$sides[]='right';if($r===1)$sides[]='top';if($r===$lastRow)$sides[]='bottom';if(!$sides)continue;
                $ref=$this->col($column).$r;$cell=$xp->query('s:c[@r="'.$ref.'"]',$row)->item(0);
                if(!$cell){
                    $cell=$doc->createElementNS(self::NS,'c');$cell->setAttribute('r',$ref);
                    $before=null;foreach($row->childNodes as $existing)if($existing instanceof \DOMElement && strcmp(preg_replace('/\d/','',$existing->getAttribute('r')),$this->col($column))>0){$before=$existing;break;}
                    $row->insertBefore($cell,$before);
                }
                $base=(int)$cell->getAttribute('s');$key=$base.':'.implode(',',$sides);
                if(!isset($cache[$key])){
                    $baseXf=$xfs->childNodes->item($base);
                    $border=$borders->childNodes->item((int)$baseXf->getAttribute('borderId'))->cloneNode(true);
                    foreach($sides as $side){$edge=$border->getElementsByTagName($side)->item(0);if(!$edge){$edge=$styles->createElementNS(self::NS,$side);$border->appendChild($edge);}$edge->setAttribute('style','medium');while($edge->firstChild)$edge->removeChild($edge->firstChild);$color=$styles->createElementNS(self::NS,'color');$color->setAttribute('rgb','FF243E6F');$edge->appendChild($color);}
                    $borderId=$borders->childNodes->length;$borders->appendChild($border);$borders->setAttribute('count',$borders->childNodes->length);
                    $xf=$xfs->childNodes->item($base)->cloneNode(true);$xf->setAttribute('borderId',$borderId);$xf->setAttribute('applyBorder','1');
                    $cache[$key]=$xfs->childNodes->length;$xfs->appendChild($xf);$xfs->setAttribute('count',$xfs->childNodes->length);
                }
                $cell->setAttribute('s',$cache[$key]);
            }
        }
        return $doc->saveXML();
    }

    private function col(int $index): string { $out='';while($index>0){$index--;$out=chr(65+$index%26).$out;$index=intdiv($index,26);}return $out; }
    private function xml(string $text): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',$text),ENT_XML1|ENT_QUOTES,'UTF-8'); }
}
