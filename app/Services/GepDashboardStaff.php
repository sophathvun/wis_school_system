<?php

namespace App\Services;

use App\Models\{Department,Staff};
use Illuminate\Support\Facades\Schema;

class GepDashboardStaff
{
    public function data(array $campusIds): array
    {
        $empty=['staffRows'=>collect(),'staffCampusRows'=>collect(),'staffMetrics'=>['total'=>0,'male'=>0,'female'=>0]];
        if(!$campusIds||!Schema::hasTable('hrm_staff_campuses'))return $empty;
        $departments=Department::all();
        $departmentIds=$departments->filter(fn($department)=>preg_match('/^GEP(?:\b|[_-])|^general\s+english(?:\s+program)?/i',trim((string)$department->code))
            ||preg_match('/^GEP(?:\b|[_-])|^general\s+english(?:\s+program)?/i',trim((string)$department->name)))->modelKeys();
        do{
            $previous=count($departmentIds);
            $departmentIds=$departments->filter(fn($department)=>in_array($department->id,$departmentIds,true)||in_array($department->parent_id,$departmentIds,true))->modelKeys();
        }while(count($departmentIds)>$previous);
        if(!$departmentIds)return $empty;
        $staff=Staff::query()->where('status',true)->where('employment_status','active')
            ->where(fn($query)=>$query->whereIn('department_id',$departmentIds)
                ->orWhere(fn($query)=>$query->whereNull('department_id')->whereHas('position',fn($position)=>$position->whereIn('department_id',$departmentIds))))
            ->where(fn($query)=>$query->whereIn('primary_campus_id',$campusIds)
                ->orWhereHas('campuses',fn($campus)=>$campus->whereIn('tb_school_info.id',$campusIds)->where('hrm_staff_campuses.status',true)))
            ->with(['user:id,staff_profile_id,photo_path','department','position.department','primaryCampus','campuses'=>fn($query)=>$query->whereIn('tb_school_info.id',$campusIds)->where('hrm_staff_campuses.status',true)])
            ->orderBy('name_en')->orderBy('staff_code')->get();
        $gender=fn($person)=>strtoupper(trim((string)$person->gender));
        $campusStaff=collect();
        foreach($staff as $person){
            $assigned=$person->campuses;
            if(in_array((int)$person->primary_campus_id,$campusIds,true)&&$person->primaryCampus)$assigned=$assigned->prepend($person->primaryCampus);
            foreach($assigned->unique('id') as $campus){
                if(!$campusStaff->has($campus->id))$campusStaff->put($campus->id,['campus'=>$campus->campus_name_en,'total'=>0,'male'=>0,'female'=>0]);
                $counts=$campusStaff->get($campus->id);$counts['total']++;
                if(in_array($gender($person),['M','MALE'],true))$counts['male']++;
                if(in_array($gender($person),['F','FEMALE'],true))$counts['female']++;
                $campusStaff->put($campus->id,$counts);
            }
        }
        return ['staffCampusRows'=>$campusStaff->sort(fn($a,$b)=>strnatcasecmp($a['campus'],$b['campus']))->values(),
            'staffMetrics'=>['total'=>$staff->count(),
            'male'=>$staff->filter(fn($person)=>in_array($gender($person),['M','MALE'],true))->count(),
            'female'=>$staff->filter(fn($person)=>in_array($gender($person),['F','FEMALE'],true))->count()],
            'staffRows'=>$staff->map(function($person)use($campusIds){
                $campuses=$person->campuses;
                if(in_array((int)$person->primary_campus_id,$campusIds,true)&&$person->primaryCampus)$campuses=$campuses->prepend($person->primaryCampus);
                $photoPath=filled($person->user?->photo_path)?$person->user->photo_path:$person->photo_path;
                return ['staff_code'=>$person->staff_code,'name_kh'=>$person->name_kh,'name_en'=>$person->name_en,
                    'phone'=>$person->phone,'email'=>$person->work_email?:$person->email,
                    'photo_url'=>$photoPath?asset('storage/'.$photoPath):null,
                    'position'=>$person->position?->name,'department'=>($person->department??$person->position?->department)?->name,
                    'campus'=>$campuses->unique('id')->pluck('campus_name_en')->sort()->implode(', ')];
            })->sort(fn($left,$right)=>strnatcasecmp($left['campus'],$right['campus'])
                ?:strnatcasecmp(trim((string)$left['name_en']),trim((string)$right['name_en']))
                ?:strnatcasecmp((string)$left['staff_code'],(string)$right['staff_code']))->values()];
    }
}
