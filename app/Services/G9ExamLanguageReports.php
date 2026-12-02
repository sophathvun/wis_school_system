<?php

namespace App\Services;

use App\Models\G9ExamLanguageSelection;
use App\Support\G9CandidateReport;
use Mpdf\Config\{ConfigVariables,FontVariables};
use Mpdf\Mpdf;

class G9ExamLanguageReports
{
    public const TITLES=['list'=>'បញ្ជីសិស្សជ្រើសរើសភាសាប្រឡង','campus'=>'ស្ថិតិសិស្សជ្រើសរើសភាសាប្រឡងតាមសាខា','all'=>'ស្ថិតិសិស្សជ្រើសរើសភាសាប្រឡងគ្រប់សាខា'];
    public const LANGUAGES=['khmer'=>'ប្រឡងភាសាខ្មែរ','english'=>'ប្រឡងភាសាអង់គ្លេស','not_exam'=>'មិនប្រឡង'];

    private function cell($value,string $style='',int $colspan=1,int $rowspan=1): array
    {return compact('value','style','colspan','rowspan');}

    public function pages($enrollments,string $year,string $type): array
    {
        $selections=G9ExamLanguageSelection::where('academic_year_id',$enrollments->first()->academic_year_id)->whereIn('student_id',$enrollments->pluck('student_id'))->get()->keyBy('student_id');
        $rows=$enrollments->map(function($e)use($selections){
            $group=G9ExamLanguageForms::groupLabel($e);$code=strtoupper(str_replace('Ⅲ','III',$group));
            return ['name_kh'=>$e->student->full_name_kh,'name_en'=>$e->student->full_name_en,'student_code'=>$e->student->student_id,
                'grade'=>G9ExamLanguageForms::classLabel($e->schoolClass?->class_name),'group'=>$group,
                'campus_id'=>$e->campus_id,'campus'=>$e->campus?->campus_name_kh?:$e->campus?->campus_name_en,
                'female'=>in_array(mb_strtolower(trim((string)$e->student->gender)),['female','f','ស្រី'],true),
                'study'=>in_array($code,['M','A'],true)?'pt':($code==='III'?'full':null),
                'language'=>$selections->get($e->student_id)?->exam_language];
        });
        $pages=[];$base=['custom_title'=>self::TITLES[$type],'year'=>$year,'header'=>true,'signature'=>false,'footer'=>[],'notes'=>[],
            'orientation'=>$type==='all'?'landscape':'portrait','type'=>$type,'office_date'=>G9CandidateReport::khmerDate(now('Asia/Phnom_Penh')->format('Y-m-d'))];
        if($type==='list'){
            foreach($rows->chunk(25) as $chunk){
                $table=['widths'=>[6,24,24,15,10,8,20],'caption'=>'','headers'=>[array_map(fn($v)=>$this->cell($v,'blue'),['ល.រ','ឈ្មោះជាភាសាខ្មែរ','ឈ្មោះជាភាសាអង់គ្លេស','អត្តលេខ','ថ្នាក់','ក្រុម','ភាសាប្រឡង'])],'rows'=>[]];
                foreach($chunk as $index=>$row)$table['rows'][]=['cells'=>array_map(fn($v)=>$this->cell($v[0],$v[1]),[[$index+1,''],[$row['name_kh'],'left'],[$row['name_en'],'left'],[$row['student_code'],''],[$row['grade'],''],[$row['group'],''],[$this->language($row['language']),'']])];
                $pages[]=$base+['tables'=>[$table]];
            }
        }elseif($type==='campus'){
            foreach($rows->groupBy('campus_id') as $campus){
                $table=['widths'=>[40,15,15,30],'caption'=>$campus->first()['campus'],'headers'=>[array_map(fn($v)=>$this->cell($v,'blue'),['ភាសាប្រឡង','សិស្សសរុប','ស្រី','ផ្សេងៗ'])],'rows'=>[]];
                foreach(self::LANGUAGES+['unselected'=>'មិនទាន់ជ្រើសរើស'] as $key=>$label){
                    $counted=$campus->filter(fn($r)=>($r['language']??'unselected')===$key);
                    $table['rows'][]=['cells'=>[$this->cell($label,'left'),$this->cell($counted->count()),$this->cell($counted->where('female',true)->count()),$this->cell('')]];
                }
                $table['rows'][]=['total'=>true,'cells'=>[$this->cell('សរុប','left'),$this->cell($campus->count()),$this->cell($campus->where('female',true)->count()),$this->cell('')]];
                $pages[]=$base+['tables'=>[$table],'campus_signatures'=>true,'campus_id'=>(int)$campus->first()['campus_id']];
            }
        }else{
            $table=['widths'=>[4,27,7,7,...array_fill(0,18,6)],'caption'=>'','headers'=>[
                [$this->cell('ល.រ','blue',1,3),$this->cell('ឈ្មោះសាខា','blue',1,3),$this->cell('សិស្សសរុប','blue',2,2),$this->cell('សិស្សរៀនមួយពេល (PT. Students)','pale-green',6),$this->cell('សិស្សរៀនពេញមួយថ្ងៃ (Full-day students)','pale-yellow',6),$this->cell('សរុប','blue',6)],
                [...array_map(fn($v)=>$this->cell($v,'pale-green',2),array_values(self::LANGUAGES)),...array_map(fn($v)=>$this->cell($v,'pale-yellow',2),array_values(self::LANGUAGES)),...array_map(fn($v)=>$this->cell($v,'blue',2),array_values(self::LANGUAGES))],
                array_map(fn($i)=>$this->cell($i%2===0?'សរុប':'ស្រី',$i<2?'blue':($i<8?'pale-green':($i<14?'pale-yellow':'blue'))),range(0,19)),
            ],'rows'=>[]];
            $campuses=$rows->groupBy('campus_id');
            foreach($campuses as $campus)$table['rows'][]=['cells'=>$this->statisticsCells($campus,count($table['rows'])+1,$campus->first()['campus'])];
            $grand=['total'=>true,'cells'=>$this->statisticsCells($rows,'','សរុប')];
            foreach(collect($table['rows'])->chunk(12) as $i=>$chunk){
                $pageTable=$table;$pageTable['rows']=$chunk->values()->all();
                if($i===(int)ceil($campuses->count()/12)-1)$pageTable['rows'][]=$grand;
                $pages[]=$base+['tables'=>[$pageTable],'academic_office'=>true];
            }
        }
        $unselected=$rows->whereNull('language')->count();$unclassified=$rows->whereNull('study')->count();
        foreach($pages as $index=>&$page){
            $page['page']=$index+1;$page['pages']=count($pages);
            if($type==='all'){
                $page['notes'][]='មិនទាន់ជ្រើសរើសភាសាប្រឡង៖ '.$unselected.' នាក់។ មិនទាន់កំណត់ក្រុម M/A/III៖ '.$unclassified.' នាក់។';
                foreach($rows->groupBy('campus_id') as $campus){
                    $pending=$campus->whereNull('language')->count();$unknown=$campus->whereNull('study')->count();
                    if($pending||$unknown)$page['notes'][]=$campus->first()['campus'].' — មិនទាន់ជ្រើសរើស៖ '.$pending.'; មិនទាន់កំណត់ក្រុម៖ '.$unknown;
                }
            }
            if($type==='campus')$page['footer']=['ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........','រៀបចំដោយ៖ ................................     អនុម័តដោយ៖ ................................'];
        }
        unset($page);
        return app(ExamLanguageSignoffs::class)->attach($pages,'g9',(int)$enrollments->first()->academic_year_id);
    }

