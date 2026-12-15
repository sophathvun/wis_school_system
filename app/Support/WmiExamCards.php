<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Collection;
use ZipArchive;

/** One shared rendered page keeps the card layout identical in all three exports. */
class WmiExamCards
{
    private const WIDTH=2800;
    private const HEIGHT=1933;

    public function data(Collection $records): array
    {
        $pages=[];
        $groups=$records->groupBy(fn($r)=>$r->wmi_year_id.':'.$r->wmi_exam_center_id)->sort(function($a,$b){$x=$a->first();$y=$b->first();return ($y->year->year<=>$x->year->year)?:strnatcasecmp($x->center->name,$y->center->name);});
        foreach($groups as $group){
            $first=$group->first();$year=$first->year;
            $students=$group->sort(fn($a,$b)=>(($a->room_no??PHP_INT_MAX)<=>($b->room_no??PHP_INT_MAX))?:(($a->seat_no??PHP_INT_MAX)<=>($b->seat_no??PHP_INT_MAX))?:strcasecmp($a->student_name,$b->student_name)?:($a->id<=>$b->id))->values();
            foreach($students->chunk(4) as $index=>$chunk)$pages[]=['year'=>$year->year,'center'=>$first->center,'students'=>$chunk->values(),'part'=>$index+1,
                'contestDate'=>$year->contest_date?->format('F d, Y')??'To be announced',
                'examTime'=>$year->exam_start&&$year->exam_end?\Carbon\Carbon::parse($year->exam_start)->format('h:i A').' - '.\Carbon\Carbon::parse($year->exam_end)->format('h:i A'):'To be announced'];
        }
        return ['type'=>'exam-card','title'=>'Exam Card','pages'=>$pages,'orientation'=>'landscape','schoolLogo'=>null,'wmiLogo'=>null];
    }

    public function pageImage(array $page): string { return 'data:image/png;base64,'.base64_encode($this->png($page)); }
    public function pageBytes(array $page): string { return $this->png($page); }

    /** Prepare shared print artwork once per center, without rasterizing student cards. */
    public function printAssets(array $pages): array
    {
        $assets=[];
        foreach($pages as $page){
            $center=$page['center'];$key='wmi-card-center-'.(int)$center->id;
            if(isset($assets[$key]))continue;
            $map=null;$qr=null;$path=$this->mapPath($center->map_image_path);
            if($path){$info=@getimagesize($path);if($info)$map='data:'.$info['mime'].';base64,'.base64_encode(file_get_contents($path));}
            if($center->map_url){
                $matrix=Encoder::encode($center->map_url,ErrorCorrectionLevel::M())->getMatrix();$modules=$matrix->getWidth();$dots='';
                for($row=0;$row<$modules;$row++)for($col=0;$col<$modules;$col++)if($matrix->get($col,$row)===1)$dots.='M'.($col+4).' '.($row+4).'h1v1h-1z';
                $qr='data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.($modules+8).' '.($modules+8).'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="white"/><path d="'.$dots.'"/></svg>');
            }
            $assets[$key]=['map'=>$map,'qr'=>$qr];
        }
        return $assets;
    }

    private function png(array $page): string
    {
        $image=imagecreatetruecolor(self::WIDTH,self::HEIGHT);imagefill($image,0,0,0xffffff);
        try{
            foreach($page['students'] as $index=>$student)$this->card($image,$index%2*1415,intdiv($index,2)*982,$student,$page);
            ob_start();imagepng($image,null,6);return ob_get_clean();
        }finally{imagedestroy($image);}
    }

