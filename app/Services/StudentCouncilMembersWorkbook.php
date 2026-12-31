<?php
namespace App\Services;

use App\Support\StudentCouncilMemberReport;

class StudentCouncilMembersWorkbook
{
    public function create($rows,?string $logoPath=null,?string $year=null): string
    {
        $xml=fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_XML1,'UTF-8');
        $cell=fn($ref,$value,$style=0)=>'<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$xml($value).'</t></is></c>';
        $sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0"><pane ySplit="7" topLeftCell="A8" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="7" customWidth="1"/><col min="2" max="2" width="13" customWidth="1"/><col min="3" max="3" width="33" customWidth="1"/><col min="4" max="4" width="20" customWidth="1"/><col min="5" max="5" width="46" customWidth="1"/></cols><sheetData>';
        $sheet.='<row r="1" ht="24" customHeight="1"/><row r="2" ht="24" customHeight="1"/><row r="3" ht="12" customHeight="1"/><row r="4" ht="38" customHeight="1">'.$cell('A4',StudentCouncilMemberReport::TITLE_KH,2).'</row><row r="5" ht="25" customHeight="1">'.$cell('A5',StudentCouncilMemberReport::TITLE_EN.($year?' | '.$year:'').' | Total: '.$rows->count(),3).'</row><row r="7" ht="30" customHeight="1">';
        foreach(['Number','Student Photo','Student Information','Grade','Leadership Position'] as $i=>$header)$sheet.=$cell(chr(65+$i).'7',$header,1);
        $sheet.='</row>';$images=[];
        if($logo=$this->image($logoPath))$images[]=['bytes'=>$logo['bytes'],'width'=>$logo['width'],'height'=>$logo['height'],'col'=>0,'row'=>0,'maxWidth'=>210,'maxHeight'=>64,'name'=>'School Logo 1'];
        foreach($rows as $index=>$row){
            $number=$index+8;$photo=app(StudentCouncilReportImage::class)->read($row['photo_path'],true,$row['photo_student']??null);
            if($photo)$images[]=['bytes'=>$photo['bytes'],'width'=>$photo['width'],'height'=>$photo['height'],'col'=>1,'row'=>$number-1,'maxWidth'=>64,'maxHeight'=>85,'name'=>'Student photo '.($index+1)];
            $values=[$index+1,$photo?'':'No photo',implode("\n",array_filter([$row['student_id'],$row['name_kh'],$row['name_en']])),implode("\n",array_filter([$row['campus'],$row['grade_group'],$year?null:$row['academic_year']])),implode("\n",array_filter([$row['position_kh'],$row['position_en'],'From: '.$row['from'],'To: '.$row['to']]))];
            $sheet.='<row r="'.$number.'" ht="100" customHeight="1">';foreach($values as $i=>$value)$sheet.=$cell(chr(65+$i).$number,$value,in_array($i,[0,1,3],true)?3:0);$sheet.='</row>';
        }
        $last=max(7,$rows->count()+7);
        $sheet.='</sheetData><autoFilter ref="A7:E'.$last.'"/><mergeCells count="2"><mergeCell ref="A4:E4"/><mergeCell ref="A5:E5"/></mergeCells><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>';
        if($images)$sheet.='<drawing xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="rIdDrawing"/>';
        $sheet.='</worksheet>';
        $styles='<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="10"/><name val="Khmer OS Siemreap"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Khmer OS Siemreap"/></font><font><sz val="14"/><name val="Khmer OS Muol Light"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF293959"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD8E0E9"/></left><right style="thin"><color rgb="FFD8E0E9"/></right><top style="thin"><color rgb="FFD8E0E9"/></top><bottom style="thin"><color rgb="FFD8E0E9"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $path=tempnam(sys_get_temp_dir(),'council-members-');
        try{
            file_put_contents($path,app(StudentSupportWorkbook::class)->create(collect()));$zip=new \ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Unable to create member workbook.');
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);$zip->addFromString('xl/styles.xml',$styles);
            $workbook=$zip->getFromName('xl/workbook.xml');$workbook=str_replace('name="Student Support"','name="Leadership Members"',$workbook);
            $workbook=str_replace('</workbook>','<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\'Leadership Members\'!$7:$7</definedName><definedName name="_xlnm.Print_Area" localSheetId="0">\'Leadership Members\'!$A$1:$E$'.$last.'</definedName></definedNames></workbook>',$workbook);$zip->addFromString('xl/workbook.xml',$workbook);
            if($images){
                $drawing='<?xml version="1.0"?><xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">';
                $rels='<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
                foreach($images as $index=>$image){
                    $id=$index+1;$scale=min($image['maxWidth']/$image['width'],$image['maxHeight']/$image['height']);$cx=(int)round($image['width']*$scale*9525);$cy=(int)round($image['height']*$scale*9525);$photo=$image['col']===1;$colOffset=$photo?(int)round((96-$cx/9525)/2*9525):38100;$rowOffset=$photo?(int)round((100*96/72-$cy/9525)/2*9525):38100;
                    $zip->addFromString('xl/media/image'.$id.'.png',$image['bytes']);
                    $rels.='<Relationship Id="rId'.$id.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/image'.$id.'.png"/>';
                    $drawing.='<xdr:oneCellAnchor><xdr:from><xdr:col>'.$image['col'].'</xdr:col><xdr:colOff>'.$colOffset.'</xdr:colOff><xdr:row>'.$image['row'].'</xdr:row><xdr:rowOff>'.$rowOffset.'</xdr:rowOff></xdr:from><xdr:ext cx="'.$cx.'" cy="'.$cy.'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="'.$id.'" name="'.$xml($image['name']).'"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rId'.$id.'"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor>';
                }
                $zip->addFromString('xl/drawings/drawing1.xml',$drawing.'</xdr:wsDr>');$zip->addFromString('xl/drawings/_rels/drawing1.xml.rels',$rels.'</Relationships>');
                $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdDrawing" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/></Relationships>');
                $zip->addFromString('[Content_Types].xml',str_replace('</Types>','<Default Extension="png" ContentType="image/png"/><Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/></Types>',$zip->getFromName('[Content_Types].xml')));
            }
            $zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }

    private function image(?string $path,bool $rounded=false): ?array
    {
        return app(StudentCouncilReportImage::class)->read($path,$rounded);
    }
}
