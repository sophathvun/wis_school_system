<?php
namespace App\Services;

use App\Models\{SchoolInfo,Staff,StudentSupportCase};
use Illuminate\Database\Eloquent\Builder;

class StudentReferralStaff
{
    public function query(int $campus): Builder
    {
        $campuses=SchoolInfo::where('status',true)->where(function($query)use($campus){
            $query->whereKey($campus)->orWhereRaw('UPPER(TRIM(campus_name_en)) IN (?, ?, ?)',['CEN','CENTRAL','CENTRAL OFFICE']);
        })->pluck('id');
        return Staff::where('status',true)->where('employment_status','active')
            ->where(function($query)use($campuses){
                $query->whereIn('primary_campus_id',$campuses)->orWhereHas('campuses',fn($assigned)=>$assigned->whereIn('tb_school_info.id',$campuses)->where('hrm_staff_campuses.status',true));
            })->with('position:id,name')->orderBy('name_en')->orderBy('id');
    }

    public function options(int $campus): array
    {
        return $this->query($campus)->get()->map(fn($person)=>[
            'id'=>(string)$person->id,'name_kh'=>$person->name_kh,'name_en'=>$person->name_en,
            'position'=>$person->position?->name,'photo_url'=>$person->photo_path?asset('storage/'.$person->photo_path):null,
        ])->all();
    }

    public function overview(StudentSupportCase $case): array
    {
        $saved=collect($case->referral_data['involved_staff']??[]);
        $profiles=Staff::withTrashed()->with('position:id,name')->whereIn('id',$saved->pluck('id')->filter())->get()->keyBy('id');
        $people=[];
        foreach($saved as $index=>$person){
            $profile=$profiles->get($person['id']??null);
            $key=isset($person['id'])?'staff:'.$person['id']:'saved:'.$index;
            $photo=$person['photo_path']??$profile?->photo_path;
            $people[$key]=['name_kh'=>$person['name_kh']??$profile?->name_kh,'name_en'=>$person['name_en']??$profile?->name_en,
                'position'=>$person['position']??$profile?->position?->name,'photo_url'=>$photo?asset('storage/'.$photo):null,'manager'=>false];
        }
        if($manager=$case->assignee){
            $profile=$manager->staffProfile;
            $key=$profile?'staff:'.$profile->id:'user:'.$manager->id;
            if(isset($people[$key]))$people[$key]['manager']=true;
            else{
                $photo=$profile?->photo_path?:$manager->photo_path;
                $people[$key]=['name_kh'=>$profile?->name_kh,'name_en'=>$profile?->name_en?:$manager->name,
                    'position'=>$profile?->position?->name?:$manager->position?->name,'photo_url'=>$photo?asset('storage/'.$photo):null,'manager'=>true];
            }
        }
        return array_values($people);
    }
}
