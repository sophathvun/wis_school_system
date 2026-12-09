<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Schema};

class CheckStudentMerge extends Command
{
    protected $signature='students:check-merge {old : Duplicate displayed Student ID} {correct : Student ID to retain}';
    protected $description='Read-only audit of two WIS student records before a reviewed identity merge';

    public function handle(): int
    {
        $old=(string)$this->argument('old');$correct=(string)$this->argument('correct');
        if($old===$correct){$this->error('The two Student IDs must be different.');return self::FAILURE;}
        $students=DB::table('tb_student')->whereIn('student_id',[$old,$correct])->get();
        if($students->count()!==2||$students->where('student_id',$old)->count()!==1||$students->where('student_id',$correct)->count()!==1){
            $this->error('Expected exactly one student record for each ID. No changes made.');return self::FAILURE;
        }
        $source=$students->firstWhere('student_id',$old);$target=$students->firstWhere('student_id',$correct);
        $this->table(['Role','Database key','Student ID','English name','Date of birth','Gender'],[
            ['Duplicate',$source->id,$old,$source->full_name_en??'', $source->date_of_birth??'', $source->gender??''],
            ['Retain',$target->id,$correct,$target->full_name_en??'', $target->date_of_birth??'', $target->gender??''],
        ]);
        if(($source->date_of_birth??null)!==($target->date_of_birth??null)||($source->gender??null)!==($target->gender??null))$this->warn('Profile differences require review before merging.');
        if(Schema::hasTable('tb_student_enrollment')){
            $enrollments=DB::table('tb_student_enrollment')->whereIn('student_id',[$source->id,$target->id])->orderBy('academic_year_id')->get();
            $this->table(['Enrollment','Student ID','Academic year key','Campus key','Status'],$enrollments->map(fn($r)=>[$r->id,$r->student_id==$source->id?$old:$correct,$r->academic_year_id,$r->campus_id,$r->enrollment_status??$r->status??''])->all());
            $overlap=$enrollments->where('student_id',$source->id)->pluck('academic_year_id')->intersect($enrollments->where('student_id',$target->id)->pluck('academic_year_id'))->unique();
            if($overlap->isNotEmpty())$this->warn('Both records have enrollments in academic year keys: '.$overlap->implode(', ').'. Review overlapping enrollments.');
        }
        $schema=Schema::getCurrentSchemaName();
        $this->line('Database scope: '.$schema.' (current connection only)');
        $rows=[];
        foreach(Schema::getTableListing($schema,false) as $table){
            if($table==='tb_student')continue;
            $columns=Schema::getColumns($table);$foreign=[];
            foreach(Schema::getForeignKeys($table) as $key)foreach($key['columns'] as $column)$foreign[$column]=$key['foreign_table'];
            foreach($columns as $column){
                $name=$column['name'];$type=strtolower($column['type_name']);
                if(($foreign[$name]??null)==='tb_student'){$mode='Student foreign key';$values=[$source->id,$target->id];}
                elseif(in_array($name,['student_id','student_code','student_identifier','external_student_id'],true)){
                    if(isset($foreign[$name]))continue;
                    $numeric=preg_match('/int|numeric|decimal/',$type);
                    $mode=$numeric?'Unconstrained key: verify mapping':'Stored Student ID: verify mapping';
                    $values=$numeric?[$source->id,$target->id]:[$old,$correct];
                }else continue;
                $a=DB::table($table)->where($name,$values[0])->count();$b=DB::table($table)->where($name,$values[1])->count();
                if($a||$b)$rows[]=[$table,$name,$mode,$a,$b];
            }
        }
        $this->table(['Table','Column','Link type','Duplicate rows','Retain rows'],$rows);
        foreach(['tb_family_student'=>'family_id','tb_student_family_member'=>'family_member_id'] as $table=>$link){
            if(!Schema::hasTable($table))continue;
            $links=DB::table($table)->whereIn('student_id',[$source->id,$target->id])->get();
            $this->line('Family links: '.$table);
            $this->table(['Student ID','Related key','Relationship','Primary contact'],$links->map(fn($r)=>[$r->student_id==$source->id?$old:$correct,$r->$link,$r->relationship_type??'',isset($r->is_primary_contact)?(int)$r->is_primary_contact:''])->all());
            $shared=$links->where('student_id',$source->id)->pluck($link)->intersect($links->where('student_id',$target->id)->pluck($link))->unique();
            if($shared->isNotEmpty())$this->warn('Shared family link keys need deduplication and permission review: '.$shared->implode(', '));
        }

        $this->warn('JSON snapshots, polymorphic links, archived exports and files require a separate review; this audit does not certify a complete merge plan.');
        $this->info('Read only. No students, enrollments, certificates, payments or history were changed.');
        return self::SUCCESS;
    }
}
