<?php
namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use RuntimeException;

final class MergeStudent19049761
{
    public const OLD='19049761';
    public const CORRECT='2423321';

    public function run(bool $apply=false,?int $actor=null): array
    {
        return DB::transaction(function()use($apply,$actor){
            $students=DB::table('tb_student')->whereIn('student_id',[self::OLD,self::CORRECT])->orderBy('id')->lockForUpdate()->get();
            $source=$students->firstWhere('student_id',self::OLD);$target=$students->firstWhere('student_id',self::CORRECT);
            if(!$source&&$target)return ['already_done'=>true,'rows'=>[]];
            if($students->count()!==2||!$source||!$target)throw new RuntimeException('Expected both reviewed student profiles. Nothing changed.');
            if((int)$source->id!==58150||(int)$target->id!==63646)throw new RuntimeException('Database keys differ from the reviewed live audit. Nothing changed.');
            if(substr((string)$target->date_of_birth,0,10)!=='2015-02-05'||substr((string)$source->date_of_birth,0,10)!=='2015-02-05')throw new RuntimeException('Birth dates differ from the reviewed audit. Nothing changed.');
            if(strtoupper(preg_replace('/\s+/',' ',trim($source->full_name_en)))!=='LENG SIVHENG'||strtoupper(preg_replace('/\s+/',' ',trim($target->full_name_en)))!=='LENG SIVHENG')throw new RuntimeException('Student names differ from the reviewed audit. Nothing changed.');
            if(strtolower(trim((string)($source->gender??'')))!=='female'||strtolower(trim((string)($target->gender??'')))!=='female')throw new RuntimeException('Student genders differ from the reviewed audit. Nothing changed.');
            $enrollments=DB::table('tb_student_enrollment')->whereIn('student_id',[$source->id,$target->id])->lockForUpdate()->get();
            if($enrollments->where('student_id',$source->id)->pluck('id')->sort()->values()->all()!==[48837,56046,60893,71953,80188,114371,116406])throw new RuntimeException('Historical enrollment records differ from the audit. Nothing changed.');
            if($enrollments->where('student_id',$target->id)->pluck('id')->sort()->values()->all()!==[90368,99056,108358,120339])throw new RuntimeException('Retained enrollment records differ from the audit. Nothing changed.');
            if($enrollments->where('student_id',$source->id)->pluck('academic_year_id')->intersect($enrollments->where('student_id',$target->id)->pluck('academic_year_id'))->isNotEmpty())throw new RuntimeException('Overlapping academic years require review. Nothing changed.');
            $schema=Schema::getCurrentSchemaName();$plans=[];$snapshots=[];$g9=[];$skipping=[];
            if(Schema::hasTable('tb_student_skipping_grade')){
                foreach(DB::table('tb_student_skipping_grade')->where('student_id',$source->id)->lockForUpdate()->get() as $request){
                    $data=json_decode($request->student_snapshot??'null',true,512,JSON_THROW_ON_ERROR);
                    if(!is_array($data))throw new RuntimeException('Grade-skipping student snapshot requires review. Nothing changed.');
                    if(isset($data['student_id'])&&!in_array((string)$data['student_id'],[self::OLD,self::CORRECT],true))throw new RuntimeException('Grade-skipping snapshot links to a third student. Nothing changed.');
                    if(isset($data['student_id']))$data['student_id']=self::CORRECT;
                    if(isset($data['existing_promotion']['target']['student_id'])){
                        $key=(string)$data['existing_promotion']['target']['student_id'];
                        if(!in_array($key,[(string)$source->id,(string)$target->id],true))throw new RuntimeException('Grade-skipping promotion links to a third student. Nothing changed.');
                        // promotionContext stores enrollment values as strings; preserve that contract.
                        $data['existing_promotion']['target']['student_id']=(string)$target->id;
                    }
                    $skipping[$request->id]=$data;
                }
            }
            $unconstrained=['attendance_daily_marks','tb_g9_exam_language_selection','tb_g12_exam_language_selection','student_g9_exam_histories'];
            foreach(Schema::getTableListing($schema,false) as $table){
                // This table preserves original import names/IDs, rather than a live student identity.
                if(in_array($table,['tb_student','tb_student_name_legacy_backup'],true))continue;
                $foreign=[];
                foreach(Schema::getForeignKeys($table) as $key){
                    if($key['foreign_table']==='tb_student'&&($key['foreign_schema']??$schema)!==$schema)throw new RuntimeException('Cross-database student foreign key requires review: '.$table);
                    foreach($key['columns'] as $column)$foreign[$column]=$key['foreign_table'];
                }
                $columns=Schema::getColumns($table);
                $columnNames=array_column($columns,'name');
                if(!preg_match('/event|history|histories|backup|audit|logs?$/i',$table)){
                    foreach(['subject','entity','model','owner'] as $prefix){
                        if(in_array($prefix.'_type',$columnNames,true)&&in_array($prefix.'_id',$columnNames,true)&&DB::table($table)->where($prefix.'_id',$source->id)->whereIn($prefix.'_type',['student','App\\Models\\Student',\App\Models\Student::class])->exists())throw new RuntimeException('Polymorphic student link requires review: '.$table);
                    }
                    foreach($columns as $jsonColumn){
                        if(!in_array($jsonColumn['name'],['data','information','metadata','payload','properties','student_snapshot','approval_snapshot'],true)&&strtolower($jsonColumn['type_name'])!=='json')continue;
                        if($jsonColumn['name']==='legacy_data')continue;
                        $name=$jsonColumn['name'];
                        $candidates=DB::table($table)->where(fn($q)=>$q->where($name,'like','%'.self::OLD.'%')->orWhere($name,'like','%'.$source->id.'%'))->get();
                        foreach($candidates as $candidate){
                            // Approval snapshots are immutable history. Only reviewed live student snapshots are rewritten.
                            if($table==='tb_student_skipping_grade'&&$name==='approval_snapshot')continue;
                            $data=json_decode($candidate->$name??'',true);
                            if($table==='tb_student_skipping_grade'&&$name==='student_snapshot'&&isset($skipping[$candidate->id]))$data=$skipping[$candidate->id];
                            if(!is_array($data))continue;
                            $check=function(array $values)use(&$check,$table,$source,$name){
                                foreach($values as $key=>$value){
                                    if(is_array($value)){$check($value);continue;}
                                    if(in_array((string)$key,['sis_student_id','student_id','student_code','student_identifier','external_student_id'],true)&&in_array((string)$value,[(string)$source->id,self::OLD],true)){
                                        if($table==='tb_g9_exam_candidate'&&$name==='data'&&in_array($key,['sis_student_id','student_code'],true))continue;
                                        throw new RuntimeException('Embedded student identity requires review: '.$table.'.'.$name.'.'.$key);
                                    }
                                }
                            };
                            $check($data);
                        }
                    }
                }
                foreach($columns as $column){
                    $name=$column['name'];$numeric=(bool)preg_match('/int|numeric|decimal/',strtolower($column['type_name']));
                    $known=($foreign[$name]??null)==='tb_student';
                    if($known){$from=$source->id;$to=$target->id;}
                    elseif(in_array($name,['student_id','student_code','student_identifier','external_student_id'],true)&&!isset($foreign[$name])){
                        $from=$numeric?$source->id:self::OLD;$to=$numeric?$target->id:self::CORRECT;
                        $known=($name==='student_id'&&$numeric&&in_array($table,$unconstrained,true))||($table==='tb_g9_exam_candidate'&&$name==='student_code');
                    }else continue;
                    $records=DB::table($table)->where($name,$from)->lockForUpdate()->get();
                    if($records->isEmpty())continue;
                    if(!$known)throw new RuntimeException('Unreviewed student reference in '.$table.'.'.$name.'. Nothing changed.');
                    // Unique constraints are checked before any writes; no records are overwritten or silently dropped.
                    foreach(Schema::getIndexes($table) as $index){
                        if(!$index['unique']||!in_array($name,$index['columns'],true))continue;
                        foreach($records as $record){
                            $query=DB::table($table);
                            foreach($index['columns'] as $key)$query->where($key,$key===$name?$to:$record->$key);
                            if($query->exists())throw new RuntimeException('Conflicting unique record in '.$table.'. Review before merging.');
                        }
                    }
                    $plans[]=['table'=>$table,'column'=>$name,'from'=>$from,'to'=>$to,'count'=>$records->count()];
                    $snapshots[$table.'.'.$name]=$records->map(fn($r)=>(array)$r)->all();
                    if($table==='tb_g9_exam_candidate')$g9=$records->all();
                }
            }
            foreach($g9 as $candidate){
                $data=json_decode($candidate->data,true,512,JSON_THROW_ON_ERROR);
                if(!empty($data['sis_student_id'])&&(int)$data['sis_student_id']!==(int)$source->id&&(int)$data['sis_student_id']!==(int)$target->id)throw new RuntimeException('G9 candidate links to a third student. Nothing changed.');
            }
            if(!$apply)return ['already_done'=>false,'schema'=>$schema,'rows'=>$plans,'backup'=>null];
            if(!$actor)throw new RuntimeException('The responsible user is required. Nothing changed.');
            if(DB::getDriverName()==='mysql')foreach(Schema::getTables($schema) as $table){
                if(($table['name']==='tb_student'||$table['name']==='tb_g9_exam_event'||in_array($table['name'],array_column($plans,'table'),true))&&strtolower($table['engine']??'')!=='innodb')throw new RuntimeException('A target table is not transactional: '.$table['name']);
            }
            $backup='student-merges/'.Str::uuid().'.json';
            $audit=['operation'=>'merge_student_identity','from'=>self::OLD,'to'=>self::CORRECT,'confirmed_date_of_birth'=>'2015-02-05','actor_id'=>$actor,'prepared_at'=>now()->toIso8601String(),'database'=>$schema,'source_profile'=>(array)$source,'retained_profile'=>(array)$target,'plan'=>$plans,'before'=>$snapshots,'note'=>'Backup prepared before transaction commit; verify database state before restoring. Original files and historical event snapshots are retained.'];
            if(!Storage::disk('local')->put($backup,json_encode($audit,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private'))throw new RuntimeException('Unable to write private recovery backup. Nothing changed.');
            foreach($plans as $plan){
                $count=DB::table($plan['table'])->where($plan['column'],$plan['from'])->update([$plan['column']=>$plan['to']]);
                if($count!==$plan['count'])throw new RuntimeException('Concurrent change detected. Merge rolled back.');
            }
            foreach($skipping as $id=>$data){
                DB::table('tb_student_skipping_grade')->where('id',$id)->where('student_id',$target->id)->update([
                    'student_snapshot'=>json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                ]);
            }
            foreach($g9 as $candidate){
                $data=json_decode($candidate->data,true,512,JSON_THROW_ON_ERROR);
                $data['sis_student_id']=$target->id;
                if(isset($data['student_code']))$data['student_code']=self::CORRECT;
                // Exam birth dates are official exam history and are preserved; the current student profile keeps 05-Feb-2015.
                DB::table('tb_g9_exam_candidate')->where('id',$candidate->id)->update(['data'=>json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'version'=>$candidate->version+1,'updated_by'=>$actor,'updated_at'=>now()]);
                DB::table('tb_g9_exam_event')->insert(['candidate_id'=>$candidate->id,'user_id'=>$actor,'action'=>'student_identity_merged','details'=>json_encode(['from'=>self::OLD,'to'=>self::CORRECT,'old_sis_student_id'=>$source->id,'sis_student_id'=>$target->id,'backup'=>$backup],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            }
            // All reviewed live links have moved. Archive the duplicate profile in the recovery file and remove only that profile.
            if(DB::table('tb_student')->where('id',$source->id)->where('student_id',self::OLD)->delete()!==1)throw new RuntimeException('Duplicate student profile changed. Merge rolled back.');
            return ['already_done'=>false,'schema'=>$schema,'rows'=>$plans,'backup'=>$backup];
        });
    }
}
