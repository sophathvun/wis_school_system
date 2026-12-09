<?php
namespace App\Support;

use Carbon\CarbonImmutable;

class GepStudentStatisticsDetail
{
    public static function includedAt($record,string $endDate): bool
    {
        return !($record->enrolled_on && $record->enrolled_on->toDateString()>$endDate)
            && $record->enrollment_status!=='pending'
            && !($record->enrollment_status==='withdrawn' && (!$record->withdrawn_on || $record->withdrawn_on->toDateString()<=$endDate));
    }
    public static function emptyCounts(): array
    {
        return array_fill_keys(['m_total','m_female','a_total','a_female','e_total','e_female','total','female','old','new','monthly','cumulative','paid','unpaid'],0);
    }

    public function summarize($enrollments, $withdrawals, string $month): array
    {
        $end=CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
        $start=$month.'-01';$rows=[];
        $key=fn($r)=>implode(':',[$r->campus_id,$r->level_id,$r->class_id,$r->class_type_id]);
        $ensure=function($r)use(&$rows,$key){
            $id=$key($r);
            $rows[$id]??=['campus_id'=>$r->campus_id,'campus'=>$r->campus?->campus_name_en??'',
                'level'=>trim((trim((string)$r->level?->short_name)?:($r->level?->level_name??'')).' - '.($r->schoolClass?->class_name??''),' -'),
                'level_order'=>(int)($r->level?->sort_order??0),
                'level_name'=>$r->level?->level_name??'',
                'class_name'=>$r->schoolClass?->class_name??'',
                'class_type'=>match(strtolower(trim($r->classType?->type_name??''))){'full-time','full time'=>'FT','part-time','part time'=>'PT',default=>$r->classType?->type_name??''},
                'counts'=>self::emptyCounts()];
            return $id;
        };
        foreach($enrollments as $r){
            if(!self::includedAt($r,$end))continue;
            $id=$ensure($r);$counts=&$rows[$id]['counts'];
            $female=in_array(strtolower(trim($r->gepStudent->profile['gender']??'')),['f','female'],true)?1:0;
            $group=strtoupper(trim($r->group?->group_code??''));
            $group=['MORNING'=>'M','AFTERNOON'=>'A','EVENING'=>'E'][$group]??$group;
            if(!in_array($group,['M','A','E']))$group=['Morning'=>'M','Afternoon'=>'A','Evening'=>'E'][$r->group?->session_name??'']??'';
            if($group!==''){$counts[strtolower($group).'_total']++;$counts[strtolower($group).'_female']+=$female;}
            $counts['total']++;$counts['female']+=$female;$counts[$r->student_type==='new'?'new':'old']++;
            if(in_array($r->payment_status,['paid','unpaid'],true))$counts[$r->payment_status]++;
            unset($counts);
        }
        $seen=[];
        foreach($withdrawals as $r){
            $date=$r->withdrawn_on?->toDateString();
            if($date&&$date>$end)continue;
            // Legacy imports can have Withdrawn status without a withdrawal date.
            // Keep them in the term's cumulative count without inventing a month.
            if(!$date&&($r->enrollment_status!=='withdrawn'||($r->enrolled_on&&$r->enrolled_on->toDateString()>$end)))continue;
            $id=$ensure($r);$event=$id.':'.$r->id.':'.$date;
            if(isset($seen[$event]))continue;$seen[$event]=true;
            $rows[$id]['counts']['cumulative']++;
            if($date&&$date>=$start)$rows[$id]['counts']['monthly']++;
        }
        $campuses=[];$grand=self::emptyCounts();
        $ordered=collect($rows)->sort(function($a,$b){
            $campus=strnatcasecmp($a['campus'],$b['campus']);
            if($campus!==0)return $campus;
            $levelOrder=$a['level_order']<=>$b['level_order'];
            if($levelOrder!==0)return $levelOrder;
            foreach(['level_name','class_name','class_type'] as $field){
                $comparison=strnatcasecmp($a[$field],$b[$field]);
                if($comparison!==0)return $comparison;
            }
            return 0;
        });
        foreach($ordered as $row){
            $id=$row['campus_id'];$campuses[$id]??=['name'=>$row['campus'],'rows'=>[],'counts'=>self::emptyCounts()];
            $campuses[$id]['rows'][]=$row;
            foreach($row['counts'] as $field=>$value){$campuses[$id]['counts'][$field]+=$value;$grand[$field]+=$value;}
        }
        return ['campusRows'=>array_values($campuses),'grand'=>$grand];
    }
}
