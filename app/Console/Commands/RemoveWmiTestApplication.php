<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use RuntimeException;

class RemoveWmiTestApplication extends Command
{
    protected $signature='wmi:remove-test-application {reference : Exact online application reference} {--apply : Remove only the reviewed test application and its candidate} {--by= : Responsible staff login email} {--expect-name= : Exact candidate English name from preview} {--expect-year= : WMI year from preview}';
    protected $description='Preview removal of one confirmed WMI test application; back up before deleting and block linked exam data';

    public function handle(): int
    {
        try{
            DB::transaction(function(){
                $reference=(string)$this->argument('reference');
                $application=DB::table('wmi_online_applications')->where('reference',$reference)->lockForUpdate()->sole();
                if($application->status!=='confirmed'||!$application->wmi_registration_id)throw new RuntimeException('Expected a confirmed application linked to a registration. Nothing changed.');
                $registration=DB::table('wmi_registrations')->where('id',$application->wmi_registration_id)->lockForUpdate()->sole();
                $year=DB::table('wmi_years')->where('id',$registration->wmi_year_id)->value('year');
                if($registration->wmi_year_id!==$application->wmi_year_id||$registration->registration_channel!=='online')throw new RuntimeException('Application and candidate linkage requires manual review. Nothing changed.');
                $events=DB::table('wmi_online_application_events')->where('application_id',$application->id)->lockForUpdate()->get();
                $this->line('Database: '.DB::connection()->getDatabaseName());
                $this->table(['Reference','Candidate','WMI year','Candidate ID','History events'],[[$reference,$registration->student_name,$year,$registration->id,$events->count()]]);
                $blockers=[];
                foreach(['room_no','seat_no','wmi_id_number'] as $field)if(!blank($registration->$field??null))$blockers[]='Candidate has assigned '.$field;
                $targets=['wmi_registrations'=>[$registration->id],'wmi_online_applications'=>[$application->id],'wmi_online_application_events'=>$events->pluck('id')->all()];
                $schema=Schema::getCurrentSchemaName();
                foreach(Schema::getTableListing($schema,false) as $table){
                    foreach(Schema::getForeignKeys($table) as $key){
                        if(!isset($targets[$key['foreign_table']]))continue;
                        if(count($key['columns'])!==1||($key['foreign_columns']??[])!==['id']||($key['foreign_schema']??$schema)!==$schema)throw new RuntimeException('Unsupported dependency requires manual review: '.$table);
                        $column=$key['columns'][0];
                        $linked=DB::table($table)->whereIn($column,$targets[$key['foreign_table']])->lockForUpdate()->get();
                        if($linked->isEmpty())continue;
                        if($table==='wmi_online_applications'&&$column==='wmi_registration_id'&&$linked->count()===1&&$linked->first()->id===$application->id)continue;
                        if($table==='wmi_online_application_events'&&$column==='application_id'&&$key['foreign_table']==='wmi_online_applications')continue;
                        $blockers[]=$table.': '.$linked->count().' linked records';
                    }
                }
                foreach($blockers as $blocker)$this->warn('BLOCKER: '.$blocker);
                if(!$this->option('apply')){
                    $this->info('Preview only. No data changed. Uploads, student identity and school enrollment will be preserved.');return;
                }
                if($blockers)throw new RuntimeException('Removal blocked by exam assignments or other linked records. Nothing changed.');
                if((string)$this->option('expect-name')!==$registration->student_name||(string)$this->option('expect-year')!==(string)$year)throw new RuntimeException('Specify matching --expect-name and --expect-year from the preview. Nothing changed.');
                if(blank($this->option('by')))throw new RuntimeException('Specify --by with the responsible staff login email. Nothing changed.');
                $actor=User::where('email',$this->option('by'))->sole();
                if(DB::getDriverName()==='mysql')foreach(Schema::getTables($schema) as $table){
                    if(isset($targets[$table['name']])&&strtolower($table['engine']??'')!=='innodb')throw new RuntimeException('Target table is not transactional: '.$table['name']);
                }
                $backup='wmi-test-removals/'.Str::uuid().'.json';
                $snapshot=['operation'=>'remove_confirmed_wmi_test_application','database'=>DB::connection()->getDatabaseName(),'prepared_at'=>now()->toIso8601String(),'actor_id'=>$actor->id,'actor_email'=>$actor->email,
                    'application'=>(array)$application,'registration'=>(array)$registration,'events'=>$events->map(fn($event)=>(array)$event)->all(),
                    'note'=>'Snapshot prepared before transaction commit. Receipt and reference document files are retained at their existing paths. Student and school enrollment are untouched.'];
                if(!Storage::disk('local')->put($backup,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private'))throw new RuntimeException('Could not write recovery backup. Nothing changed.');
                DB::table('wmi_online_application_events')->where('application_id',$application->id)->delete();
                if(DB::table('wmi_online_applications')->where('id',$application->id)->where('reference',$reference)->delete()!==1)throw new RuntimeException('Application changed. Removal rolled back.');
                if(DB::table('wmi_registrations')->where('id',$registration->id)->delete()!==1)throw new RuntimeException('Candidate changed. Removal rolled back.');
                $this->line('Private recovery backup: '.Storage::disk('local')->path($backup));
            });
            if($this->option('apply'))$this->info('Test application and registration removed. Student records and uploaded files are preserved.');
            return self::SUCCESS;
        }catch(\Throwable $error){
            $this->error($error->getMessage());$this->warn('No database changes were committed.');return self::FAILURE;
        }
    }
}
