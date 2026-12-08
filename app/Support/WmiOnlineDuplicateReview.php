<?php
namespace App\Support;

use App\Models\{WmiOnlineApplication,WmiRegistration};
use Illuminate\Support\Str;

class WmiOnlineDuplicateReview
{
    public static function name(?string $name): string
    {
        return Str::lower(trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',$name??''))));
    }

    /** Batch lookup for the displayed page; matching details remain staff-only. */
    public static function matches($applications): array
    {
        $targets=collect($applications)->filter(fn($application)=>($application->information['student_source']??'')==='other');
        if($targets->isEmpty())return [];
        $years=$targets->pluck('wmi_year_id')->unique();
        $dates=$targets->map(fn($application)=>$application->information['date_of_birth']??null)->filter()->unique();
        $online=WmiOnlineApplication::whereIn('wmi_year_id',$years)->whereIn('information->date_of_birth',$dates)->get(['id','wmi_year_id','reference','status','information','wmi_registration_id']);
        $registered=WmiRegistration::whereIn('wmi_year_id',$years)->whereIn('date_of_birth',$dates)->get(['id','wmi_year_id','reference','student_name','date_of_birth']);
        $result=[];
        foreach($targets as $application){
            $name=self::name($application->information['student_name']??'');$date=$application->information['date_of_birth']??null;$matches=[];
            foreach($online as $candidate){
                if($candidate->id===$application->id||$candidate->wmi_year_id!==$application->wmi_year_id)continue;
                if(($candidate->information['date_of_birth']??null)===$date&&self::name($candidate->information['student_name']??'')===$name)
                    $matches[]=['type'=>'application','id'=>$candidate->id,'reference'=>$candidate->reference,'school'=>$candidate->information['school_name']??'-','status'=>$candidate->status];
            }
            foreach($registered as $candidate){
                if($candidate->id===$application->wmi_registration_id||$candidate->wmi_year_id!==$application->wmi_year_id)continue;
                if($candidate->date_of_birth?->format('Y-m-d')===$date&&self::name($candidate->student_name)===$name)
                    $matches[]=['type'=>'registration','id'=>$candidate->id,'reference'=>$candidate->reference,'school'=>'','status'=>'Registered candidate'];
            }
            $result[$application->id]=$matches;
        }
        return $result;
    }
}
