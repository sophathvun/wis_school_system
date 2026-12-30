<?php
namespace App\Services;

use App\Models\{SchoolInfo,Staff};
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
}
