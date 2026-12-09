<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class GepEnrollmentTermStatuses
{
    /** Caller holds the term lifecycle transaction and academic-year locks. */
    public function synchronize(int $userId,?int $assignmentId=null): void
    {
        DB::table('tb_gep_enrollment as e')
            ->join('tb_gep_term_assignment as t','t.id','=','e.term_assignment_id')
            ->whereNull('e.deleted_at')
            ->whereIn('e.enrollment_status',['active','pending','completed'])
            ->whereIn('t.lifecycle_status',['started','pending','finished'])
            ->when($assignmentId,fn($q)=>$q->where('t.id',$assignmentId))
            ->whereRaw("e.enrollment_status <> CASE t.lifecycle_status WHEN 'started' THEN 'active' WHEN 'pending' THEN 'pending' ELSE 'completed' END")
            ->select('e.*','t.lifecycle_status')->lockForUpdate()
            ->chunkById(200,function($rows)use($userId){
                $history=[];$now=now();
                foreach($rows as $row){
                    $before=(array)$row;unset($before['lifecycle_status']);
                    $status=match($row->lifecycle_status){'started'=>'active','pending'=>'pending','finished'=>'completed'};
                    $changes=['enrollment_status'=>$status,'updated_by'=>$userId,'updated_at'=>$now];
                    DB::table('tb_gep_enrollment')->where('id',$row->id)->update($changes);
                    $history[]=['enrollment_id'=>$row->id,'action'=>'term_status_synced',
                        'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                        'after_values'=>json_encode(array_replace($before,$changes),JSON_THROW_ON_ERROR),
                        'changed_by'=>$userId,'created_at'=>$now,'updated_at'=>$now];
                }
                DB::table('tb_gep_enrollment_history')->insert($history);
            },'e.id','id');
    }
}