    private function language(?string $value): string
    {return ['english'=>'English','khmer'=>'Khmer','not_exam'=>'Not Exam'][$value]??'Not selected';}

    private function statisticsCells($rows,$number,string $campus): array
    {
        $cells=[$this->cell($number),$this->cell($campus,'left'),$this->cell($rows->count()),$this->cell($rows->where('female',true)->count())];
        foreach(['pt','full','all'] as $study)foreach(array_keys(self::LANGUAGES) as $language){
            $matching=$rows->filter(fn($r)=>$r['language']===$language&&($study==='all'||$r['study']===$study));
            $style=$study==='pt'?'pale-green':($study==='full'?'pale-yellow':'blue');
            $cells[]=$this->cell($matching->count(),$style);$cells[]=$this->cell($matching->where('female',true)->count(),$style);
        }
        return $cells;
    }

    public function excel(array $pages,?string $logo): string
    {
        $content=app(\App\Support\G9ResultWorkbook::class)->generate($pages,'language');
        if(!$logo||!preg_match('#^data:image/(png|jpeg|webp);base64,(.+)$#s',$logo,$match))return $content;
        $bytes=base64_decode($match[2],true);$size=$bytes?getimagesizefromstring($bytes):false;if(!$size)return $content;
        if($match[1]==='webp'){
            $image=imagecreatefromstring($bytes);if(!$image)return $content;
            ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);$extension='png';
        }else $extension=$match[1]==='jpeg'?'jpg':'png';
        $path=tempnam(sys_get_temp_dir(),'g9-language-logo-');file_put_contents($path,$content);
        try{
            $zip=new \ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Unable to prepare the Excel report logo.');
            $ns='http://schemas.openxmlformats.org/';$zip->addFromString('xl/media/language-logo.'.$extension,$bytes);
            $types=$zip->getFromName('[Content_Types].xml');
            $types=str_replace('</Types>','<Default Extension="'.$extension.'" ContentType="image/'.($extension==='jpg'?'jpeg':'png').'"/></Types>',$types);
            $ratio=min(130/$size[0],90/$size[1]);$cx=(int)round($size[0]*$ratio*9525);$cy=(int)round($size[1]*$ratio*9525);
            foreach($pages as $i=>$page){
                $n=$i+1;$sheet='xl/worksheets/sheet'.$n.'.xml';$xml=$zip->getFromName($sheet);
                $xml=str_replace('<worksheet xmlns=', '<worksheet xmlns:r="'.$ns.'officeDocument/2006/relationships" xmlns=',$xml);
                $xml=str_replace('</worksheet>','<drawing r:id="languageLogo"/></worksheet>',$xml);$zip->addFromString($sheet,$xml);
                $zip->addFromString('xl/worksheets/_rels/sheet'.$n.'.xml.rels','<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="languageLogo" Type="'.$ns.'officeDocument/2006/relationships/drawing" Target="../drawings/language'.$n.'.xml"/></Relationships>');
                $zip->addFromString('xl/drawings/language'.$n.'.xml','<?xml version="1.0"?><xdr:wsDr xmlns:xdr="'.$ns.'drawingml/2006/spreadsheetDrawing" xmlns:a="'.$ns.'drawingml/2006/main"><xdr:absoluteAnchor><xdr:pos x="47625" y="47625"/><xdr:ext cx="'.$cx.'" cy="'.$cy.'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="School report logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip xmlns:r="'.$ns.'officeDocument/2006/relationships" r:embed="logo"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:absoluteAnchor></xdr:wsDr>');
                $zip->addFromString('xl/drawings/_rels/language'.$n.'.xml.rels','<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="logo" Type="'.$ns.'officeDocument/2006/relationships/image" Target="../media/language-logo.'.$extension.'"/></Relationships>');
                $types=str_replace('</Types>','<Override PartName="/xl/drawings/language'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/></Types>',$types);
            }
            $zip->addFromString('[Content_Types].xml',$types);$zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }

    public function pdf(array $pages,?string $logo): string
    {
        $folder=storage_path('app/private/g9-report-pdf');if(!is_dir($folder))mkdir($folder,0755,true);
        $pdf=new Mpdf(['mode'=>'utf-8','format'=>$pages[0]['orientation']==='landscape'?'A4-L':'A4','tempDir'=>$folder,
            'margin_left'=>8,'margin_right'=>8,'margin_top'=>8,'margin_bottom'=>8,
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['languagebody'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF],'languageheading'=>['R'=>'KhmerOSmuollight.ttf','useOTL'=>0xFF],'languageornament'=>['R'=>'Tacteing.ttf']],
            'default_font'=>'languagebody','default_font_size'=>9]);
        $pdf->SetTitle($pages[0]['custom_title']);
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/g9-exam-language-report.css')),\Mpdf\HTMLParserMode::HEADER_CSS);
        foreach($pages as $index=>$page){if($index)$pdf->AddPage();$pdf->WriteHTML(view($page['report_page_view']??'g9-national-exams.exam-language-report-page',compact('page','logo'))->render());}
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }
}
