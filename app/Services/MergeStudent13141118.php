<?php
namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use RuntimeException;

final class MergeStudent13141118
{
    public const OLD='13141118';
    public const CORRECT='2523822';

    public function run(bool $apply=false,?int $actor=null): array
    {
        return DB::transaction(function()use($apply,$actor){
            $students=DB::table('tb_student')->whereIn('student_id',[self::OLD,self::CORRECT])->orderBy('id')->lockForUpdate()->get();
            $source=$students->firstWhere('student_id',self::OLD);$target=$students->firstWhere('student_id',self::CORRECT);
            if(!$source&&$target)return ['already_done'=>true,'rows'=>[]];
            if($students->count()!==2||!$source||!$target)throw new RuntimeException('Expected both reviewed student profiles. Nothing changed.');
            if((int)$source->id!==55876||(int)$target->id!==64322)throw new RuntimeException('Database keys differ from the reviewed live audit. Nothing changed.');
            if(substr((string)$target->date_of_birth,0,10)!=='2008-07-26'||substr((string)$source->date_of_birth,0,10)!=='2008-07-26')throw new RuntimeException('Birth dates differ from the reviewed audit. Nothing changed.');
            if(strtoupper(preg_replace('/\s+/',' ',trim($source->full_name_en)))!=='OEUNG KHAN THARO'||strtoupper(preg_replace('/\s+/',' ',trim($target->full_name_en)))!=='OEUNG KHUN THARO')throw new RuntimeException('Student names differ from the reviewed audit. Nothing changed.');
            if(strtolower(trim((string)$source->gender))!=='male'||strtolower(trim((string)$target->gender))!=='male')throw new RuntimeException('Student genders differ from the reviewed audit. Nothing changed.');
            $enrollments=DB::table('tb_student_enrollment')->whereIn('student_id',[$source->id,$target->id])->lockForUpdate()->get();
            // Reviewed live audit includes enrollment 122826 (academic year key 9).
            $reviewedHistory=[52823=>8,59958=>7,63868=>6,75625=>5,81927=>4,114485=>20,122826=>9];
            $history=$enrollments->where('student_id',$source->id)->sortBy('id')->mapWithKeys(fn($row)=>[(int)$row->id=>(int)$row->academic_year_id])->all();
            if($history!==$reviewedHistory)throw new RuntimeException('Historical enrollment records differ from the reviewed live audit. Nothing changed.');
            if($enrollments->where('student_id',$target->id)->pluck('id')->sort()->values()->all()!==[100008,110376])throw new RuntimeException('Retained enrollment records differ from the audit. Nothing changed.');
            if($enrollments->where('student_id',$source->id)->pluck('academic_year_id')->intersect($enrollments->where('student_id',$target->id)->pluck('academic_year_id'))->isNotEmpty())throw new RuntimeException('Overlapping academic years require review. Nothing changed.');
            $schema=Schema::getCurrentSchemaName();$plans=[];$snapshots=[];$g9=[];$embedded=[];
            $unconstrained=['attendance_daily_marks','tb_g9_exam_language_selection','tb_g12_exam_language_selection','student_g9_exam_histories','tb_g12_exam_record','tb_g12_wis_certificate_event'];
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
                        if(!in_array($jsonColumn['name'],['data','information','metadata','payload','properties','snapshot','student_snapshot','approval_snapshot'],true)&&strtolower($jsonColumn['type_name'])!=='json')continue;
                        if($jsonColumn['name']==='legacy_data')continue;
                        $name=$jsonColumn['name'];
                        $candidates=DB::table($table)->where(fn($q)=>$q->where($name,'like','%'.self::OLD.'%')->orWhere($name,'like','%'.$source->id.'%'))->lockForUpdate()->get();
                        foreach($candidates as $candidate){
                            // Keep original approvals and issued certificate/paper snapshots as historical evidence.
                            if($name==='approval_snapshot'||in_array($table,['tb_scholarship_certificate','tb_scholarship_answer_sheet'],true))continue;
                            $data=json_decode($candidate->$name??'',true);
                            if(!is_array($data))continue;
                            if($table==='tb_g9_exam_candidate'&&$name==='data'&&((string)($data['sis_student_id']??'')===(string)$source->id||(string)($data['student_code']??'')===self::OLD)){
                                if(!in_array((string)$candidate->student_code,[self::OLD,self::CORRECT],true))throw new RuntimeException('G9 candidate links to a third student. Nothing changed.');
                                $g9[$candidate->id]=$candidate;
                                $snapshots[$table.'.data.'.$candidate->id]=[(array)$candidate];
                            }
                            $fields=match($table.'.'.$name){
                                'tb_g12_exam_record.data'=>['student_id'=>self::CORRECT,'student_code'=>self::CORRECT,'sis_student_id'=>$target->id],
                                'tb_scholarship_candidate.snapshot'=>['student_code'=>self::CORRECT,'student_id'=>$target->id,'sis_student_id'=>$target->id],
                                default=>[],
                            };
                            $changed=false;
                            foreach($fields as $field=>$replacement){
                                $old=$field==='student_id'&&$table==='tb_g12_exam_record'?self::OLD:($field==='student_code'?self::OLD:(string)$source->id);
                                if(isset($data[$field])&&(string)$data[$field]===$old){$data[$field]=$replacement;$changed=true;}
                            }
                            if($changed){
                                if($table==='tb_g12_exam_record'&&((!empty($candidate->student_id)&&!in_array((int)$candidate->student_id,[(int)$source->id,(int)$target->id],true))||!in_array((string)$candidate->student_code,[self::OLD,self::CORRECT],true)))throw new RuntimeException('G12 exam links to a third student. Nothing changed.');
                                if($table==='tb_scholarship_candidate'&&!in_array((int)$candidate->student_id,[(int)$source->id,(int)$target->id],true))throw new RuntimeException('Scholarship candidate links to a third student. Nothing changed.');
                                $id=$candidate->id??null;
                                if(!$id)throw new RuntimeException('Embedded identity has no row key: '.$table);
                                $embedded[$table.'.'.$name.'.'.$id]=['table'=>$table,'column'=>$name,'id'=>$id,'before'=>(array)$candidate,'data'=>$data];
                            }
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
                        $known=($name==='student_id'&&$numeric&&in_array($table,$unconstrained,true))||(in_array($table,['tb_g9_exam_candidate','tb_g12_exam_record','wmi_registrations'],true)&&$name==='student_code');
                    }else continue;
                    $records=DB::table($table)->where($name,$from)->lockForUpdate()->get();
                    if($records->isEmpty())continue;
                    if(!$known)throw new RuntimeException('Unreviewed student reference in '.$table.'.'.$name.'. Nothing changed.');
                    if($table==='wmi_registrations')foreach($records as $record){
                        if($record->student_source!=='western')throw new RuntimeException('WMI external-school Student ID needs review. Nothing changed.');
                        if($record->enrollment_id&&!$enrollments->contains('id',$record->enrollment_id))throw new RuntimeException('WMI enrollment links to a third student. Nothing changed.');
                    }
                    if($table==='tb_g12_exam_record')foreach($records as $record){
                        if($record->student_id&&!in_array((int)$record->student_id,[(int)$source->id,(int)$target->id],true))throw new RuntimeException('G12 exam links to a third student. Nothing changed.');
                        if(!in_array((string)$record->student_code,[self::OLD,self::CORRECT],true))throw new RuntimeException('G12 exam Student ID needs review. Nothing changed.');
                        $examData=json_decode($record->data,true,512,JSON_THROW_ON_ERROR);
                        foreach(['student_id','student_code'] as $field)if(!empty($examData[$field])&&!in_array((string)$examData[$field],[self::OLD,self::CORRECT],true))throw new RuntimeException('G12 embedded Student ID links to a third student. Nothing changed.');
                    }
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
                    if($table==='tb_g9_exam_candidate')foreach($records as $record)$g9[$record->id]=$record;
                }
            }
            foreach($g9 as $candidate){
                $data=json_decode($candidate->data,true,512,JSON_THROW_ON_ERROR);
                if(!empty($data['sis_student_id'])&&(int)$data['sis_student_id']!==(int)$source->id&&(int)$data['sis_student_id']!==(int)$target->id)throw new RuntimeException('G9 candidate links to a third student. Nothing changed.');
            }
            foreach($embedded as $change){
                $snapshots[$change['table'].'.'.$change['column'].'.'.$change['id']]=[$change['before']];
                $plans[]=['table'=>$change['table'],'column'=>$change['column'],'from'=>self::OLD,'to'=>self::CORRECT,'count'=>1,'embedded_id'=>$change['id']];
            }
            // A G12 import can have a displayed Student ID but no SIS key yet.
            $g12Unlinked=[];
            if(Schema::hasTable('tb_g12_exam_record')){
                $g12Unlinked=DB::table('tb_g12_exam_record')->where('student_code',self::OLD)->whereNull('student_id')->lockForUpdate()->get()->all();
                foreach($g12Unlinked as $record){
                    $snapshots['tb_g12_exam_record.unlinked.'.$record->id]=[(array)$record];
                    $plans[]=['table'=>'tb_g12_exam_record','column'=>'student_id','from'=>null,'to'=>$target->id,'count'=>1,'unlinked_id'=>$record->id];
                }
            }
            if(!$apply)return ['already_done'=>false,'schema'=>$schema,'rows'=>$plans,'backup'=>null];
            if(!$actor)throw new RuntimeException('The responsible user is required. Nothing changed.');
            if(DB::getDriverName()==='mysql')foreach(Schema::getTables($schema) as $table){
                if(($table['name']==='tb_student'||$table['name']==='tb_g9_exam_event'||in_array($table['name'],array_column($plans,'table'),true))&&strtolower($table['engine']??'')!=='innodb')throw new RuntimeException('A target table is not transactional: '.$table['name']);
            }
            $backup='student-merges/'.Str::uuid().'.json';
            $audit=['operation'=>'merge_student_identity','from'=>self::OLD,'to'=>self::CORRECT,'confirmed_date_of_birth'=>'2008-07-26','actor_id'=>$actor,'prepared_at'=>now()->toIso8601String(),'database'=>$schema,'source_profile'=>(array)$source,'retained_profile'=>(array)$target,'plan'=>$plans,'before'=>$snapshots,'note'=>'Backup prepared before transaction commit; verify database state before restoring. Original files and historical event snapshots are retained.'];
            if(!Storage::disk('local')->put($backup,json_encode($audit,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private'))throw new RuntimeException('Unable to write private recovery backup. Nothing changed.');
            foreach($plans as $plan){
                if(isset($plan['embedded_id'])||isset($plan['unlinked_id']))continue;
                $count=DB::table($plan['table'])->where($plan['column'],$plan['from'])->update([$plan['column']=>$plan['to']]);
                if($count!==$plan['count'])throw new RuntimeException('Concurrent change detected. Merge rolled back.');
            }
            foreach($g12Unlinked as $record){
                if(DB::table('tb_g12_exam_record')->where('id',$record->id)->whereNull('student_id')->update(['student_id'=>$target->id])!==1)throw new RuntimeException('G12 student link changed concurrently. Merge rolled back.');
            }
            foreach($embedded as $change){
                $count=DB::table($change['table'])->where('id',$change['id'])->where($change['column'],$change['before'][$change['column']])->update([$change['column']=>json_encode($change['data'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                if($count!==1)throw new RuntimeException('Embedded identity changed concurrently. Merge rolled back.');
            }
            foreach($g9 as $candidate){
                $data=json_decode($candidate->data,true,512,JSON_THROW_ON_ERROR);
                $data['sis_student_id']=$target->id;
                if(isset($data['student_code']))$data['student_code']=self::CORRECT;
                // Exam birth dates are official exam history and are preserved; the current student profile keeps 26-Jul-2008.
                DB::table('tb_g9_exam_candidate')->where('id',$candidate->id)->update(['data'=>json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'version'=>$candidate->version+1,'updated_by'=>$actor,'updated_at'=>now()]);
                DB::table('tb_g9_exam_event')->insert(['candidate_id'=>$candidate->id,'user_id'=>$actor,'action'=>'student_identity_merged','details'=>json_encode(['from'=>self::OLD,'to'=>self::CORRECT,'old_sis_student_id'=>$source->id,'sis_student_id'=>$target->id,'backup'=>$backup],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            }
            // All reviewed live links have moved. Archive the duplicate profile in the recovery file and remove only that profile.
            if(DB::table('tb_student')->where('id',$source->id)->where('student_id',self::OLD)->delete()!==1)throw new RuntimeException('Duplicate student profile changed. Merge rolled back.');
            return ['already_done'=>false,'schema'=>$schema,'rows'=>$plans,'backup'=>$backup];
        });
    }
}
