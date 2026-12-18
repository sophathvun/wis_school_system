<?php

namespace App\Support;

use App\Models\GepLevel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class GepStudentStatisticsSummary
{
    public const COUNTED_STATUSES=['active','completed','graduated'];

    public function countedEnrollments(Collection $rows): Collection
    {
        return $rows->filter(fn($row)=>in_array($row->enrollment_status,self::COUNTED_STATUSES,true) && $row->level?->status)
            ->unique(fn($row)=>$row->campus_id.':'.$row->level_id.':'.$row->term_assignment_id.':'.$row->gep_student_id);
    }

    public function newEnrollments(Collection $rows): Collection
    {
        return $this->countedEnrollments($rows)->where('student_type','new');
    }

    public function build(Builder $query,Collection $campuses): array
    {
        $levels=GepLevel::where('status',1)->orderBy('sort_order')->orderBy('level_name')->orderBy('id')->get();
        // Count each student once per campus, level and term. All-term views add the term counts.
        $aggregates=(clone $query)->reorder()->setEagerLoads([])
            ->whereIn('enrollment_status',self::COUNTED_STATUSES)->whereIn('level_id',$levels->pluck('id'))
            ->select('campus_id','level_id','term_assignment_id')->selectRaw('COUNT(DISTINCT gep_student_id) as total')
            ->selectRaw("COUNT(DISTINCT CASE WHEN student_type = 'new' THEN gep_student_id END) as new_total")
            ->groupBy('campus_id','level_id','term_assignment_id')->get()->groupBy('campus_id');
        $rows=[];
        foreach($campuses as $campus){
            $byLevel=$aggregates->get($campus->id,collect())->groupBy('level_id');
            if($byLevel->isEmpty())continue;
            $cells=$levels->map(fn($level)=>(int)$byLevel->get($level->id,collect())->sum('total'))->all();
            $newCells=$levels->map(fn($level)=>(int)$byLevel->get($level->id,collect())->sum('new_total'))->all();
            $rows[]=['campus'=>$campus->campus_name_en,'cells'=>$cells,'newCells'=>$newCells,'total'=>array_sum($cells),'new_total'=>array_sum($newCells)];
        }
        $columnTotals=$levels->values()->map(fn($level,$i)=>array_sum(array_column(array_column($rows,'cells'),$i)))->all();
        $columnNewTotals=$levels->values()->map(fn($level,$i)=>array_sum(array_column(array_column($rows,'newCells'),$i)))->all();
        return ['rows'=>$rows,'columns'=>$levels->map(fn($level)=>trim((string)$level->short_name)?:$level->level_name)->all(),
            'columnTotals'=>$columnTotals,'columnNewTotals'=>$columnNewTotals,'grandTotal'=>array_sum($columnTotals),'grandNewTotal'=>array_sum($columnNewTotals)];
    }
}
