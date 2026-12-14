<?php

require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

use App\Http\Controllers\EnrollmentWorkflowController;
use App\Models\{AcademicTrack,EnrollmentWorkflowAction,StudentEnrollment,StudentEnrollmentHistory};
use App\Services\EnrollmentWorkflowService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

beforeEach(function(){
    createG9ExamLanguageSchema($this);
    Schema::table('tb_grade',function(Blueprint $t){$t->integer('grade_order')->default(1);$t->boolean('status')->default(true);});
    DB::table('tb_grade')->where('id',1)->update(['grade'=>'Grade 12','grade_short_name'=>'G12','grade_order'=>12]);
    Schema::table('tb_class',function(Blueprint $t){$t->integer('grade_id')->nullable();$t->boolean('status')->default(true);});
    Schema::table('tb_session',function(Blueprint $t){$t->integer('session_order')->default(1);$t->boolean('status')->default(true);});
    Schema::table('tb_academic_year',function(Blueprint $t){$t->boolean('status')->default(true);$t->date('start_date')->nullable();$t->date('end_date')->nullable();});
    Schema::table('tb_student_enrollment',function(Blueprint $t){$t->integer('academic_track_id')->nullable();$t->string('student_type')->default('old');$t->date('ended_on')->nullable();$t->string('exit_reason')->nullable();$t->text('notes')->nullable();$t->timestamps();});
    Schema::create('tb_academic_track',function(Blueprint $t){$t->id();$t->integer('grade_id')->nullable();$t->string('name_en');$t->string('name_kh')->nullable();$t->string('stream_type');$t->string('language');$t->boolean('status')->default(true);$t->softDeletes();});
    DB::table('tb_academic_track')->insert([
        ['id'=>1,'grade_id'=>1,'name_en'=>'Science - Khmer','stream_type'=>'science','language'=>'khmer','status'=>1],
        ['id'=>2,'grade_id'=>1,'name_en'=>'Social Science - Khmer','stream_type'=>'social_science','language'=>'khmer','status'=>1],
        ['id'=>3,'grade_id'=>1,'name_en'=>'Disabled Science','stream_type'=>'science','language'=>'khmer','status'=>0],
        ['id'=>4,'grade_id'=>2,'name_en'=>'Other Grade','stream_type'=>'science','language'=>'khmer','status'=>1],
        ['id'=>5,'grade_id'=>1,'name_en'=>'Deleted Science','stream_type'=>'science','language'=>'english','status'=>1],
    ]);
    DB::table('tb_academic_track')->where('id',5)->update(['deleted_at'=>now()]);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1,'academic_track_id'=>1]);
    Schema::create('tb_student_enrollment_history',function(Blueprint $t){$t->id();foreach(['enrollment_id','student_id','campus_id','academic_year_id','grade_id','class_id','academic_track_id','session_id','changed_by'] as $field)$t->integer($field)->nullable();$t->string('action_type');$t->string('enrollment_status');$t->string('student_type');$t->date('effective_on');$t->text('reason')->nullable();$t->text('notes')->nullable();$t->timestamps();});
    (require database_path('migrations/2026_08_03_000013_create_enrollment_workflow_actions.php'))->up();
    (require database_path('migrations/2026_08_26_000001_add_promotion_lifecycle_to_workflows.php'))->up();
    (require database_path('migrations/2026_12_14_000001_add_track_snapshot_to_enrollment_workflows.php'))->up();
    $this->workflow=app(EnrollmentWorkflowService::class);$this->controller=new EnrollmentWorkflowController($this->workflow);
    $this->actingAs($this->admin);
    $this->transfer=['enrollment_id'=>1,'to_campus_id'=>2,'to_grade_id'=>1,'to_class_id'=>1,'to_session_id'=>1,'to_academic_track_id'=>2,'effective_on'=>'2026-12-14'];
});

it('offers active tracks and saves the selected Grade 12 transfer track with reversible history',function(){
    $options=$this->controller->options(g12Request($this->admin,['mode'=>'transfer']))->getData(true);
    expect(collect($options['academicTracks'])->pluck('id')->sort()->values()->all())->toBe([1,2,4]);
    $response=$this->controller->transfer(g12Request($this->admin,$this->transfer));
    expect($response->getData(true)['data']['academic_track_id'])->toBe(2)
        ->and(StudentEnrollment::find(1)->academic_track_id)->toBe(2)
        ->and(StudentEnrollmentHistory::sole()->academic_track_id)->toBe(2)
        ->and(EnrollmentWorkflowAction::sole()->academic_track_snapshot)->toBe(['from'=>1,'to'=>2]);
    $this->workflow->reverseTransfer(EnrollmentWorkflowAction::sole(),['effective_on'=>'2026-12-14']);
    expect(StudentEnrollment::find(1)->academic_track_id)->toBe(1)
        ->and(StudentEnrollment::find(1)->campus_id)->toBe(1)
        ->and(StudentEnrollmentHistory::where('action_type','reverse_transfer')->sole()->academic_track_id)->toBe(1);
});

it('rejects missing inactive deleted or wrong-grade transfer tracks without changing enrollment',function($track){
    $before=StudentEnrollment::find(1)->toArray();
    expect(fn()=>$this->controller->transfer(g12Request($this->admin,array_replace($this->transfer,['to_academic_track_id'=>$track]))))->toThrow(ValidationException::class);
    expect(StudentEnrollment::find(1)->toArray())->toBe($before)->and(EnrollmentWorkflowAction::count())->toBe(0)->and(StudentEnrollmentHistory::count())->toBe(0);
})->with([null,'',3,4,5,999]);

it('clears the Grade 12 track on transfer to a lower grade and restores it on reversal',function(){
    $this->controller->transfer(g12Request($this->admin,array_replace($this->transfer,['to_grade_id'=>2,'to_academic_track_id'=>null])));
    expect(StudentEnrollment::find(1)->academic_track_id)->toBeNull()->and(EnrollmentWorkflowAction::sole()->academic_track_snapshot)->toBe(['from'=>1,'to'=>null]);
    $this->workflow->reverseTransfer(EnrollmentWorkflowAction::sole(),['effective_on'=>'2026-12-14']);
    expect(StudentEnrollment::find(1)->academic_track_id)->toBe(1);
});

it('saves the target track for class and selected transfers',function($method){
    DB::table('tb_student_enrollment')->where('id',2)->update(['campus_id'=>1,'academic_track_id'=>1,'session_id'=>1]);
    $data=$this->transfer+['from_campus_id'=>1,'from_academic_year_id'=>1,'from_grade_id'=>1,'from_class_id'=>1,'enrollment_ids'=>[1,2]];
    $result=$this->controller->{$method}(g12Request($this->admin,$data))->getData(true);
    expect($result['count'])->toBe(2)->and(StudentEnrollment::whereIn('id',[1,2])->pluck('academic_track_id')->all())->toBe([2,2])
        ->and(EnrollmentWorkflowAction::count())->toBe(2)->and(StudentEnrollmentHistory::pluck('academic_track_id')->all())->toBe([2,2]);
})->with(['transferClass','transferSelected']);

it('restores a previously blank Grade 12 track when reversing a transfer',function(){
    DB::table('tb_student_enrollment')->where('id',1)->update(['academic_track_id'=>null]);
    $this->controller->transfer(g12Request($this->admin,$this->transfer));
    $this->workflow->reverseTransfer(EnrollmentWorkflowAction::sole(),['effective_on'=>'2026-12-14']);
    expect(StudentEnrollment::find(1)->academic_track_id)->toBeNull();
});
