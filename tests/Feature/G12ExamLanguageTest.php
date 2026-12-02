<?php

require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

use App\Http\Controllers\G12ExamLanguageController;
use App\Models\{G12ExamLanguageSelection,StudentEnrollment};
use App\Services\G12ExamLanguageChoices;
use App\Support\G12NationalExamPermissions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function(){
    createG9ExamLanguageSchema($this);
    (require database_path('migrations/2026_12_02_000001_create_g12_exam_language_selections.php'))->up();
    DB::table('tb_grade')->where('id',1)->update(['grade'=>'Grade 12','grade_short_name'=>'G12']);
    $this->controller=new G12ExamLanguageController;$this->forms=new G12ExamLanguageChoices;
    $this->withoutVite();$this->actingAs($this->admin);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
});

it('places the submenu before exam records and lists only Grade 12 enrollments',function(){
    expect(array_keys(G12NationalExamPermissions::submenus())[0])->toBe('exam-language');
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['records']->pluck('student_id')->sort()->values()->all())->toBe([1,2]);
    expect($view->render())->toContain('Grade 12 Exam Language Choices','Exam Stream','data-stream=');
    $this->get('/g12-national-exams/exam-language')->assertOk();
});

it('requires a valid stream when examining and a reason when not examining',function(){
    $save=fn($data)=>$this->controller->save(g12Request($this->admin,$data),StudentEnrollment::find(1),$this->forms);
    expect(fn()=>$save(['exam_language'=>'english','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$save(['exam_language'=>'not_exam','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    $response=$save(['exam_language'=>'english','exam_stream'=>'science','version'=>0]);
    expect($response->getData()->selection->exam_stream)->toBe('science');
    $save(['exam_language'=>'not_exam','exam_stream'=>'science','reason'=>'Studying abroad','version'=>1]);
    expect(G12ExamLanguageSelection::first()->exam_stream)->toBeNull()->and(G12ExamLanguageSelection::first()->reason)->toBe('Studying abroad');
    expect(fn()=>$save(['exam_language'=>'khmer','exam_stream'=>'social_science','version'=>1]))->toThrow(HttpException::class);
    $save(['exam_language'=>'khmer','exam_stream'=>'social_science','version'=>2]);
    expect(G12ExamLanguageSelection::first()->reason)->toBeNull()->and(G12ExamLanguageSelection::first()->exam_stream)->toBe('social_science');
    expect(DB::table('tb_g12_exam_record')->count())->toBe(0);
});

it('allows cross-campus viewing but restricts editing to permitted campuses',function(){
    $user=g12ExamUser(['view','exam-language','exam-language-edit']);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1]))->count())->toBe(2);
    expect(fn()=>$this->controller->save(g12Request($user,['exam_language'=>'khmer','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(2),$this->forms))->toThrow(HttpException::class);
    $this->controller->save(g12Request($user,['exam_language'=>'khmer','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(1),$this->forms);
    expect(G12ExamLanguageSelection::count())->toBe(1);
});

it('filters saved streams and languages and keeps choices separate by year',function(){
    foreach([[1,1,'science','english'],[2,1,'social_science','khmer'],[4,2,'social_science','khmer']] as [$enrollment,$year,$stream,$language]){
        $this->controller->save(g12Request($this->admin,['exam_language'=>$language,'exam_stream'=>$stream,'version'=>0]),StudentEnrollment::find($enrollment),$this->forms);
    }
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'exam_stream'=>'science']),$this->forms);
    expect($view->getData()['records']->pluck('student_id')->all())->toBe([1])->and($view->getData()['languageSummary']['english']['total'])->toBe(1);
    expect($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'exam_language'=>'khmer']))->pluck('student_id')->all())->toBe([2]);
    expect(G12ExamLanguageSelection::count())->toBe(3);
    expect(fn()=>$this->controller->save(g12Request($this->admin,['exam_language'=>'english','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(3),$this->forms))->toThrow(HttpException::class);
});
