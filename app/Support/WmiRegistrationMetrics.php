<?php
namespace App\Support;

use Illuminate\Support\Collection;

class WmiRegistrationMetrics
{
    public static function build(Collection $records): array
    {
        $total=$records->count();$gender=fn($r)=>strtolower(trim((string)$r->gender));
        $online=$records->filter(fn($r)=>strtolower(trim((string)$r->registration_channel))==='online'||strtolower(trim((string)$r->campus_registered))==='online')->count();
        $schools=[];
        foreach($records as $record){
            $western=$record->student_source==='western';$name=$western?'WESTERN INTERNATIONAL SCHOOL':trim((string)$record->school?->name_en);
            if(!$name)continue;
            $key=mb_strtolower(preg_replace('/\s+/u',' ',$name));
            $schools[$key]=$western||$key==='western international school'?'Private':($record->school?->school_type??'Unspecified');
        }
        $schoolTotal=count($schools);$private=count(array_filter($schools,fn($type)=>$type==='Private'));$public=count(array_filter($schools,fn($type)=>$type==='Public'));
        $percent=fn($count,$all)=>$all?round($count*100/$all,1):0;
        return ['total'=>$total,'male'=>$records->filter(fn($r)=>in_array($gender($r),['m','male'],true))->count(),
            'female'=>$records->filter(fn($r)=>in_array($gender($r),['f','female'],true))->count(),
            'online'=>$online,'onlinePercent'=>$percent($online,$total),'onsite'=>$total-$online,'onsitePercent'=>$percent($total-$online,$total),
            'schools'=>$schoolTotal,'private'=>$private,'privatePercent'=>$percent($private,$schoolTotal),'public'=>$public,'publicPercent'=>$percent($public,$schoolTotal)];
    }

    public static function excelCards(array $m): array
    {
        return ["Candidates\nTotal: {$m['total']}\nM: {$m['male']} | F: {$m['female']}",
            "Registration\nOnline: {$m['online']} ({$m['onlinePercent']}%)\n".(isset($m['reviewStatuses'])?collect($m['reviewStatuses'])->map(fn($status)=>$status['label'].': '.$status['count'].' ('.$status['percent'].'%)')->join(' | '):"Onsite: {$m['onsite']} ({$m['onsitePercent']}%)"),
            "Schools\nTotal: {$m['schools']}\nPrivate: {$m['private']} ({$m['privatePercent']}%) | Public: {$m['public']} ({$m['publicPercent']}%)"];
    }
}
