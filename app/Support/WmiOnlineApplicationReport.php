<?php
namespace App\Support;

use App\Models\{WmiRegistration,WmiSchool,WmiExamCenter};
use Illuminate\Support\Collection;

class WmiOnlineApplicationReport
{
    public function data(Collection $applications): array
    {
        $centers=WmiExamCenter::whereIn('id',$applications->map(fn($a)=>$a->information['wmi_exam_center_id']??null)->filter()->unique())->get()->keyBy('id');
        $records=$applications->map(function($application)use($centers){
            $info=$application->information;
            $record=new WmiRegistration;
            $record->forceFill(collect($info)->only(['student_source','student_code','student_name','date_of_birth','gender','phone_number','telegram_number','email_address','campus_study','current_grade','grade_contest'])->all());
            $record->forceFill(['id'=>$application->id,'wmi_year_id'=>$application->wmi_year_id,'registration_channel'=>'online','campus_registered'=>'Online','created_at'=>$application->created_at->copy()->timezone('Asia/Phnom_Penh')]);
            $record->setRelation('year',$application->year);
            $record->setRelation('center',$centers->get($info['wmi_exam_center_id']??null));
            $record->setRelation('school',new WmiSchool(['name_en'=>$info['school_name']??'','school_type'=>$info['school_type']??'Private']));
            return $record;
        });
        $data=app(WmiRegistrationReport::class)->data($records,'all',true,true);
        $data['summary']['reviewStatuses']=[];
        foreach(['confirmed'=>'Confirmed','pending_review'=>'Payment Review','payment_verified'=>'IR Review'] as $status=>$label){
            $count=$applications->where('status',$status)->count();
            $data['summary']['reviewStatuses'][]=['label'=>$label,'count'=>$count,'percent'=>$applications->isNotEmpty()?round($count*100/$applications->count(),1):0];
        }
        return $data+['reportTitle'=>'Online Application List','reportSubtitle'=>'Online Application List of WMI','emptyMessage'=>'No online applications match the selected filters.'];
    }
}