    private function card(\GdImage $image,int $x,int $y,$student,array $page): void
    {
        $blue=0x4576c4;$navy=0x23538f;$line=0xabb8cb;$center=$page['center'];$w=1384;$h=950;
        imagerectangle($image,$x,$y,$x+$w,$y+$h,$line);imageline($image,$x+intdiv($w,2),$y,$x+intdiv($w,2),$y+$h,$line);
        $map=$this->mapPath($center->map_image_path);
        if($map)$this->picture($image,$map,$x+20,$y+90,640,560);
        else{
            $this->text($image,$center->name,$x+38,$y+230,600,38,$navy,true,'center',3);
            $this->text($image,$center->location,$x+38,$y+410,600,28,0x333333,false,'center',4);
        }
        if($center->map_url){
            $this->qr($image,$center->map_url,$x+36,$y+690,228);
            $this->text($image,'Please scan QR code for the location',$x+300,$y+720,340,36,$navy,false,'left',4);
        }else $this->text($image,$center->location,$x+35,$y+730,610,30,$navy,false,'center',4);
        $right=$x+710;$rw=646;
        $this->text($image,$student->campus_registered?:'Online',$right,$y+8,$rw-8,19,0x666666,false,'right');
        $this->picture($image,public_path('images/wmi_logo.png'),$right+225,$y+37,195,195);
        $this->text($image,'WMI '.$page['year'],$right,$y+246,$rw,58,$blue,true,'center');
        $this->text($image,'Preliminary Round (Cambodia)',$right,$y+320,$rw,29,$blue,true,'center');
        imagefilledrectangle($image,$right,$y+368,$right+$rw,$y+427,$blue);
        $this->text($image,'SCHEDULE',$right,$y+379,$rw,32,0xffffff,true,'center');
        $this->text($image,'Contest Date: '.$page['contestDate'],$right+10,$y+448,$rw-20,27,0x111111,false,'left');
        $this->text($image,'Time: '.$page['examTime'],$right+10,$y+495,$rw-20,27,0x111111,false,'left');
        $this->text($image,'Exam Center: '.$center->name,$right+10,$y+541,$rw-20,25,0x111111,false,'left',2);
        $school=$student->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($student->school?->name_en?:'');
        foreach([['School',$school,650,65],['Campus',$student->campus_study,723,43],['Name',$student->student_name,774,60],['Grade',$student->grade_contest==='K'?'K (Grade 0)':$student->grade_contest,842,45]] as [$label,$value,$top,$height]){
            $this->field($image,$right,$y+$top,$rw,$height,$label,(string)$value,$label==='Grade');
        }
        $this->field($image,$right,$y+895,320,45,'Room No.',(string)($student->room_no??'—'),true);
        $this->field($image,$right+328,$y+895,318,45,'Seat No.',(string)($student->seat_no??'—'),true);
    }

    private function field(\GdImage $image,int $x,int $y,int $w,int $h,string $label,string $value,bool $red=false): void
    {
        $lw=$w>400?160:147;imagefilledrectangle($image,$x,$y,$x+$lw,$y+$h,0x4576c4);imagerectangle($image,$x,$y,$x+$w,$y+$h,0xabb8cb);
        $this->text($image,$label,$x+4,$y+8,$lw-8,27,0xffffff,true,'center');
        $this->text($image,$value,$x+$lw+12,$y+6,$w-$lw-22,$red?33:25,$red?0xed1c24:0x111111,$red,'left',$h>50?2:1);
    }

    private function text(\GdImage $image,string $text,int $x,int $y,int $width,float $size,int $color,bool $bold=false,string $align='left',int $maxLines=1): void
    {
        $font=public_path('fonts/certificates/DejaVuSans'.($bold?'-Bold':'').'.ttf');$text=preg_replace('/\s+/u',' ',trim($text));
        $measure=fn($t,$s)=>imagettfbbox($s,0,$font,$t)[2];
        $lines=[];
        do{
            $lines=[''];foreach(preg_split('/\s+/u',$text,-1,PREG_SPLIT_NO_EMPTY) as $word){$i=count($lines)-1;$test=trim($lines[$i].' '.$word);if($lines[$i]!==''&&$measure($test,$size)>$width)$lines[]=$word;else $lines[$i]=$test;}
            $fits=count($lines)<=$maxLines&&max(array_map(fn($t)=>$measure($t,$size),$lines))<=$width;
            if(!$fits)$size-=1;
        }while(!$fits&&$size>12);
        foreach($lines as $i=>$line){$offset=$align==='center'?($width-$measure($line,$size))/2:($align==='right'?$width-$measure($line,$size):0);imagettftext($image,$size,0,(int)($x+$offset),(int)($y+$size+$i*$size*1.28),$color,$font,$line);}
    }

    private function picture(\GdImage $canvas,string $path,int $x,int $y,int $width,int $height): void
    {
        $image=@imagecreatefromstring(file_get_contents($path));if(!$image)return;
        try{$scale=min($width/imagesx($image),$height/imagesy($image));$w=(int)round(imagesx($image)*$scale);$h=(int)round(imagesy($image)*$scale);imagecopyresampled($canvas,$image,$x+(int)(($width-$w)/2),$y+(int)(($height-$h)/2),0,0,$w,$h,imagesx($image),imagesy($image));}finally{imagedestroy($image);}
    }

    private function mapPath(?string $relative): ?string
    {
        if(!$relative)return null;$root=realpath(storage_path('app/public'));$path=realpath(storage_path('app/public/'.ltrim($relative,'/\\')));
        return $root&&$path&&str_starts_with(strtolower($path),strtolower($root.DIRECTORY_SEPARATOR))&&is_file($path)?$path:null;
    }

