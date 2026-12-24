<?php
namespace App\Support;

use App\Models\ScholarshipAnswerSheet;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

/** WMI print geometry is versioned independently of scholarship sheets. */
class WmiAnswerSheetLayout extends ScholarshipAnswerSheetLayout
{
    public const VERSION=101;

    public function identityOrigin(int $layoutVersion): array
    {return $layoutVersion===self::VERSION?[724,320]:parent::identityOrigin($layoutVersion);}

    protected function whitePoint(int $layoutVersion): array
    {return $layoutVersion===self::VERSION?[940,600]:parent::whitePoint($layoutVersion);}

    public function questions(int $count,array $choices,int $layoutVersion=1): array
    {
        if($layoutVersion!==self::VERSION)return parent::questions($count,$choices,$layoutVersion);
        if(!$count||!$choices)return [];
        $rows=[];$perColumn=(int)ceil($count/2);$step=min($count<=10?70:56,450/max(1,$perColumn-1));
        $choiceStep=min(43,205/max(1,count($choices)-1));$radius=min($count<=10?20:17,$step*.38,$choiceStep*.43);
        for($i=0;$i<$count;$i++){
            $x=190+intdiv($i,$perColumn)*365;$y=820+($i%$perColumn)*$step;
            $rows[]=['number'=>$i+1,'x'=>$x,'y'=>$y,'heading'=>false,'font'=>min(32,$step*.65),'label_font'=>$radius*1.15,
                'dots'=>array_map(fn($j)=>['label'=>(string)$choices[$j],'x'=>(int)round($x+60+$j*$choiceStep),'y'=>(int)round($y),'radius'=>$radius],array_keys($choices))];
        }
        return $rows;
    }

