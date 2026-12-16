<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use RuntimeException;

final class ResetGepBchEnrollments
{
    public function run(bool $apply=false, ?int $actor=null, ?int $expectedCount=null, bool $clearPaidAttendance=false): array
    {
        return DB::transaction(function () use ($apply,$actor,$expectedCount,$clearPaidAttendance) {
            $campuses=DB::table('tb_school_info')->where('campus_name_en','BCH')->lockForUpdate()->get();
            if($campuses->count()!==1)throw new RuntimeException('Expected exactly one BCH campus. Nothing changed.');
            $campus=$campuses->first();
            $records=DB::table('tb_gep_enrollment')->where('campus_id',$campus->id)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get();
            $ids=$records->pluck('id')->all();$schema=Schema::getCurrentSchemaName();$blockers=[];$links=[];
            foreach(Schema::getTableListing($schema,false) as $table){
                foreach(Schema::getForeignKeys($table) as $key){
                    if($key['foreign_table']!=='tb_gep_enrollment')continue;
                    if(($key['foreign_schema']??$schema)!==$schema||count($key['columns'])!==1)throw new RuntimeException('Enrollment dependency requires review: '.$table);
                    $column=$key['columns'][0];$count=DB::table($table)->whereIn($column,$ids)->count();
                    if(!$count)continue;
                    $links[]=['table'=>$table,'column'=>$column,'count'=>$count];
                    if($table!=='tb_gep_enrollment_history'&& !($clearPaidAttendance&&$table==='tb_gep_attendance'&&$column==='enrollment_id'))$blockers[]=$table.': '.$count.' linked records';
                }
            }
            $paymentCounts=$records->groupBy(fn($row)=>$row->payment_status??'Not recorded')->map->count()->all();
            $payments=$records->filter(fn($row)=>!in_array($row->payment_status??null,[null,'','unpaid'],true))->count();
            if($payments&&!$clearPaidAttendance)$blockers[]=$payments.' enrollments have a recorded payment status';
            $attendance=$clearPaidAttendance&&Schema::hasTable('tb_gep_attendance')
                ?DB::table('tb_gep_attendance')->whereIn('enrollment_id',$ids)->orderBy('id')->lockForUpdate()->get():collect();
            if($attendance->isNotEmpty()){
                foreach(Schema::getTableListing($schema,false) as $table){
                    foreach(Schema::getForeignKeys($table) as $key){
                        if($key['foreign_table']!=='tb_gep_attendance')continue;
                        if(($key['foreign_schema']??$schema)!==$schema||count($key['columns'])!==1)throw new RuntimeException('Attendance dependency requires review: '.$table);
                        if(DB::table($table)->whereIn($key['columns'][0],$attendance->pluck('id')->all())->exists())$blockers[]=$table.': linked attendance records require review';
                    }
                }
            }
            // The normal importer locates enrollments by student and term across campuses.
            // Refuse a reset if a future BCH reimport could reuse another campus enrollment.
            $other=DB::table('tb_gep_enrollment')->where('campus_id','!=',$campus->id)->whereNull('deleted_at')
                ->whereIn('gep_student_id',$records->pluck('gep_student_id')->unique()->all())->get(['gep_student_id','term_assignment_id']);
            $pairs=$records->mapWithKeys(fn($row)=>[$row->gep_student_id.':'.$row->term_assignment_id=>true]);
            if($other->contains(fn($row)=>isset($pairs[$row->gep_student_id.':'.$row->term_assignment_id])))$blockers[]='A student has a same-term enrollment at another campus; review before reimport.';
            $terms=$records->groupBy('term_assignment_id')->map(function($rows,$id){
                $term=\App\Models\GepTermAssignment::with(['academicYear','term'])->find($id);
                return ['assignment_id'=>$id,'year'=>$term?->academicYear?->academic_year??'Unknown','term'=>$term?->term?->term_name??'Unknown','count'=>$rows->count()];
            })->values()->all();
            $result=['database'=>DB::connection()->getDatabaseName(),'campus'=>$campus->campus_name_en,'count'=>count($ids),'terms'=>$terms,'payments'=>$paymentCounts,'links'=>$links,'blockers'=>$blockers,'backup'=>null];
            if(!$apply||!count($ids))return $result;
            if(!$actor)throw new RuntimeException('Specify the responsible staff login with --by. Nothing changed.');
            if($expectedCount!==count($ids))throw new RuntimeException('Enrollment count differs from --expect-count. Run the preview again. Nothing changed.');
            if($blockers)throw new RuntimeException('Reset blocked: '.implode('; ',$blockers).'. Nothing changed.');
            if(DB::getDriverName()==='mysql'){
                foreach(Schema::getTables($schema) as $table)if(in_array($table['name'],['tb_gep_enrollment','tb_gep_enrollment_history',...($attendance->isNotEmpty()?['tb_gep_attendance']:[])],true)&&strtolower($table['engine']??'')!=='innodb')throw new RuntimeException('A target table is not transactional: '.$table['name']);
            }
            $backup='gep-enrollment-resets/'.Str::uuid().'.json';
            $snapshot=['operation'=>'archive_gep_bch_enrollments','database'=>$result['database'],'campus_id'=>$campus->id,'actor_id'=>$actor,'prepared_at'=>now()->toIso8601String(),
                'before'=>$records->map(fn($row)=>(array)$row)->all(),'attendance_before'=>$attendance->map(fn($row)=>(array)$row)->all(),
                'clear_paid_attendance'=>$clearPaidAttendance,'summary'=>$result,'note'=>'Backup prepared before transaction commit. Student identities, existing history and other campuses remain unchanged.'];
            if(!Storage::disk('local')->put($backup,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private'))throw new RuntimeException('Could not save the private recovery backup. Nothing changed.');
            $time=now();
            if($attendance->isNotEmpty()){
                $removed=DB::table('tb_gep_attendance')->whereIn('enrollment_id',$ids)->whereIn('id',$attendance->pluck('id')->all())->delete();
                if($removed!==$attendance->count())throw new RuntimeException('Attendance changed concurrently. Reset rolled back.');
            }
            foreach($records->chunk(100) as $chunk){
                $history=$chunk->map(fn($row)=>['enrollment_id'=>$row->id,'action'=>'campus_reset','before_values'=>json_encode((array)$row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                    'after_values'=>json_encode(['deleted_at'=>$time->toDateTimeString(),'active_slot'=>null,'reason'=>'BCH all-term enrollment correction before reimport','clear_paid_attendance'=>$clearPaidAttendance,'backup'=>$backup],JSON_THROW_ON_ERROR),
                    'changed_by'=>$actor,'created_at'=>$time,'updated_at'=>$time])->all();
                DB::table('tb_gep_enrollment_history')->insert($history);
                $changed=DB::table('tb_gep_enrollment')->where('campus_id',$campus->id)->whereNull('deleted_at')->whereIn('id',$chunk->pluck('id')->all())
                    ->update(['deleted_at'=>$time,'active_slot'=>null,'updated_by'=>$actor,'updated_at'=>$time]);
                if($changed!==$chunk->count())throw new RuntimeException('Enrollments changed concurrently. Reset rolled back.');
            }
            if(DB::table('tb_gep_enrollment')->where('campus_id',$campus->id)->whereNull('deleted_at')->exists())throw new RuntimeException('New BCH enrollments appeared during reset. Reset rolled back.');
            if($clearPaidAttendance&&Schema::hasTable('tb_gep_attendance')&&DB::table('tb_gep_attendance')->whereIn('enrollment_id',$ids)->exists())throw new RuntimeException('New attendance appeared during reset. Reset rolled back.');
            return array_replace($result,['backup'=>$backup]);
        });
    }
}
