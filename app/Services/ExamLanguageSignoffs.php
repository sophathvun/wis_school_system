<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class ExamLanguageSignoffs
{
    public function get(string $module,int $year,int $campus): array{return (array)(DB::table('exam_language_signoffs')->where(['module'=>$module,'academic_year_id'=>$year,'campus_id'=>$campus])->first()??[]);}
    public function attach(array $pages,string $module,int $year): array
    {
        foreach($pages as &$page)if(!empty($page['campus_id'])){
            $page['signoff']=$this->get($module,$year,$page['campus_id']);$s=$page['signoff'];
            $page['footer']=[];
            foreach(['prepared'=>'រៀបចំដោយ','approved'=>'អនុម័តដោយ'] as $role=>$label){$page['footer'][]=$label.'៖ '.($s[$role.'_name']??'................................');$page['footer'][]=($s[$role.'_position']??'').'   '.(!empty($s[$role.'_date'])?\App\Support\G9CandidateReport::khmerDate($s[$role.'_date']):'ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........');}
        }
        return $pages;
    }
}
