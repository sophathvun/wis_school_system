<?php

namespace App\Services;

use App\Models\G12ExamLanguageSelection;
use App\Support\ExcelTemplateCompatibility;
use App\Support\G9CandidateReport;
use ZipArchive;

class G12ExamLanguageMoeysCombinedWorkbook extends G12ExamLanguageMoeysWorkbook
{
    protected bool $compactRows=true;
    public function combined($rows, string $year, string $language): string
    {
        $path=tempnam(sys_get_temp_dir(),'g12-moeys-combined-');
        copy(resource_path('templates/g12-exam-language-moeys-combined-'.$language.'.xlsx'),$path);
        $this->templatePath=$path;
        $this->contextEnrollment=$rows->first();
        $selections=G12ExamLanguageSelection::where('academic_year_id',$rows->first()->academic_year_id)
            ->whereIn('student_id',$rows->pluck('student_id'))->get()->keyBy('student_id');
        $streams=$language==='khmer'?['science','social_science']:['science'];
        $groups=[];
        try {
            foreach($streams as $index=>$stream){
                $groups[$stream]=$rows->filter(fn($row)=>$selections->get($row->student_id)?->exam_stream===$stream)->values();
                $this->sheetNumber=$index+1;
                $bytes=parent::generate($groups[$stream],$year,$stream,$language);
                file_put_contents($path,$bytes);
            }
            $zip=new ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot open combined MoEYS workbook.');
            $statsSheet=count($streams)+1;
            [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet'.$statsSheet.'.xml'));
            $campus=$rows->first()->campus;
            $province=trim((string)$campus?->addressProvince?->province_name_kh);
            $location=$province===''||str_contains($province,'ភ្នំពេញ')?'រាជធានីភ្នំពេញ':'ខេត្ត'.preg_replace('/^ខេត្ត\s*/u','',$province);
            $this->put($doc,$xp,'A4','មន្ទីរអប់រំ យុវជន និងកីឡា '.$location);
            // Reuse the list's normalized school/campus heading.
            [$listDoc,$listXp]=$this->xml($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->put($doc,$xp,'A5',$listXp->evaluate('string(//s:c[@r="A4"]/s:is/s:t)'));
            $this->put($doc,$xp,'A7','សម្រាប់ឆ្នាំសិក្សា៖ '.G9CandidateReport::digits($year));
            $female=fn($group)=>$group->filter(fn($row)=>in_array(mb_strtolower(trim((string)$row->student->gender)),['female','f','ស្រី'],true))->count();
            $science=$groups['science'];$social=$groups['social_science']??collect();
            // WIS students use English in each stream's general-education block.
            foreach(range('A','V') as $column)$this->put($doc,$xp,$column.'12',0);
            foreach(['A'=>$science->count(),'B'=>$female($science),'I'=>$science->count(),'J'=>$female($science),'K'=>$social->count(),'L'=>$female($social),'S'=>$social->count(),'T'=>$female($social),'U'=>$science->count()+$social->count(),'V'=>$female($science)+$female($social)] as $column=>$count)$this->put($doc,$xp,$column.'12',$count);
            $signoff=app(ExamLanguageSignoffs::class)->get('g12',(int)$rows->first()->academic_year_id,(int)$rows->first()->campus_id);
            $dates=!empty($signoff['approved_date'])
                ?app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines($signoff['approved_date'],$campus)
                :['ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........','ធ្វើនៅ.......... ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........'];
            $this->put($doc,$xp,'O14',$dates[0]);$this->put($doc,$xp,'O15',$dates[1]);
            $zip->addFromString('xl/worksheets/sheet'.$statsSheet.'.xml',$doc->saveXML());
            // Count current students whose latest earlier national-exam record is failed.
            $repeaterSheet=$statsSheet+1;
            [$repeaterDoc,$repeaterXp]=$this->xml($zip->getFromName('xl/worksheets/sheet'.$repeaterSheet.'.xml'));
            $repeaters=app(G12ExamRepeaters::class)->forEnrollments($rows);
            $repeatScience=$science->filter(fn($row)=>isset($repeaters[$row->id]));
            $repeatSocial=$social->filter(fn($row)=>isset($repeaters[$row->id]));
            foreach(range('A','V') as $column)$this->put($repeaterDoc,$repeaterXp,$column.'13',0);
            foreach(['A'=>$repeatScience->count(),'B'=>$female($repeatScience),'I'=>$repeatScience->count(),'J'=>$female($repeatScience),
                'K'=>$repeatSocial->count(),'L'=>$female($repeatSocial),'S'=>$repeatSocial->count(),'T'=>$female($repeatSocial),
                'U'=>$repeatScience->count()+$repeatSocial->count(),'V'=>$female($repeatScience)+$female($repeatSocial)] as $column=>$count)
                $this->put($repeaterDoc,$repeaterXp,$column.'13',$count);
            $this->put($repeaterDoc,$repeaterXp,'A5',$listXp->evaluate('string(//s:c[@r="A4"]/s:is/s:t)'));
            $this->put($repeaterDoc,$repeaterXp,'O15',$dates[0]);
            $this->put($repeaterDoc,$repeaterXp,'O16',$dates[1]);
            $zip->addFromString('xl/worksheets/sheet'.$repeaterSheet.'.xml',$repeaterDoc->saveXML());
            ExcelTemplateCompatibility::clean($zip);$zip->close();
            return file_get_contents($path);
        } finally {
            $this->templatePath=null;$this->contextEnrollment=null;$this->sheetNumber=1;
            unlink($path);
        }
    }
}
