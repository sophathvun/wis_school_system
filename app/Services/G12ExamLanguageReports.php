<?php

namespace App\Services;

use App\Models\G12ExamLanguageSelection;
use App\Support\G9CandidateReport;

class G12ExamLanguageReports
{
    public const TITLES=['campus'=>'ស្ថិតិសិស្សជ្រើសរើសភាសាប្រឡង (សាខា)','all'=>'ស្ថិតិសិស្សជ្រើសរើសភាសាប្រឡង (សរុប)'];
    private function cell($value,string $style='',int $colspan=1,int $rowspan=1): array{return compact('value','style','colspan','rowspan');}
    private function countCells($rows,string $style=''): array{return [$this->cell($rows->count(),$style),$this->cell($rows->where('gender','male')->count(),$style),$this->cell($rows->where('gender','female')->count(),$style)];}
    private function category($row): string{return match(true){$row['language']==='not_exam'=>'not_exam',$row['language']==='english'&&$row['stream']==='science'=>'english_science',$row['language']==='khmer'&&$row['stream']==='science'=>'khmer_science',$row['language']==='khmer'&&$row['stream']==='social_science'=>'khmer_social',default=>'other'};}
    public function pages($enrollments,string $year,string $type): array
    {
        $selections=G12ExamLanguageSelection::where('academic_year_id',$enrollments->first()->academic_year_id)->whereIn('student_id',$enrollments->pluck('student_id'))->get()->keyBy('student_id');
        $rows=$enrollments->map(function($e)use($selections){$s=$selections->get($e->student_id);$group=strtoupper(str_replace('Ⅲ','III',G12ExamLanguageChoices::groupLabel($e)));return ['campus_id'=>$e->campus_id,'campus'=>$e->campus?->campus_name_kh?:$e->campus?->campus_name_en,'study'=>in_array($group,['A','M'],true)?'pt':($group==='III'?'full':'other'),'gender'=>match(mb_strtolower(trim((string)$e->student->gender))){'male','m','ប្រុស'=>'male','female','f','ស្រី'=>'female',default=>'other'},'language'=>$s?->exam_language,'stream'=>$s?->exam_stream];});
        $base=['custom_title'=>self::TITLES[$type],'year'=>$year,'header'=>true,'signature'=>false,'footer'=>[],'notes'=>[],'orientation'=>'landscape','type'=>$type,'grade_level'=>12,'report_page_view'=>'g12-national-exams.exam-language-statistics-page','office_date'=>G9CandidateReport::khmerDate(now('Asia/Phnom_Penh')->toDateString())];$pages=[];
        if($type==='campus'){
            foreach($rows->groupBy('campus_id') as $campus){
                $headers=[[$this->cell('ជម្រើសភាសាប្រឡង','blue',1,2),$this->cell('ថ្នាក់','blue',1,2),$this->cell('សិស្សរៀនមួយពេល (PT. Students)','pale-yellow',3),$this->cell('សិស្សរៀនពេញមួយថ្ងៃ (Full-day students)','pale-green',3),$this->cell('សរុប','blue',3)],[]];
                foreach(['pale-yellow','pale-green','blue'] as $style)foreach(['សិស្សសរុប','ប្រុស','ស្រី'] as $label)$headers[1][]=$this->cell($label,$style);
                $table=['widths'=>[24,22,...array_fill(0,9,10)],'caption'=>$campus->first()['campus'],'headers'=>$headers,'rows'=>[]];
                foreach(['english_science'=>['ប្រឡងភាសាអង់គ្លេស','វិទ្យាសាស្ត្រ'],'khmer_science'=>['ប្រឡងភាសាខ្មែរ','វិទ្យាសាស្ត្រ'],'khmer_social'=>['ប្រឡងភាសាខ្មែរ','វិទ្យាសាស្ត្រសង្គម'],'not_exam'=>['មិនប្រឡង','']] as $category=>[$label,$stream]){
                    $matching=$campus->filter(fn($r)=>$this->category($r)===$category);$cells=[$this->cell($label,'left'),$this->cell($stream,'left')];
                    foreach(['pt','full','all'] as $study)$cells=[...$cells,...$this->countCells($study==='all'?$matching:$matching->where('study',$study))];
                    $table['rows'][]=['cells'=>$cells];
                }
                $selected=$campus->filter(fn($r)=>$this->category($r)!=='other');
                $cells=[$this->cell('សរុប','blue'),$this->cell('','blue')];foreach(['pt','full','all'] as $study)$cells=[...$cells,...$this->countCells($study==='all'?$selected:$selected->where('study',$study),match($study){'pt'=>'pale-yellow','full'=>'pale-green',default=>'blue'})];
                $table['rows'][]=['total'=>true,'cells'=>$cells];$pages[]=$base+['tables'=>[$table],'campus_signatures'=>true,'campus_id'=>(int)$campus->first()['campus_id']];
            }
        }else{
            $headers=[[$this->cell('ល.រ','blue',1,3),$this->cell('សាខា','blue',1,3),$this->cell('ចំនួនសិស្សសរុប','blue',1,3)],[],[]];
            foreach(['pt'=>'pale-yellow','full'=>'pale-green','all'=>'blue'] as $study=>$style){$headers[0][]=$this->cell(match($study){'pt'=>'សិស្សរៀនមួយពេល (PT. Students)','full'=>'សិស្សរៀនពេញមួយថ្ងៃ (Full-day students)',default=>'សរុប'},$style,4);$headers[1]=[...$headers[1],$this->cell('ប្រឡងភាសាអង់គ្លេស',$style),$this->cell('ប្រឡងភាសាខ្មែរ',$style,2),$this->cell('មិនប្រឡង',$style,1,2)];foreach(['វិទ្យាសាស្ត្រ','វិទ្យាសាស្ត្រ','វិទ្យាសាស្ត្រសង្គម'] as $label)$headers[2][]=$this->cell($label,$style);}
            $table=['widths'=>[5,30,10,...array_fill(0,12,9)],'caption'=>'','headers'=>$headers,'rows'=>[]];
            foreach($rows->groupBy('campus_id') as $campus)$table['rows'][]=['cells'=>[$this->cell(count($table['rows'])+1),$this->cell($campus->first()['campus'],'left'),$this->cell($campus->count()),...$this->summaryCells($campus)]];
            $totals=$this->summaryCells($rows);$table['rows'][]=['total'=>true,'cells'=>[$this->cell(''),$this->cell('សរុប'),$this->cell($rows->count()),...$totals]];
            $percent=[];$groupTotals=[];foreach(['pt','full','all'] as $study){$group=$study==='all'?$rows:$rows->where('study',$study);foreach(['english_science','khmer_science','khmer_social','not_exam'] as $category){$n=$group->filter(fn($r)=>$this->category($r)===$category)->count();$percent[]=$this->cell($group->count()?$n/$group->count():null,'percent '.match($study){'pt'=>'pale-yellow','full'=>'pale-green',default=>'blue'});}$groupTotals[]=$group->count();}
            $table['rows'][]=['total'=>true,'cells'=>[$this->cell(''),$this->cell('ភាគរយ'),$this->cell(''),...$percent]];
            $table['rows'][]=['total'=>true,'cells'=>[$this->cell(''),$this->cell('សរុបតាមប្រភេទ'),$this->cell(''),$this->cell($groupTotals[0],'pale-yellow',4),$this->cell($groupTotals[1],'pale-green',4),$this->cell($groupTotals[2],'blue',4)]];
            foreach(collect($table['rows'])->slice(0,-3)->chunk(12) as $i=>$chunk){$pageTable=$table;$pageTable['rows']=$chunk->values()->all();if(($i+1)*12>=max(1,$rows->groupBy('campus_id')->count()))$pageTable['rows']=[...$pageTable['rows'],...array_slice($table['rows'],-3)];$pages[]=$base+['tables'=>[$pageTable],'academic_office'=>true];}
        }
        foreach($pages as $i=>&$page){$page['page']=$i+1;$page['pages']=count($pages);$scope=$type==='campus'?$rows->where('campus',$page['tables'][0]['caption']):$rows;$other=$scope->filter(fn($r)=>$this->category($r)==='other')->count();$unknown=$scope->where('study','other')->count();$missingGender=$scope->where('gender','other')->count();$page['notes']=['មិនទាន់ជ្រើសរើស / ជម្រើសផ្សេងៗ៖ '.$other.'។ មិនទាន់កំណត់ក្រុម A/M/III៖ '.$unknown.'។ មិនទាន់កំណត់ភេទ៖ '.$missingGender.'។'];$page['footer']=$type==='campus'?['ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........','រៀបចំដោយ៖ ................................    អនុម័តដោយ៖ ................................']:[];$page['table_header_height']=40;}
        return app(ExamLanguageSignoffs::class)->attach($pages,'g12',(int)$enrollments->first()->academic_year_id);
    }
    private function summaryCells($rows): array{$cells=[];foreach(['pt'=>'pale-yellow','full'=>'pale-green','all'=>'blue'] as $study=>$style){$scope=$study==='all'?$rows:$rows->where('study',$study);foreach(['english_science','khmer_science','khmer_social','not_exam'] as $category)$cells[]=$this->cell($scope->filter(fn($r)=>$this->category($r)===$category)->count(),$style);}return $cells;}
    public function excel(array $pages,?string $logo): string{return app(G9ExamLanguageReports::class)->excel($pages,$logo);}
    public function pdf(array $pages,?string $logo): string{return app(G9ExamLanguageReports::class)->pdf($pages,$logo);}
}