    public function svg(ScholarshipAnswerSheet $sheet,?string $logo=null): string
    {
        $s=$sheet->snapshot;
        if(($s['layout_version']??1)!==self::VERSION)return parent::svg($sheet,$logo);
        $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_XML1,'UTF-8');
        $svg='<svg xmlns="http://www.w3.org/2000/svg" width="210mm" height="297mm" viewBox="0 0 1000 1414" role="img" aria-label="WMI answer sheet"><title>WMI PRELIMINARY ROUND · Set '.$e($s['paper_version']).' - Grade '.$e($s['grade']).'</title><rect width="1000" height="1414" fill="white"/><defs><linearGradient id="wmiBlue" x2="0" y2="1"><stop stop-color="#009bd7"/><stop offset="1" stop-color="#004b95"/></linearGradient></defs>';
        $text=function($x,$y,$v,$size=18,$bold=false,$anchor='start',$color='black')use(&$svg,$e){$svg.='<text x="'.$x.'" y="'.$y.'" font-family="Arial, sans-serif" font-size="'.$size.'" font-weight="'.($bold?'700':'400').'" text-anchor="'.$anchor.'" fill="'.$color.'">'.$e($v).'</text>';};
        $fit=fn($v,$size,$width)=>min($size,$width/max(1,mb_strwidth((string)$v))/.61);
        $svg.='<path d="M0 0H690L150 245 0 177Z" fill="#e7e7e7"/><path d="M0 0H678L150 239 0 170Z" fill="#8bd7f2"/><path d="M0 0H575L150 239 0 145Z" fill="url(#wmiBlue)"/><path d="M0 134 150 239 378 151 0 175Z" fill="#00ade3" opacity=".6"/>';
        if($logo)$svg.='<image href="'.$e($logo).'" x="64" y="23" width="119" height="125"/>';
        foreach(['World','Mathematics','Invitational'] as $i=>$line)$text(201,62+$i*27,$line,25,true,'start','white');
        // Uploaded branding lives in storage; also support the original static asset path.
        foreach([storage_path('app/public/images/wmi-examination-committee.png'),public_path('images/wmi-examination-committee.png')] as $committeeLogo){
            if(!is_file($committeeLogo)||!is_readable($committeeLogo))continue;
            $svg.='<image href="data:image/png;base64,'.base64_encode(file_get_contents($committeeLogo)).'" x="545" y="91" width="40" height="43" preserveAspectRatio="xMidYMid meet" aria-label="WMI Examination Committee logo"/>';
            break;
        }
        $text(592,108,'WMI Examination',12);$text(592,122,'Committee',12);
        $svg.='<polygon points="349,158 349,191 377,175" fill="#008bc7"/><polygon points="349,158 362,166 349,174" fill="#aaa"/><rect x="672" y="153" width="14" height="81" fill="#d1ad67"/>';
        $text(384,186,'Preliminary Round',33);
        $text(286,229,$s['year'].' ANSWER SHEET',30);
        $svg.='<rect x="624" y="195" width="38" height="39" rx="7" fill="black"/>';
        $text(643,226,$s['paper_version'],32,true,'middle','white');
        $text(830,274,$s['grade'],250,true,'middle');$text(625,264,'GRADE',17);
        $svg.='<path d="M691 259H724" stroke="#999" stroke-width="1.5"/><ellipse cx="729" cy="259" rx="5" ry="5" fill="#999"/>';
        $text(52,345,'Name',22);$text(157,345,':',22);
        $svg.='<text x="178" y="345" font-family="Arial, sans-serif" font-size="'.$fit($s['name'],30,385).'" font-weight="700" data-answer-student-name="" data-fit-width="385" data-max-font-size="30">'.$e($s['name']).'</text>';
        // School shares this line with the absence instructions, which start at x=418.
        // Reserve a 16-unit gap and fit the complete school name into the remaining width.
        $school=(string)($s['school']??'');
        $schoolSize=min(12,221/max(1,mb_strwidth($school))/.70);
        $svg.='<text x="181" y="363" font-family="Arial, sans-serif" font-size="'.$schoolSize.'" data-answer-fit-text="" data-fit-width="221" data-max-font-size="12">'.$e($school).'</text>';
        $text(52,397,'Room No. :',21);$text(183,397,$s['room'],29,true);$text(233,397,'Seat No.:',21);$text(329,397,$s['seat'],29,true);
        $svg.='<rect x="418" y="356" width="154" height="54" rx="4" fill="#f1f3f5" stroke="#dce1e7"/><polygon points="578,356 594,383 578,410" fill="#aaa"/><rect x="603" y="323" width="85" height="85" rx="5" fill="white" stroke="black" stroke-width="1.2"/>';
        $text(444,372,'Write',12);$text(482,372,'A',13,true,'start','#ed2024');$text(496,372,'in the box',12);$text(495,386,'for Absent Student',12,false,'middle');$text(495,400,'For invigilator only',11,false,'middle');
        [$cx,$cy]=$this->identityOrigin(self::VERSION);
        foreach($this->bits($sheet->token) as $i=>$bit)if($bit==='1')$svg.='<rect x="'.($cx+($i%12)*10).'" y="'.($cy+intdiv($i,12)*10).'" width="10" height="10" fill="black"/>';
        $text($cx,414,'Sheet identification',10);
        $qr='data:image/png;base64,'.base64_encode((new Writer(new GDLibRenderer(264,4)))->writeString(($s['qr_prefix']??'WMI-AS:').$sheet->token));
        $svg.='<image href="'.$qr.'" x="849" y="307" width="105.6" height="105.6"/>';$text(902,416,'Code: '.$s['code'],8,false,'middle');
        $svg.='<rect x="45" y="440" width="898" height="68" rx="6" fill="white" stroke="#777" stroke-width=".8"/>';
        $choices=$s['choices'];$instruction='Problems 1 to '.$s['question_count'].'. Choose the best answer from ('.$choices[0].')–('.end($choices).') and completely fill in the';
        $text(66,470,$instruction,$fit($instruction,16,650));$text(66,491,'circle for your answer. Erase cleanly any answer you wish to change.',16);
        $svg.='<path d="M725 447V501 M825 447V501" stroke="#888" stroke-width=".7"/>';
        $text(738,458,'✓',18,true,'start','#13ad33');$text(756,458,'CORRECT',10);$text(836,458,'×',18,true,'start','#ed2024');$text(852,458,'WRONG',10);
        $svg.='<ellipse cx="775" cy="482" rx="14" ry="14" fill="#888" stroke="black" stroke-width="1.5"/>';
        foreach([845,879,913] as $x)$svg.='<ellipse cx="'.$x.'" cy="482" rx="14" ry="14" fill="white" stroke="black" stroke-width="1.5"/>';
        $svg.='<ellipse cx="845" cy="486" rx="10" ry="5" fill="black"/><path d="M873 474L885 490 M885 474L873 490 M905 482L911 489L923 472" fill="none" stroke="black" stroke-width="2.5"/>';
        $text(525,722,'Answer',43,true,'middle');
        foreach($this->questions($s['question_count'],$choices,self::VERSION) as $row){
            $text($row['x']+29,$row['y']+$row['font']*.32,$row['number'],$row['font'],false,'end');
            foreach($row['dots'] as $dot){$svg.='<circle cx="'.$dot['x'].'" cy="'.$dot['y'].'" r="'.$dot['radius'].'" fill="white" stroke="black" stroke-width="2"/>';$text($dot['x'],$dot['y']+$row['label_font']*.34,$dot['label'],$row['label_font'],false,'middle');}
        }
        foreach([...self::MARKERS,[35,755],[965,755]] as [$x,$y])$svg.='<rect x="'.($x-18).'" y="'.($y-18).'" width="36" height="36" fill="white"/><rect x="'.($x-15).'" y="'.($y-15).'" width="30" height="30" fill="black"/>';
        return $svg.'</svg>';
    }
}