    private function qr(\GdImage $image,string $url,int $x,int $y,int $size): void
    {
        $matrix=Encoder::encode($url,ErrorCorrectionLevel::M())->getMatrix();$modules=$matrix->getWidth();$unit=max(1,(int)floor($size/($modules+8)));
        imagefilledrectangle($image,$x,$y,$x+$size,$y+$size,0xffffff);
        for($row=0;$row<$modules;$row++)for($col=0;$col<$modules;$col++)if($matrix->get($col,$row)===1){$left=$x+($col+4)*$unit;$top=$y+($row+4)*$unit;imagefilledrectangle($image,$left,$top,$left+$unit-1,$top+$unit-1,0x000000);}
    }

    public function xlsx(array $data): string
    {
        $path=tempnam(sys_get_temp_dir(),'wmi-cards-');file_put_contents($path,app(AttendanceRecordExport::class)->tableXlsx('','',[''],[],[10]));$zip=new ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot create exam card workbook.');
            $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$pkg='http://schemas.openxmlformats.org/package/2006/relationships';
            $book='<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets>';$rels='<Relationships xmlns="'.$pkg.'">';$names='';
            $types=new \DOMDocument;$types->loadXML($zip->getFromName('[Content_Types].xml'));
            $png=$types->createElementNS($types->documentElement->namespaceURI,'Default');$png->setAttribute('Extension','png');$png->setAttribute('ContentType','image/png');$types->documentElement->appendChild($png);
            foreach($data['pages']?:[null] as $index=>$page){
                $id=$index+1;$name='EXAM CARDS '.$id;
                $book.='<sheet name="'.$name.'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';$rels.='<Relationship Id="rId'.$id.'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.$id.'.xml"/>';
                $names.='<definedName name="_xlnm.Print_Area" localSheetId="'.$index.'">\''.$name.'\'!$A$1:$A$40</definedName>';
                $rows='';
                for($row=1;$row<=40;$row++)$rows.='<row r="'.$row.'" ht="13.75" customHeight="1">'.($row===1&&!$page?'<c r="A1" t="inlineStr"><is><t>No candidates found</t></is></c>':'').'</row>';
                $zip->addFromString('xl/worksheets/sheet'.$id.'.xml','<worksheet xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:A40"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews><cols><col min="1" max="1" width="151" customWidth="1"/></cols><sheetData>'.$rows.'</sheetData><printOptions horizontalCentered="1"/><pageMargins left="0.31496" right="0.31496" top="0.31496" bottom="0.31496" header="0" footer="0"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="1"/>'.($page?'<drawing r:id="rId1"/>':'').'</worksheet>');
                if($page){
                    $zip->addFromString('xl/media/cards'.$id.'.png',$this->png($page));
                    $zip->addFromString('xl/worksheets/_rels/sheet'.$id.'.xml.rels','<Relationships xmlns="'.$pkg.'"><Relationship Id="rId1" Type="'.$rel.'/drawing" Target="../drawings/drawing'.$id.'.xml"/></Relationships>');
                    $zip->addFromString('xl/drawings/_rels/drawing'.$id.'.xml.rels','<Relationships xmlns="'.$pkg.'"><Relationship Id="rId1" Type="'.$rel.'/image" Target="../media/cards'.$id.'.png"/></Relationships>');
                    $zip->addFromString('xl/drawings/drawing'.$id.'.xml','<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="'.$rel.'"><xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from><xdr:ext cx="10116000" cy="6984000"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="Four WMI Exam Cards"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="10116000" cy="6984000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>');
                }
                foreach(['/xl/worksheets/sheet'.$id.'.xml'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml',...($page?['/xl/drawings/drawing'.$id.'.xml'=>'application/vnd.openxmlformats-officedocument.drawing+xml']:[])] as $part=>$mime){
                    $found=false;foreach($types->documentElement->childNodes as $child)if($child instanceof \DOMElement&&$child->getAttribute('PartName')===$part)$found=true;
                    if(!$found){$node=$types->createElementNS($types->documentElement->namespaceURI,'Override');$node->setAttribute('PartName',$part);$node->setAttribute('ContentType',$mime);$types->documentElement->appendChild($node);}
                }
            }
            $book.='</sheets><definedNames>'.$names.'</definedNames><calcPr calcMode="autoNoTable" iterate="1" iterateCount="100" iterateDelta="0.001"/></workbook>';
            $rels.='<Relationship Id="rId'.(max(1,count($data['pages']))+1).'" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>';
            $zip->addFromString('xl/workbook.xml',$book);$zip->addFromString('xl/_rels/workbook.xml.rels',$rels);$zip->addFromString('[Content_Types].xml',$types->saveXML());$zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
