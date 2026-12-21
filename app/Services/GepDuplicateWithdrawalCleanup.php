<?php

namespace App\Services;

use App\Models\{GepEnrollment, User};
use App\Support\GepEnrollmentPermissions;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;
use RuntimeException;

class GepDuplicateWithdrawalCleanup
{
    public function run(int $duplicateId, int $keepId, string $student, bool $apply=false, ?User $actor=null): array
    {
        return DB::transaction(function () use ($duplicateId,$keepId,$student,$apply,$actor) {
            $require=static function ($condition,$message) { if (!$condition) throw new RuntimeException($message); };
            $require($duplicateId!==$keepId,'Duplicate and retained enrollment IDs must differ.');
            $rows=GepEnrollment::withTrashed()->whereIn('id',[$duplicateId,$keepId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $duplicate=$rows->get($duplicateId);$keep=$rows->get($keepId);
            $require($duplicate&&$keep,'Both enrollment IDs must exist.');
            $require(!$duplicate->trashed(),'The duplicate is already deleted. No changes needed.');
            $require($duplicate->enrollment_status==='withdrawn'&&$keep->enrollment_status==='withdrawn','Both records must be withdrawn.');
            foreach (['gep_student_id','term_assignment_id','campus_id','level_id','class_type_id','class_id','group_id','enrolled_on'] as $field) {
                $require($duplicate->getRawOriginal($field)===$keep->getRawOriginal($field),'Enrollment placement differs: '.$field.'.');
            }
            $identity=DB::table('tb_gep_student')->where('id',$keep->gep_student_id)->lockForUpdate()->first();
            $require($identity&&(string)$identity->student_identifier===$student,'Student ID does not match both enrollments.');
            $require(!$duplicate->withdrawn_on&&blank($duplicate->withdrawal_reason)&&blank($duplicate->withdrawal_notes),'The duplicate has withdrawal details. Manual review is required.');
            $require($keep->withdrawn_on&&filled($keep->withdrawal_reason),'The retained enrollment must have a withdrawal date and reason.');
            $require(in_array($duplicate->payment_status,[null,'','unpaid'],true),'The duplicate has a recorded payment status. Manual review is required.');
            $event=DB::table('tb_gep_enrollment_history')->where('enrollment_id',$keepId)->where('action','withdrawn')->orderByDesc('id')->lockForUpdate()->first();
            $snapshot=$event?json_decode($event->after_values,true):null;
            $require(is_array($snapshot)&&($snapshot['enrollment_status']??null)==='withdrawn'
                &&($snapshot['withdrawn_on']??null)===$keep->withdrawn_on->toDateString(),'The retained withdrawal must match its recorded withdrawal event.');
            foreach (['gep_student_id','term_assignment_id','campus_id','level_id','class_type_id','class_id','group_id'] as $field) {
                $require((string)($snapshot[$field]??'')===(string)($keep->$field??''),'Withdrawal event placement differs: '.$field.'.');
            }
            $require(!GepEnrollment::where('gep_student_id',$keep->gep_student_id)->where('term_assignment_id',$keep->term_assignment_id)
                ->whereNotIn('id',[$duplicateId,$keepId])->exists(),'Another current enrollment exists in this term. Manual review is required.');
            $history=DB::table('tb_gep_enrollment_history')->where('enrollment_id',$duplicateId)->lockForUpdate()->get();
            $require($history->every(fn($row)=>in_array($row->action,['created','imported'],true)),'The duplicate has activity history. Manual review is required.');
            $this->requireNoDependencies($duplicateId);
            $result=['duplicate'=>$duplicateId,'keep'=>$keepId,'student'=>$student,'campus'=>$keep->campus?->campus_name_en,
                'term'=>$keep->termAssignment?->academicYear?->academic_year.' / '.$keep->termAssignment?->term?->term_name,
                'withdrawn_on'=>$keep->withdrawn_on->toDateString(),'reason'=>$keep->withdrawal_reason,'restore'=>$keep->trashed(),'backup'=>null];
            if (!$apply) return $result;
            $require($actor&&GepEnrollmentPermissions::allows($actor,'delete',(int)$keep->campus_id),'Responsible user needs GEP enrollment deletion permission at this campus.');
            $actorId=$actor->id;
            $before=['duplicate'=>$duplicate->getRawOriginal(),'keep'=>$keep->getRawOriginal()];
            $backup='private/gep-duplicate-withdrawals/'.now()->format('Ymd-His').'-'.Str::uuid().'.json';
            $require(Storage::disk('local')->put($backup,json_encode(['student'=>$student,'actor'=>$actorId,'records'=>$before,'withdrawal_event'=>(array)$event,'duplicate_history'=>$history->all()],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)),'Could not write recovery backup.');
            // Direct updates preserve the genuine enrollment and withdrawal metadata exactly.
            DB::table('tb_gep_enrollment')->where('id',$duplicateId)->update(['deleted_at'=>now(),'active_slot'=>null,'updated_by'=>$actorId,'updated_at'=>now()]);
            DB::table('tb_gep_enrollment')->where('id',$keepId)->update(['deleted_at'=>null,'active_slot'=>null,'updated_by'=>$actorId,'updated_at'=>now()]);
            foreach ([$duplicateId=>'duplicate_removed',$keepId=>'duplicate_retained'] as $id=>$action) {
                DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$id,'action'=>$action,
                    'before_values'=>json_encode($id===$duplicateId?$before['duplicate']:$before['keep'],JSON_THROW_ON_ERROR),
                    'after_values'=>json_encode(['duplicate_enrollment_id'=>$duplicateId,'retained_enrollment_id'=>$keepId,'reason'=>'Remove blank duplicate withdrawal after reimport','backup'=>$backup],JSON_THROW_ON_ERROR),
                    'changed_by'=>$actorId,'created_at'=>now(),'updated_at'=>now()]);
            }
            $this->requireNoDependencies($duplicateId);
            return array_replace($result,['backup'=>$backup]);
        });
    }

    private function requireNoDependencies(int $id): void
    {
        // Also inspect foreign keys outside the GEP namespace (for example shared services).
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(),false) as $table) {
            if ($table==='tb_gep_enrollment_history') continue;
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table']!=='tb_gep_enrollment') continue;
                if (count($key['columns'])!==1) throw new RuntimeException('Enrollment dependency requires review: '.$table);
                if (DB::table($table)->where($key['columns'][0],$id)->lockForUpdate()->first()) throw new RuntimeException('Dependent records found in '.$table.'. Manual review is required.');
            }
        }
        foreach (Schema::getTables() as $table) {
            $name=$table['name'];
            if ($name==='tb_gep_enrollment_history'||(!str_starts_with($name,'tb_gep_')&&!str_starts_with($name,'student_support_'))) continue;
            $columns=Schema::getColumnListing($name);
            foreach (array_intersect(['enrollment_id','gep_enrollment_id','source_enrollment_id','destination_enrollment_id'],$columns) as $column) {
                $query=DB::table($name)->where($column,$id);
                if (in_array('program',$columns,true)) $query->where('program','gep');
                if ($query->lockForUpdate()->first()) throw new RuntimeException('Dependent records found in '.$name.'. Manual review is required.');
            }
        }
        foreach (['before_values','after_values'] as $values) {
            foreach (['source_enrollment_id','destination_enrollment_id'] as $key) {
                if (DB::table('tb_gep_enrollment_history')->where($values.'->'.$key,$id)->lockForUpdate()->first()) throw new RuntimeException('A transfer or re-entry references the duplicate. Manual review is required.');
            }
        }
    }
}
