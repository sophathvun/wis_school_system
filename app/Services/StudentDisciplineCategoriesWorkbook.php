<?php
namespace App\Services;

class StudentDisciplineCategoriesWorkbook
{
    public function create($categories,bool $specificIssues=false,?string $logoPath=null,bool $levels=false,bool $consequences=false): string
    {
        if($specificIssues)return app(StudentDisciplineIssuesWorkbook::class)->create($categories,$logoPath);
        $xml=fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_XML1,'UTF-8');
        $cell=fn($ref,$value,$style=0)=>'<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$xml($value).'</t></is></c>';
        $title=$specificIssues?'Specific Issue List':'Case Categories';$titleKh=$specificIssues?'តារាងបញ្ហាលម្អិត':'តារាងប្រភេទនៃបញ្ញា';$last=$specificIssues?'D':'C';
        if($levels){$title='List of Disciplinary Level';$titleKh='តារាងកម្រិតនៃវិន័យ';$last='D';}
        if($consequences){$title='List of Consequences';$titleKh='List of Consequences';}
        $sheet='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="10" customWidth="1"/><col min="2" max="2" width="40" customWidth="1"/><col min="3" max="3" width="70" customWidth="1"/></cols><sheetData>';
        if($specificIssues)$sheet=str_replace('<col min="2" max="2" width="40" customWidth="1"/><col min="3" max="3" width="70" customWidth="1"/>','<col min="2" max="2" width="30" customWidth="1"/><col min="3" max="3" width="38" customWidth="1"/><col min="4" max="4" width="50" customWidth="1"/>',$sheet);
        if($levels)$sheet=str_replace('<col min="2" max="2" width="40" customWidth="1"/><col min="3" max="3" width="70" customWidth="1"/>','<col min="2" max="2" width="24" customWidth="1"/><col min="3" max="3" width="48" customWidth="1"/><col min="4" max="4" width="48" customWidth="1"/>',$sheet);
        $sheet.='<row r="1" ht="38" customHeight="1">'.$cell('A1',$titleKh,2).'</row><row r="2" ht="26" customHeight="1">'.$cell('A2',$title,1).'</row><row r="4" ht="28" customHeight="1">';
        if($consequences)$sheet=str_replace($cell('A1',$titleKh,2),$cell('A1',''),$sheet);
        foreach($levels?['Number','Level','Consequences','Description']:($specificIssues?['Number','Categories','Specific Issue','Description']:['Number','Case Category Name','Description']) as $index=>$header)$sheet.=$cell(chr(65+$index).'4',$header,1);
        if($consequences)$sheet=str_replace('Case Category Name','Consequence Name',$sheet);
        $sheet.='</row>';
        $merges=['A1:'.$last.'1','A2:'.$last.'2'];$issueNumber=0;$previousParent=null;
        if($specificIssues){
            $groups=$categories->groupBy('parent_id');$categories=$groups->flatten(1)->values();$start=5;
            foreach($groups as $group){$end=$start+$group->count()-1;if($end>$start)$merges[]='B'.$start.':B'.$end;$start=$end+1;}
        }
        foreach($categories as $index=>$category){
            if($specificIssues){$firstInGroup=$index===0||$previousParent!==$category->parent_id;if($firstInGroup)$issueNumber=0;$issueNumber++;$previousParent=$category->parent_id;}
            $row=$index+5;$name=implode("\n",array_filter([$category->name_kh,$category->name_en]));
            $description=$specificIssues||$levels||$consequences?implode("\n",array_filter([$category->description_kh??null,$category->description])):$category->description;
            $parent=$specificIssues?implode("\n",array_filter([$category->category_name_kh,$category->category_name_en])):null;
            $height=max(48,ceil(mb_strlen($name)/30)*20,ceil(mb_strlen($description??'')/($specificIssues?45:65))*20,substr_count($description??'',"\n")*20+20);
            $values=$specificIssues?[$issueNumber,$firstInGroup?$parent:'',$name,$description]:[$index+1,$name,$description];
            if($levels){
                $name=implode(' / ',array_filter([$category->name_kh,$category->name_en]));
                $consequences=$category->assigned_consequences->map(fn($item)=>implode(' / ',array_filter([$item->name_kh,$item->name_en])))->implode('   |   ');
                $values=[$index+1,$name,$consequences,$description];
                $height=max($height,ceil(mb_strlen($consequences)/42)*20,(substr_count($consequences,"\n")+1)*20);
            }
            $sheet.='<row r="'.$row.'" ht="'.min(409,$height).'" customHeight="1">';
            foreach($values as $column=>$value)$sheet.=$cell(chr(65+$column).$row,$value,$column===0?3:0);
            $sheet.='</row>';
        }
        $sheet.='</sheetData><autoFilter ref="A4:'.$last.max(4,$categories->count()+4).'"/><mergeCells count="'.count($merges).'">';
        foreach($merges as $merge)$sheet.='<mergeCell ref="'.$merge.'"/>';
        $sheet.='</mergeCells><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/></worksheet>';
        if($levels||$consequences)$sheet=str_replace('</worksheet>','<headerFooter><oddFooter>&amp;CPage &amp;P of &amp;N</oddFooter></headerFooter></worksheet>',$sheet);
        $path=tempnam(sys_get_temp_dir(),'case-categories-');
        try{
            file_put_contents($path,app(StudentSupportWorkbook::class)->create(collect()));
            $zip=new \ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Unable to create categories workbook.');
            if($logoPath&&\Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath)){
                $image=\Illuminate\Support\Facades\Storage::disk('public')->get($logoPath);
                $source=@imagecreatefromstring($image);
                if($source){
                    $width=imagesx($source);$height=imagesy($source);ob_start();imagepng($source);$image=ob_get_clean();imagedestroy($source);
                    $scale=min(208/$width,80/$height);$cx=(int)round($width*$scale*9525);$cy=(int)round($height*$scale*9525);
                    // Reserve four rows for Logo 1 above the report title.
                    $sheet=preg_replace_callback('/\b([A-Z]+)([0-9]+)\b/',fn($match)=>$match[1].((int)$match[2]+4),$sheet);
                    $sheet=preg_replace_callback('/<row r="([0-9]+)"/',fn($match)=>'<row r="'.((int)$match[1]+4).'"',$sheet);
                    $sheet=str_replace('ySplit="4"','ySplit="8"',$sheet);
                    $sheet=str_replace('<sheetData>','<sheetData><row r="1" ht="22" customHeight="1"/><row r="2" ht="22" customHeight="1"/><row r="3" ht="22" customHeight="1"/><row r="4" ht="8" customHeight="1"/>',$sheet);
                    $sheet=str_replace('</worksheet>','<drawing xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="rIdLogo"/></worksheet>',$sheet);
                    $zip->addFromString('xl/media/school-logo-1.png',$image);
                    $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdLogo" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/></Relationships>');
                    $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdImage" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/school-logo-1.png"/></Relationships>');
                    $zip->addFromString('xl/drawings/drawing1.xml','<?xml version="1.0"?><xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from><xdr:ext cx="'.$cx.'" cy="'.$cy.'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="School Logo 1"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="rIdImage"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>');
                    $types=str_replace('</Types>','<Default Extension="png" ContentType="image/png"/><Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/></Types>',$zip->getFromName('[Content_Types].xml'));
                    $zip->addFromString('[Content_Types].xml',$types);
                }
            }
            $zip->addFromString('xl/worksheets/sheet1.xml',$sheet);
            $zip->addFromString('xl/workbook.xml',str_replace('name="Student Support"','name="'.$title.'"',$zip->getFromName('xl/workbook.xml')));
            $styles=$zip->getFromName('xl/styles.xml');
            $styles=str_replace('<name val="Calibri"/>','<name val="Khmer OS Siemreap"/>',$styles);
            $styles=str_replace('xfId="0"/>','xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',$styles);
            $styles=str_replace('applyFill="1"/>','applyFill="1" applyAlignment="1"><alignment vertical="center" horizontal="center" wrapText="1"/></xf>',$styles);
            $styles=str_replace('<fonts count="2">','<fonts count="3">',$styles);
            $styles=str_replace('</fonts>','<font><sz val="14"/><name val="Khmer OS Muol Light"/></font></fonts>',$styles);
            $styles=str_replace('<cellXfs count="2">','<cellXfs count="3">',$styles);
            $styles=str_replace('</cellXfs>','<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs>',$styles);
            $styles=str_replace('<fills count="3">','<fills count="4">',$styles);
            $styles=str_replace('</fills>','<fill><patternFill patternType="solid"><fgColor rgb="FFEDF3FF"/><bgColor indexed="64"/></patternFill></fill></fills>',$styles);
            $styles=str_replace('<cellXfs count="3">','<cellXfs count="4">',$styles);
            $styles=str_replace('</cellXfs>','<xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="top" wrapText="1"/></xf></cellXfs>',$styles);
            $zip->addFromString('xl/styles.xml',$styles);$zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
