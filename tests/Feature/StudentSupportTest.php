<?php
require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

use App\Models\{User,StudentSupportCase,StudentSupportAppointment,StudentSupportNote,StudentSupportAction};
use App\Services\StudentSupport;
use App\Http\Controllers\StudentSupportController;
use App\Support\{StudentSupportPermissions as SupportAccess,ProgramWorkspace};
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Database\Schema\Blueprint;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Validation\ValidationException;

beforeEach(function(){
    createG9ExamLanguageSchema($this);
    (require database_path('migrations/2026_12_18_000008_create_student_support_module.php'))->up();
    (require database_path('migrations/2026_12_21_000002_add_student_discipline_workflow.php'))->up();
    (require database_path('migrations/2026_12_24_000001_add_discipline_level_consequences.php'))->up();
    (require database_path('migrations/2026_12_30_000001_add_khmer_discipline_issue_descriptions.php'))->up();
    (require database_path('migrations/2026_12_21_000003_add_student_referral_intake.php'))->up();
    ProgramWorkspace::registerMissing();
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');});
    Schema::create('hrm_staff',function(Blueprint $t){$t->id();foreach(['staff_code','name_en','name_kh','gender','photo_path','phone','work_email','email'] as $field)$t->string($field)->nullable();foreach(['position_id','department_id','primary_campus_id'] as $field)$t->integer($field)->nullable();$t->boolean('status')->default(true);$t->string('employment_status')->default('active');$t->softDeletes();});
    Schema::create('hrm_staff_campuses',function(Blueprint $t){$t->integer('staff_id');$t->integer('campus_id');$t->boolean('status')->default(true);$t->boolean('is_primary')->default(false);$t->timestamp('assigned_at')->nullable();$t->timestamps();});
    $this->service=new StudentSupport;$this->supportController=new StudentSupportController($this->service);
    $this->withoutVite();$this->actingAs($this->admin);
    view()->share('errors',new \Illuminate\Support\ViewErrorBag);
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    $this->travelTo(\Carbon\Carbon::parse('2026-12-18 01:00:00','UTC'));
});
afterEach(function(){$this->travelBack();});

it('limits Overview campuses and counts to School Information availability for the selected academic year',function(){
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    DB::table('campus_academic_year_availability')->insert([
        ['campus_id'=>2,'academic_year_id'=>1,'is_operating'=>false],
        ['campus_id'=>1,'academic_year_id'=>2,'is_operating'=>false],
    ]);
    supportCase(['kind'=>'discipline','campus_id'=>1]);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2]);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>4]);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard']));
    $data=$view->getData();
    expect($data['campuses']->modelKeys())->toBe([1])->and($data['stats']['open'])->toBe(1)->and($data['openCaseCampuses']->pluck('name')->all())->toBe([$data['campuses']->first()->campus_name_en]);
    $document=new DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$view->render());$xpath=new DOMXPath($document);
    $rows=$xpath->query('//div[@aria-label="Open discipline cases by campus"]//tr[@data-support-campus-row]');
    expect($rows->length)->toBe(1);
    parse_str(parse_url($rows->item(0)->getAttribute('data-support-campus-row'),PHP_URL_QUERY),$rowQuery);
    expect($rowQuery['campus_id'])->toBe('1')->and($rowQuery['academic_year_id'])->toBe('1')->and($rowQuery['status'])->toBe('active');
    expect($xpath->evaluate('string(.//a/@href)',$rows->item(0)))->toBe($rows->item(0)->getAttribute('data-support-campus-row'));
    $past=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>2]))->getData();
    expect($past['campuses']->modelKeys())->toBe([2])->and($past['stats']['open'])->toBe(1);
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>1,'campus_id'=>2])))->toThrow(ValidationException::class);
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','academic_year_id'=>1,'campus_id'=>2])))->toThrow(ValidationException::class);
    $all=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>'']))->getData();
    expect($all['campuses']->modelKeys())->toBe([1,2])->and($all['stats']['open'])->toBe(3);
    $user=supportUser(['view','discipline']);
    $empty=$this->supportController->index(supportRequest($user,['section'=>'dashboard','academic_year_id'=>2]))->getData();
    expect($empty['campuses'])->toBeEmpty()->and($empty['stats']['open'])->toBe(0)->and($empty['openCaseCampuses'])->toBeEmpty();
    // The supplied campus from the previous year can be cleared before changing years.
    $single=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>2,'campus_id'=>'']))->getData();
    expect($single['campus'])->toBe(2)->and($single['stats']['open'])->toBe(1);
});

it('shows today discipline cases by campus with links to the matching dated list',function(){
    // Cambodia has reached the next day while UTC is still on December 18.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-18 18:00:00','UTC'));
    $todayCase=supportCase(['kind'=>'discipline','occurred_on'=>'2026-12-19','student_gender'=>'M']);
    supportCase(['kind'=>'discipline','occurred_on'=>'2026-12-19','status'=>'closed','student_gender'=>'M']);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2,'occurred_on'=>'2026-12-19']);
    supportCase(['kind'=>'discipline','occurred_on'=>'2026-12-18']);
    supportCase(['kind'=>'counselling','occurred_on'=>'2026-12-19']);
    DB::table('tb_student_enrollment')->where('id',4)->update(['academic_year_id'=>2]);
    supportCase(['kind'=>'discipline','enrollment_id'=>4,'occurred_on'=>'2026-12-19']);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard']));
    $data=$view->getData();
    expect($data['stats']['today_cases'])->toBe(3)
        ->and($data['todayCaseCampuses']->pluck('total')->all())->toBe([2,1])
        ->and($data['todayCaseCampuses']->pluck('percentage')->all())->toBe([66.7,33.3]);
    expect($data['todayDisciplineSummary']['totals']['cases'])->toBe(3)
        ->and($data['todayCaseCampuses']->first()['students'])->toBe(1)
        ->and($data['todayCaseCampuses']->first()['male'])->toBe(1)
        ->and($data['todayCaseCampuses']->first()['male_percentage'])->toBe(100.0);
    foreach($data['todayCaseCampuses'] as $row){
        parse_str(parse_url($row['url'],PHP_URL_QUERY),$query);
        $list=$this->supportController->index(supportRequest($this->admin,$query))->getData();
        expect($query['case_date'])->toBe('2026-12-19')->and($list['records']->total())->toBe(1);
    }
    expect($view->render())->toContain('Open Discipline Cases','Today&#039;s Discipline Cases','Total Cases');
    $document=new DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$view->render());$xpath=new DOMXPath($document);
    expect($xpath->query('//div[@aria-label="Today\'s discipline cases by campus"]//tr[@data-support-campus-row]')->length)->toBe(2);
    $user=supportUser(['view','discipline']);
    $limited=$this->supportController->index(supportRequest($user,['section'=>'dashboard']))->getData();
    expect($limited['stats']['today_cases'])->toBe(2)->and($limited['todayCaseCampuses'])->toHaveCount(1);
    $past=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','month_from'=>'2026-11','month_to'=>'2026-11']))->getData();
    expect($past['stats']['today_cases'])->toBe(0)->and($past['todayCaseCampuses']->pluck('percentage')->all())->toBe([0,0]);
});

it('summarizes unique open discipline students and applied consequences within the Overview filters',function(){
    $options=app(App\Services\StudentDiscipline::class)->options('wis');
    $first=$options->firstWhere('code','DO-01');$second=$options->firstWhere('code','DO-02');$third=$options->firstWhere('code','DO-03');
    DB::table('student_support_discipline_options')->where('id',$first->id)->update(['active'=>1,'sort_order'=>1]);
    DB::table('student_support_discipline_options')->where('id',$second->id)->update(['active'=>1,'sort_order'=>2]);
    $male=supportCase(['kind'=>'discipline','student_gender'=>'M']);
    supportCase(['kind'=>'discipline','student_gender'=>'Male']); // Same student, second case.
    $female=supportCase(['kind'=>'discipline','student_key'=>2,'student_gender'=>'ស្រី']);
    $campusTwo=supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2,'student_key'=>1,'student_gender'=>'M']);
    $closed=supportCase(['kind'=>'discipline','status'=>'closed','student_key'=>3,'student_gender'=>'F']);
    $outside=supportCase(['kind'=>'discipline','occurred_on'=>'2026-11-01','student_key'=>4,'student_gender'=>'F']);
    supportCase(['kind'=>'counselling','student_key'=>5,'student_gender'=>'F']);
    $category=$options->firstWhere('kind','category');
    $encounter=function($case,$option,$status='applied')use($category){
        return DB::table('student_support_encounters')->insertGetId(['case_id'=>$case->id,'met_on'=>'2026-12-18','incident_on'=>'2026-12-18','category_id'=>$category->id,'consequence_id'=>$option->id,'data'=>'{}','status'=>$status,'created_by'=>1]);
    };
    $encounter($male,$first);$encounter($male,$first); // Repeated meetings count this case once.
    $encounter($male,$second,'pending');$encounter($female,$second,'approved');
    $encounter($female,$third); // Retired setting stays visible for its applied history.
    $encounter($campusTwo,$first);$encounter($closed,$second);$encounter($outside,$second);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','month_from'=>'2026-12','month_to'=>'2026-12']));
    $data=$view->getData();$summary=$data['openDisciplineSummary'];$campus=$summary['campuses']->firstWhere('id',1);
    expect($campus['total'])->toBe(3)->and($campus['students'])->toBe(2)
        ->and($campus['male'])->toBe(1)->and($campus['female'])->toBe(1)
        ->and($campus['male_percentage'])->toBe(50.0)->and($campus['female_percentage'])->toBe(50.0)
        ->and($campus['consequences'][$first->id])->toBe(1)->and($campus['consequences'][$third->id])->toBe(1)
        ->and($summary['totals']['cases'])->toBe(4)->and($summary['totals']['students'])->toBe(2)
        ->and($summary['totals']['consequences'][$first->id])->toBe(2)
        ->and($summary['totals']['consequences'][$second->id]??0)->toBe(0)
        ->and($summary['consequences']->pluck('code')->all())->toBe(['DO-01','DO-02','DO-03']);
    expect($view->render())->toContain('ចំនួនករណីសរុប','Cases/Issues Dealing','សិស្សសរុប','# of Student','Consequence','M: 1 (50%)','F: 1 (50%)');
    $limited=$this->supportController->index(supportRequest(supportUser(['view','discipline']),['section'=>'dashboard','month_from'=>'2026-12','month_to'=>'2026-12']))->getData()['openDisciplineSummary'];
    expect($limited['totals']['cases'])->toBe(3)->and($limited['totals']['consequences'][$first->id])->toBe(1);
});

it('handles empty Open Discipline summaries and unspecified genders without dividing by zero',function(){
    $empty=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard']))->getData()['openDisciplineSummary'];
    expect($empty['totals']['students'])->toBe(0)->and($empty['totals']['male_percentage'])->toBe(0)
        ->and($empty['totals']['female_percentage'])->toBe(0)->and($empty['consequences'])->toBeEmpty();
    supportCase(['kind'=>'discipline','student_gender'=>null]);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard']));
    $summary=$view->getData()['openDisciplineSummary'];
    expect($summary['totals']['students'])->toBe(1)->and($summary['totals']['unknown_gender'])->toBe(1)
        ->and($summary['totals']['male_percentage'])->toBe(0.0)->and($summary['totals']['female_percentage'])->toBe(0.0);
    expect($view->render())->toContain('Unspecified: 1','No active settings');
});

it('filters Overview by inclusive month range and campus links match the open discipline list',function(){
    $first=supportCase(['kind'=>'discipline','campus_id'=>1,'occurred_on'=>'2026-10-01']);
    supportCase(['kind'=>'discipline','campus_id'=>1,'occurred_on'=>'2026-11-30','status'=>'monitoring']);
    $second=supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2,'occurred_on'=>'2026-11-15']);
    supportCase(['kind'=>'discipline','occurred_on'=>'2026-12-01']);
    supportCase(['kind'=>'discipline','occurred_on'=>'2026-10-10','status'=>'closed']);
    supportCase(['kind'=>'counselling','occurred_on'=>'2026-10-10']);
    DB::table('tb_student_enrollment')->where('id',4)->update(['academic_year_id'=>2]);
    supportCase(['kind'=>'discipline','enrollment_id'=>4,'occurred_on'=>'2026-10-15']);
    $request=supportRequest($this->admin,['section'=>'dashboard','month_from'=>'2026-10','month_to'=>'2026-11']);
    $view=$this->supportController->index($request);$data=$view->getData();
    expect($data['stats']['open'])->toBe(3)->and($data['allCampuses'])->toBeTrue()->and($request->integer('academic_year_id'))->toBe(1);
    expect($data['openCaseCampuses']->pluck('total')->all())->toBe([2,1])->and($data['openCaseCampuses']->pluck('percentage')->all())->toBe([66.7,33.3]);
    foreach($data['openCaseCampuses'] as $row){
        parse_str(parse_url($row['url'],PHP_URL_QUERY),$query);
        $list=$this->supportController->index(supportRequest($this->admin,$query))->getData();
        expect($list['records']->total())->toBe(1);
        expect($query['month_from'])->toBe('2026-10')->and($query['month_to'])->toBe('2026-11')->and($query['status'])->toBe('active');
    }
    $html=$view->render();expect($html)->toContain('Month Range','Total Cases','support-open-campus')->not->toContain('@else','@endif');
    if(getenv('SUPPORT_OVERVIEW_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/overview-range-page.html'),$html);
    $user=supportUser(['view','discipline']);
    $scoped=$this->supportController->index(supportRequest($user,['section'=>'dashboard','month_from'=>'2026-10','month_to'=>'2026-11']))->getData();
    expect($scoped['stats']['open'])->toBe(2)->and($scoped['campuses']->modelKeys())->toBe([1]);
    expect(fn()=>$this->supportController->index(supportRequest($user,['section'=>'dashboard','campus_id'=>2])))->toThrow(HttpException::class);
    $allYears=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>'','month_from'=>'2026-10','month_to'=>'2026-11']))->getData();
    expect($allYears['stats']['open'])->toBe(4);
    parse_str(parse_url($allYears['openCaseCampuses']->first()['url'],PHP_URL_QUERY),$query);
    expect($query['academic_year_id'])->toBe('')->and($this->supportController->index(supportRequest($this->admin,$query))->getData()['records']->total())->toBe(1);
    foreach([['month_from'=>'2026-12','month_to'=>'2026-10'],['month_from'=>'2026-13','month_to'=>'2026-14'],['month_from'=>'2026-10']] as $range){
        expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard']+$range)))->toThrow(ValidationException::class);
    }
});

it('creates consequences with automatic codes optional requirements and preserves level assignments on edit',function(){
    $service=app(\App\Services\StudentDiscipline::class);
    $data=['kind'=>'consequence','name_en'=>'Parent meeting','sort_order'=>3,'active'=>1];
    $service->saveOption(supportRequest($this->admin,$data),'wis',1);
    $row=DB::table('student_support_discipline_options')->where('name_en','Parent meeting')->first();
    expect($row->code)->toStartWith('CON-')->and((bool)$row->requires_approval)->toBeFalse()->and((bool)$row->requires_document)->toBeFalse();
    $level=DB::table('student_support_discipline_options')->where('program','wis')->where('kind','level')->first();
    DB::table('student_support_discipline_options')->where('id',$row->id)->update(['level_ids'=>json_encode([$level->id])]);
    DB::table('student_support_discipline_options')->where('id',$level->id)->update(['consequence_ids'=>json_encode([$row->id])]);
    $service->saveOption(supportRequest($this->admin,array_replace($data,['option_id'=>$row->id,'version'=>1,'name_en'=>'Parent conference','requires_approval'=>null,'requires_document'=>'','level_ids'=>[]])),'wis',1);
    $updated=DB::table('student_support_discipline_options')->where('id',$row->id)->first();
    expect($updated->code)->toBe($row->code)->and(json_decode($updated->level_ids,true))->toBe([$level->id])->and((bool)$updated->requires_approval)->toBeFalse()->and((bool)$updated->requires_document)->toBeFalse();
    expect(json_decode(DB::table('student_support_discipline_options')->where('id',$level->id)->value('consequence_ids'),true))->toBe([$row->id]);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $page=$this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab=consequence')->assertOk()->assertSee('Parent conference')->assertSee('data-policy-consequence-column',false);
    if(getenv('DISCIPLINE_LEVEL_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/consequence-page.html'),$page->getContent());
});

it('assigns multiple shared consequences to levels with automatic codes and enforced eligibility',function(){
    $service=app(\App\Services\StudentDiscipline::class);
    $consequences=DB::table('student_support_discipline_options')->where('program','wis')->where('kind','consequence')->take(2)->get();
    DB::table('student_support_discipline_options')->whereIn('id',$consequences->pluck('id'))->update(['active'=>1]);
    $data=['kind'=>'level','name_en'=>'Custom level','sort_order'=>9,'active'=>1,'requires_approval'=>0,'requires_document'=>0,'consequence_ids'=>$consequences->pluck('id')->all()];
    $service->saveOption(supportRequest($this->admin,$data),'wis',1);
    $first=DB::table('student_support_discipline_options')->where('name_en','Custom level')->first();
    expect($first->code)->toStartWith('LEVEL-')->and(json_decode($first->consequence_ids,true))->toBe($consequences->pluck('id')->all());
    $service->saveOption(supportRequest($this->admin,array_replace($data,['name_en'=>'Shared level'])),'wis',1);
    $second=DB::table('student_support_discipline_options')->where('name_en','Shared level')->first();
    expect(json_decode($second->consequence_ids,true))->toContain($consequences[0]->id);
    $case=supportCase(['kind'=>'discipline']);
    $service->record(supportRequest($this->admin,disciplineMeeting(['level_id'=>$first->id,'consequence_id'=>$consequences[0]->id])),$case);
    expect(\App\Models\StudentSupportEncounter::where('case_id',$case->id)->count())->toBe(1);
    $service->saveOption(supportRequest($this->admin,array_replace($data,['option_id'=>$first->id,'version'=>1,'consequence_ids'=>[$consequences[1]->id]])),'wis',1);
    $updated=DB::table('student_support_discipline_options')->where('id',$first->id)->first();
    expect($updated->code)->toBe($first->code)->and(json_decode($updated->consequence_ids,true))->toBe([$consequences[1]->id]);
    $otherCase=supportCase(['kind'=>'discipline']);
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting(['level_id'=>$first->id,'consequence_id'=>$consequences[0]->id])),$otherCase))->toThrow(HttpException::class);
    $foreign=DB::table('student_support_discipline_options')->where('program','gep')->where('kind','consequence')->first();
    expect(fn()=>$service->saveOption(supportRequest($this->admin,array_replace($data,['consequence_ids'=>[$foreign->id]])),'wis',1))->toThrow(HttpException::class);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $page=$this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab=level')->assertOk()->assertSee('data-policy-level-column',false)->assertSee('name="consequence_ids[]"',false)->assertSee('Custom level');
    if(getenv('DISCIPLINE_LEVEL_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/discipline-level-page.html'),$page->getContent());
});

it('generates specific issue codes while validating the category and preserving existing codes',function(){
    $service=app(\App\Services\StudentDiscipline::class);
    $category=DB::table('student_support_discipline_options')->where('program','wis')->where('kind','category')->first();
    $data=['kind'=>'issue','name_en'=>'New specific issue','parent_id'=>$category->id,'sort_order'=>3,'active'=>1,'requires_approval'=>0,'requires_document'=>0];
    $service->saveOption(supportRequest($this->admin,$data),'wis',1);
    $row=DB::table('student_support_discipline_options')->where('name_en','New specific issue')->first();
    expect($row->code)->toStartWith('ISSUE-')->and(strlen($row->code))->toBeLessThanOrEqual(40)->and($row->sort_order)->toBe(3);
    $service->saveOption(supportRequest($this->admin,array_replace($data,['option_id'=>$row->id,'version'=>1,'name_en'=>'Updated specific issue'])),'wis',1);
    expect(DB::table('student_support_discipline_options')->where('id',$row->id)->value('code'))->toBe($row->code);
    expect(fn()=>$service->saveOption(supportRequest($this->admin,array_replace($data,['parent_id'=>999999])),'wis',1))->toThrow(HttpException::class);
});

it('generates unique issue category codes automatically and preserves them during edits',function(){
    $service=app(\App\Services\StudentDiscipline::class);
    $data=['kind'=>'category','name_en'=>'New category','sort_order'=>2,'active'=>1,'requires_approval'=>0,'requires_document'=>0];
    $service->saveOption(supportRequest($this->admin,$data),'wis',1);
    $first=DB::table('student_support_discipline_options')->where('name_en','New category')->first();
    expect($first->code)->toStartWith('CAT-')->and(strlen($first->code))->toBeLessThanOrEqual(40);
    $service->saveOption(supportRequest($this->admin,array_replace($data,['name_en'=>'Another category','code'=>'USER-CODE'])),'wis',1);
    $second=DB::table('student_support_discipline_options')->where('name_en','Another category')->first();
    expect($second->code)->not->toBe($first->code)->not->toBe('USER-CODE');
    $service->saveOption(supportRequest($this->admin,array_replace($data,['option_id'=>$first->id,'version'=>1,'name_en'=>'Updated category'])),'wis',1);
    $updated=DB::table('student_support_discipline_options')->where('id',$first->id)->first();
    expect($updated->code)->toBe($first->code)->and($updated->name_en)->toBe('Updated category');
});

it('manages discipline relationships with status versions scoped deletion and Central permissions',function(){
    $service=app(\App\Services\StudentDiscipline::class);
    $data=['kind'=>'relationship','code'=>'REL-PARENT','name_en'=>'Parent','sort_order'=>1,'active'=>1,'requires_approval'=>0,'requires_document'=>0];
    $service->saveOption(supportRequest($this->admin,$data),'wis',1);
    $row=DB::table('student_support_discipline_options')->where('code','REL-PARENT')->first();
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $html=$this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab=relationship')->assertOk()->assertSee('Assign Relationship')->assertSee('Relationship Name')->assertSee('Parent')->getContent();
    expect(strpos($html,'data-settings-tab="role"'))->toBeLessThan(strpos($html,'data-settings-tab="relationship"'));
    $service->saveOption(supportRequest($this->admin,array_replace($data,['option_id'=>$row->id,'version'=>1,'name_en'=>'Parent / Guardian'])),'wis',1);
    $service->setStatus(supportRequest($this->admin,['option_id'=>$row->id,'version'=>2,'active'=>0]),'wis',1);
    expect(DB::table('student_support_discipline_options')->where('id',$row->id)->value('active'))->toBe(0);
    expect(fn()=>$service->deleteRelationship(supportRequest($this->admin,['option_id'=>$row->id,'version'=>1]),'wis',1))->toThrow(HttpException::class);
    expect(fn()=>$service->deleteRelationship(supportRequest($this->admin,['option_id'=>$row->id,'version'=>3]),'gep',1))->toThrow(HttpException::class);
    $role=DB::table('student_support_discipline_options')->where('kind','role')->first();
    expect(fn()=>$service->deleteRelationship(supportRequest($this->admin,['option_id'=>$role->id,'version'=>$role->version]),'wis',1))->toThrow(HttpException::class);
    $user=supportUser(['view','settings','policy']);
    expect(fn()=>$service->deleteRelationship(supportRequest($user,['option_id'=>$row->id,'version'=>3]),'wis',1))->toThrow(HttpException::class);
    $service->deleteRelationship(supportRequest($this->admin,['option_id'=>$row->id,'version'=>3]),'wis',1);
    expect(DB::table('student_support_discipline_options')->where('id',$row->id)->exists())->toBeFalse()->and(DB::table('student_support_events')->where('action','relationship.deleted')->count())->toBe(1);
});

function supportRequest(User $user,array $data=[]): \Illuminate\Http\Request
{
    $request=g12Request($user,$data,'/student-discipline');$request->session()->put('selected_program',$data['program']??'wis');return $request;
}
function supportUser(array $actions): User
{
    foreach(['program-workspaces.view','program-workspaces.wis.view',...array_map(fn($a)=>'student-discipline.'.$a,$actions)] as $code){
        $id=DB::table('access_permissions')->where('code',$code)->value('id');DB::table('access_user_permission_overrides')->insertOrIgnore(['user_id'=>2,'permission_id'=>$id,'allowed'=>true]);
    }
    return User::find(2);
}
function supportCase(array $changes=[]): StudentSupportCase
{
    return StudentSupportCase::create(array_replace(['program'=>'wis','campus_id'=>1,'student_key'=>1,'enrollment_id'=>1,'student_code'=>'00123','student_name'=>'Existing school name','academic_label'=>'2026-2027','class_label'=>'9A','kind'=>'counselling','category'=>'Wellbeing','title'=>'Private support','description'=>'Referral summary','priority'=>'normal','status'=>'open','occurred_on'=>'2026-12-18','created_by'=>1,'assigned_to'=>1],$changes));
}
function supportBooking(array $changes=[]): array
{
    return array_replace(['program'=>'wis','campus_id'=>1,'enrollment_id'=>1,'host_id'=>1,'type'=>'counselling','title'=>'Student meeting','starts_at'=>'2026-12-21T09:00','ends_at'=>'2026-12-21T09:30','room'=>'Counselling Room','repeat_count'=>1,'reminder_minutes'=>60,'attendees'=>[['name'=>'Parent One','relationship'=>'mother','phone'=>'012345678']]],$changes);
}

function referralIntakeData(array $changes=[]): array
{
    $options=app(App\Services\StudentDiscipline::class)->options('wis');
    return array_replace(['program'=>'wis','structured_referral'=>1,'enrollment_id'=>1,'academic_year_id'=>1,'campus_id'=>1,'kind'=>'discipline','title'=>'Student support concern','occurred_on'=>'2026-12-18','priority'=>'normal',
        'category_id'=>$options->firstWhere('code','ACADEMIC')->id,'specific_ids'=>[$options->firstWhere('code','ACADEMIC_1')->id],
        'meeting_with'=>['student','mother'],'description_html'=>'<p style="text-align:center;color:#123456;font-size:18px">Observed concern</p>','intake_status'=>'referred'],$changes);
}

it('returns authorized referral student and parent information without exposing another campus',function(){
    Schema::table('tb_family_member',fn(Blueprint $t)=>$t->string('phone')->nullable());
    DB::table('tb_family_member')->insert(['id'=>9,'full_name_en'=>'Mother English','full_name_kh'=>'Mother Khmer','relationship_type'=>'mother','occupation_en'=>'Teacher','phone'=>'012345678']);
    DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>9,'relationship_type'=>'mother']);
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'students/photos/referral-student.webp']);
    $lookup=app(App\Services\StudentReferralLookup::class);$user=supportUser(['view','referrals','refer']);
    $data=$lookup->detail(supportRequest($user,['campus_id'=>1,'enrollment_id'=>1]));
    expect($data['parents']['mother'])->toMatchArray(['name_en'=>'Mother English','occupation'=>'Teacher','phone'=>'012345678'])->and($data['student']['student_code'])->not->toBeEmpty();
    expect($data['student']['photo_url'])->toBe(asset('storage/students/photos/referral-student.webp'));
    $rows=$lookup->load(supportRequest($user,['academic_year_id'=>1,'campus_id'=>1,'q'=>$data['student']['student_code']]))['students'];
    expect($rows->firstWhere('id',1)['photo_url'])->toBe($data['student']['photo_url']);
    expect(fn()=>$lookup->detail(supportRequest($user,['campus_id'=>2,'enrollment_id'=>2])))->toThrow(HttpException::class);
});

it('adds initial relationship choices only when no relationships have been configured',function(){
    $custom=DB::table('student_support_discipline_options')->insertGetId(['program'=>'gep','kind'=>'relationship','code'=>'REL-CUSTOM','name_en'=>'Custom relationship','active'=>false]);
    $migration=require database_path('migrations/2026_12_24_000002_seed_initial_discipline_relationships.php');
    $migration->up();$migration->up();
    $options=app(App\Services\StudentDiscipline::class)->options('wis')->where('kind','relationship');
    expect($options)->toHaveCount(7)->and($options->where('active',true))->toHaveCount(7)->and($options->pluck('name_en')->all())->toContain('Grandfather','Grandmother','Aunt','Uncle','Brother','Sister','Other');
    expect(DB::table('student_support_discipline_options')->where('program','gep')->where('kind','relationship')->pluck('id')->all())->toBe([$custom]);
    $html=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline']))->render();
    expect($html)->toContain('name="guardian_relationship_id"','Grandfather','Grandmother','Aunt','Uncle');
});

it('saves the new referral meeting choices parent snapshots and configured guardian relationships',function(){
    Schema::table('tb_family_member',fn(Blueprint $t)=>$t->string('phone')->nullable());
    foreach(['mother'=>'Mother','father'=>'Father'] as $role=>$name){
        $id=DB::table('tb_family_member')->insertGetId(['full_name_en'=>$name.' English','relationship_type'=>$role,'phone'=>'012345678']);
        DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>$id,'relationship_type'=>$role]);
    }
    $relationship=DB::table('student_support_discipline_options')->insertGetId(['program'=>'wis','kind'=>'relationship','code'=>'REL-AUNT','name_en'=>'Aunt','name_kh'=>'Guardian Khmer label','active'=>true]);
    $service=app(App\Services\StudentReferralIntake::class);
    $base=referralIntakeData(['referral_context'=>'discipline','meeting_audience'=>'student','title'=>null,'intake_status'=>'in_progress','priority'=>null]);
    $student=$service->create(supportRequest($this->admin,$base),'wis',1);
    expect($student->referral_data['meeting_with'])->toBe(['student'])->and($student->title)->not->toBeEmpty()->not->toBe('Student support concern')
        ->and($student->priority)->toBe('normal')->and($student->status)->toBe('in_progress');
    $resolved=$service->create(supportRequest($this->admin,array_replace($base,['intake_status'=>'closed','closure_summary'=>'Meeting completed and concern resolved.'])),'wis',1);
    expect($resolved->status)->toBe('closed')->and($resolved->closure_summary)->toBe('Meeting completed and concern resolved.');
    foreach(['referred','open','monitoring'] as $status)expect(fn()=>$service->create(supportRequest($this->admin,array_replace($base,['intake_status'=>$status])),'wis',1))->toThrow(ValidationException::class);
    foreach(['parent','student_parent'] as $audience){
        $case=$service->create(supportRequest($this->admin,array_replace($base,['meeting_audience'=>$audience,'parent_selection'=>['mother','father']])),'wis',1);
        expect($case->referral_data['meeting_with'])->toBe($audience==='parent'?['mother','father']:['student','mother','father'])
            ->and($case->referral_data['parents']['mother']['name_en'])->toBe('Mother English')->and($case->referral_data['parents']['father']['phone'])->toBe('012345678');
    }
    foreach(['guardian','student_guardian'] as $audience){
        $case=$service->create(supportRequest($this->admin,array_replace($base,['meeting_audience'=>$audience,'guardian_name'=>'Guardian One','guardian_phone'=>'012345678','guardian_relationship_id'=>$relationship,'guardian_relationship'=>'Forged name'])),'wis',1);
        expect($case->referral_data['guardian'])->toMatchArray(['name'=>'Guardian One','relationship'=>'Aunt','relationship_id'=>$relationship])
            ->and($case->referral_data['meeting_with'])->toBe($audience==='guardian'?['guardian']:['student','guardian']);
    }
    foreach([
        ['meeting_audience'=>'parent','parent_selection'=>[]],
        ['meeting_audience'=>'parent','parent_selection'=>['guardian']],
        ['meeting_audience'=>'guardian','guardian_relationship_id'=>99999,'guardian_name'=>'Guardian One','guardian_phone'=>'012345678'],
        ['kind'=>'counselling'],
    ] as $invalid)expect(fn()=>$service->create(supportRequest($this->admin,array_replace($base,$invalid)),'wis',1))->toThrow(ValidationException::class);
    DB::table('student_support_discipline_options')->where('id',$relationship)->update(['active'=>false]);
    expect(fn()=>$service->create(supportRequest($this->admin,array_replace($base,['meeting_audience'=>'guardian','guardian_name'=>'Guardian One','guardian_phone'=>'012345678','guardian_relationship_id'=>$relationship])),'wis',1))->toThrow(ValidationException::class);
});

it('saves structured intake snapshots and sanitizes rich descriptions while keeping exported text plain',function(){
    $service=app(App\Services\StudentReferralIntake::class);
    $request=supportRequest($this->admin,referralIntakeData(['description_html'=>'<p style="text-align:center;color:#123456;font-size:18px" onclick="alert(1)">Observed concern</p><script>alert(2)</script><img src="https://example.com/tracker.png" onerror="alert(3)">','meeting_with'=>['guardian'],'guardian_name'=>'Guardian One','guardian_relationship'=>'Aunt','guardian_phone'=>'012345678']));
    $case=$service->create($request,'wis',1);
    expect($case->description)->toBe('Observed concern')->and($case->referral_data['description_html'])->toContain('text-align:center','color:#123456','font-size:18px')->not->toContain('onclick','script','tracker','onerror','alert')
        ->and($case->referral_data['guardian']['relationship'])->toBe('Aunt')->and($case->status)->toBe('referred');
    expect($this->supportController->show(supportRequest($this->admin),$case)->render())->toContain('Issue &amp; meeting details','Guardian One');
});

it('saves sanitized additional comment formatting and enforces its text limit',function(){
    $service=app(App\Services\StudentReferralIntake::class);
    $data=referralIntakeData(['additional_comment_html'=>'<p style="text-align:right;font-size:13.5pt;color:#123456" onclick="alert(1)"><b>Family follow-up</b></p><script>alert(2)</script><img src="https://example.com/tracker">']);
    $case=$service->create(supportRequest($this->admin,$data),'wis',1);
    expect($case->referral_data['additional_comment'])->toBe('Family follow-up')
        ->and($case->referral_data['additional_comment_html'])->toContain('text-align:right','font-size:13.5pt','color:#123456','<b>Family follow-up</b>')->not->toContain('onclick','script','tracker','alert');
    expect($this->supportController->show(supportRequest($this->admin),$case)->render())->toContain($case->referral_data['additional_comment_html']);
    expect(fn()=>$service->create(supportRequest($this->admin,array_replace($data,['additional_comment_html'=>'<p>'.str_repeat('a',4001).'</p>'])),'wis',1))->toThrow(ValidationException::class);
    $legacy=$service->create(supportRequest($this->admin,referralIntakeData(['additional_comment'=>'Plain legacy comment'])),'wis',1);
    expect($legacy->referral_data['additional_comment'])->toBe('Plain legacy comment');
});

it('preserves referral list styles and colored tables in both editors without unsafe markup',function(){
    $html='<ol style="list-style-type:upper-alpha"><li>First item</li><li>Second item</li></ol><ol style="list-style-type:lower-alpha"><li>Letter item</li></ol><ul style="list-style-type:disc"><li>Bullet item</li></ul><ol style="list-style-type:decimal"><li>Number item</li></ol>'
        .'<table style="width:100%;border-collapse:collapse;table-layout:fixed" onclick="alert(1)"><tbody><tr><td style="border:1px solid rgb(17, 34, 51);padding:8px;vertical-align:top;background-image:url(https://example.com/tracker)">Meeting</td><td style="border:1px solid #aabbcc">Follow-up</td></tr></tbody></table>';
    $case=app(App\Services\StudentReferralIntake::class)->create(supportRequest($this->admin,referralIntakeData(['description_html'=>$html,'additional_comment_html'=>$html])),'wis',1);
    foreach(['description_html','additional_comment_html'] as $key){
        expect($case->referral_data[$key])->toContain('list-style-type:upper-alpha','list-style-type:lower-alpha','list-style-type:decimal','list-style-type:disc','<table','<tbody>','<tr>','<td','border:1px solid rgb(17, 34, 51)','border:1px solid #aabbcc','padding:8px')->not->toContain('onclick','background-image','tracker','alert');
    }
    expect($case->description)->toContain("First item\nSecond item","Meeting\tFollow-up")
        ->and($case->referral_data['additional_comment'])->toBe($case->description);
    expect($this->supportController->show(supportRequest($this->admin),$case)->render())->toContain($case->referral_data['description_html'],$case->referral_data['additional_comment_html']);
});

it('uses the system font catalog in both referral editors and preserves those fonts when saving',function(){
    $fonts=App\Support\StudentReferralFonts::groups();
    expect($fonts['Khmer'])->toContain('Khmer OS Siemreap','Khmer OS Battambang','Khmer OS Muol Light','Noto Sans Khmer','Tacteing')
        ->and($fonts['English'])->toContain('Arial','Times New Roman','Georgia','Poppins','DejaVu Sans','DejaVu Serif','Maiandra GD','Old English Text MT');
    $html='';foreach(array_merge(...array_values($fonts)) as $font)$html.='<p style="font-family:'.$font.'">Font sample</p>';
    $html.='<p style="font-family:Unapproved Font">Other text</p>';
    $case=app(App\Services\StudentReferralIntake::class)->create(supportRequest($this->admin,referralIntakeData(['description_html'=>$html,'additional_comment_html'=>$html])),'wis',1);
    foreach(['description_html','additional_comment_html'] as $key){
        foreach(array_merge(...array_values($fonts)) as $font)expect($case->referral_data[$key])->toContain('font-family:'.$font.';');
        expect($case->referral_data[$key])->not->toContain('Unapproved Font');
    }
    $page=$this->supportController->show(supportRequest($this->admin),$case)->render();
    expect($page)->toContain('font-family:"Maiandra GD"','fonts/certificates/MaiandraGD.ttf','font-family:"Tacteing"','fonts/khmer/Tacteing.ttf');
});

it('preserves ribbon highlights justified paragraphs and safe multilevel list presets',function(){
    $html='<p style="text-align:justify"><span style="color:#c00000;background-color:rgb(255, 255, 0);background-image:url(https://example.com/tracker)">Highlighted meeting purpose</span></p>'
        .'<ol data-editor-outline="decimal-alpha" style="list-style-type:decimal"><li>First level<ol style="list-style-type:lower-alpha"><li>Second level</li></ol></li></ol>'
        .'<ul style="list-style-type:circle"><li>Hollow bullet</li></ul><ul style="list-style-type:square"><li>Square bullet</li></ul><ol data-editor-outline="unapproved"><li>Other list</li></ol>';
    $case=app(App\Services\StudentReferralIntake::class)->create(supportRequest($this->admin,referralIntakeData(['description_html'=>$html,'additional_comment_html'=>$html])),'wis',1);
    foreach(['description_html','additional_comment_html'] as $key)expect($case->referral_data[$key])->toContain('text-align:justify','color:#c00000','background-color:rgb(255, 255, 0)','data-editor-outline="decimal-alpha"','list-style-type:circle','list-style-type:square')->not->toContain('background-image','tracker','unapproved');
    expect($case->description)->toContain('Highlighted meeting purpose','First level','Second level');
});

it('rejects guardian details missing incompatible issues and unauthorized initial case statuses',function(){
    $service=app(App\Services\StudentReferralIntake::class);$options=app(App\Services\StudentDiscipline::class)->options('wis');
    expect(fn()=>$service->create(supportRequest($this->admin,referralIntakeData(['meeting_with'=>['guardian']])),'wis',1))->toThrow(ValidationException::class);
    expect(fn()=>$service->create(supportRequest($this->admin,referralIntakeData(['specific_ids'=>[$options->firstWhere('code','DEVICE_1')->id]])),'wis',1))->toThrow(ValidationException::class);
    $user=supportUser(['view','refer','referrals']);
    expect(fn()=>$service->create(supportRequest($user,referralIntakeData(['intake_status'=>'in_progress'])),'wis',1))->toThrow(HttpException::class);
    expect(StudentSupportCase::count())->toBe(0);
});

it('stores referral images below 40 KB privately and keeps consequence proposals unapplied',function(){
    Storage::fake('local');$service=app(App\Services\StudentReferralIntake::class);$options=app(App\Services\StudentDiscipline::class)->options('wis');$code=enabledDisciplineConsequence(true);
    $r=supportRequest($this->admin,referralIntakeData(['level_id'=>$options->firstWhere('code','LEVEL-1')->id,'consequence_id'=>$code->id,'description_html'=>'<p>Observed concern</p><img data-image-index="0" src="blob:local">']));
    expect(fn()=>$service->create($r,'wis',1))->toThrow(ValidationException::class);
    $r=supportRequest($this->admin,referralIntakeData(['level_id'=>$options->firstWhere('code','LEVEL-1')->id,'consequence_id'=>$code->id,'description_html'=>'<p>Observed concern</p><img data-image-index="0" src="blob:local">']));
    $r->files->set('editor_images',[\Illuminate\Http\UploadedFile::fake()->image('evidence.png',1000,800)]);
    $case=$service->create($r,'wis',1);$document=$case->documents()->firstOrFail();
    expect($document->mime)->toBe('image/webp')->and((int)$document->size)->toBeLessThan(40000)->and(Storage::disk('local')->exists($document->path))->toBeTrue()
        ->and($case->referral_data['consequence_status'])->toBe('proposed')->and($case->referral_data['description_html'])->toContain('/referral-images/'.$document->id)->not->toContain('blob:local');
    expect($this->supportController->referralImage(supportRequest($this->admin),$document))->toBeInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class);
    $viewer=supportUser(['view','discipline']);
    expect(fn()=>$this->supportController->referralImage(supportRequest($viewer),$document))->toThrow(HttpException::class);
    expect(App\Models\StudentSupportEncounter::count())->toBe(0);
    expect(fn()=>$service->create(supportRequest($this->admin,referralIntakeData(['intake_status'=>'closed','closure_summary'=>'Resolved','level_id'=>$options->firstWhere('code','LEVEL-1')->id,'consequence_id'=>$code->id])),'wis',1))->toThrow(ValidationException::class);
});

it('saves a resolved New Referral with a proposed consequence without applying it',function(){
    $service=app(App\Services\StudentReferralIntake::class);$code=enabledDisciplineConsequence();
    $level=app(App\Services\StudentDiscipline::class)->options('wis')->firstWhere('code','LEVEL-1');
    $data=referralIntakeData(['referral_context'=>'discipline','meeting_audience'=>'student','intake_status'=>'closed',
        'closure_summary'=>'Concern resolved during the student meeting.','level_id'=>$level->id,'consequence_id'=>$code->id]);
    $case=$service->create(supportRequest($this->admin,$data),'wis',1);
    expect($case->status)->toBe('closed')->and($case->closed_at)->not->toBeNull()
        ->and($case->closure_summary)->toBe($data['closure_summary'])
        ->and($case->referral_data['consequence']['id'])->toBe($code->id)
        ->and($case->referral_data['consequence_status'])->toBe('proposed')
        ->and(App\Models\StudentSupportEncounter::where('case_id',$case->id)->count())->toBe(0);
    $count=StudentSupportCase::count();
    expect(fn()=>$service->create(supportRequest($this->admin,array_replace($data,['closure_summary'=>''])),'wis',1))->toThrow(ValidationException::class);
    expect(StudentSupportCase::count())->toBe($count);
    $referrer=supportUser(['view','discipline','refer']);
    expect(fn()=>$service->create(supportRequest($referrer,$data),'wis',1))->toThrow(HttpException::class);
    expect(StudentSupportCase::count())->toBe($count);
});

it('returns campus-scoped appointment student details for ID English and Khmer searches without requiring referral permission',function(){
    $user=supportUser(['view','appointments','appointments-manage']);
    DB::table('tb_student')->where('id',1)->update(['full_name_en'=>'Appointment Student','full_name_kh'=>json_decode('"\u179f\u17b7\u179f\u17d2\u179f\u178f\u17c1\u179f"'),'photo_path'=>'students/appointment.webp']);
    foreach(['00123','Appointment',json_decode('"\u179f\u17b7\u179f\u17d2\u179f"')] as $term){
        $rows=$this->supportController->students(supportRequest($user,['campus_id'=>1,'q'=>$term]))->getData(true);
        $row=collect($rows)->firstWhere('id',1);
        expect($row)->not->toBeNull()->and($row['student']['student_name'])->toBe('Appointment Student')->and($row['student']['academic_label'])->not->toBeEmpty()
            ->and($row['student']['campus'])->not->toBeEmpty()->and($row['photo_url'])->toBe(asset('storage/students/appointment.webp'));
    }
    expect(fn()=>$this->supportController->students(supportRequest($user,['campus_id'=>2,'q'=>'Appointment'])))->toThrow(HttpException::class);
});

it('lists only accessible open cases for the selected appointment student and campus',function(){
    $visible=supportCase(['kind'=>'discipline']);
    supportCase(['kind'=>'discipline','student_key'=>2]);
    supportCase(['kind'=>'discipline','status'=>'closed']);
    supportCase(['kind'=>'discipline','campus_id'=>2]);
    supportCase(['kind'=>'counselling','assigned_to'=>1]);
    $user=supportUser(['view','appointments','appointments-manage','discipline']);
    $response=$this->supportController->appointmentCases(supportRequest($user,['campus_id'=>1,'enrollment_id'=>1]));
    $rows=$response->getData(true);
    expect(array_column($rows,'id'))->toBe([$visible->id])->and($rows[0]['number'])->toBe('#'.$visible->id)->and($rows[0]['label'])->toContain('#'.$visible->id,'Discipline')
        ->and($response->headers->get('Cache-Control'))->toContain('private','no-store');
    expect(fn()=>$this->supportController->appointmentCases(supportRequest($user,['campus_id'=>2,'enrollment_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->appointmentCases(supportRequest($user,['campus_id'=>1,'enrollment_id'=>2])))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $visible->update(['status'=>'closed']);
    expect($this->supportController->appointmentCases(supportRequest($user,['campus_id'=>1,'enrollment_id'=>1]))->getData(true))->toBe([]);
});

it('returns JSON booking confirmation for appointment SweetAlert and still rejects conflicting bookings',function(){
    $request=supportRequest($this->admin,supportBooking());$request->headers->set('Accept','application/json');
    $response=$this->supportController->createAppointment($request);
    expect($response)->toBeInstanceOf(\Illuminate\Http\JsonResponse::class)->and($response->getData(true)['message'])->toBe('Appointment booked.')
        ->and($response->getData(true)['redirect'])->toContain('section=appointments')->and(StudentSupportAppointment::count())->toBe(1);
    $duplicate=supportRequest($this->admin,supportBooking());$duplicate->headers->set('Accept','application/json');
    expect(fn()=>$this->supportController->createAppointment($duplicate))->toThrow(ValidationException::class);
    expect(StudentSupportAppointment::count())->toBe(1);
});

it('lets Central filter discipline cases across permitted campuses while keeping campus users scoped',function(){
    $first=supportCase(['kind'=>'discipline','campus_id'=>1,'title'=>'Campus one discipline']);
    $second=supportCase(['kind'=>'discipline','campus_id'=>2,'title'=>'Campus two discipline']);
    supportCase(['kind'=>'counselling']);supportCase(['kind'=>'discipline','program'=>'gep']);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>'all']));
    expect($view->getData()['records']->pluck('id')->all())->toBe([$second->id]);
    expect($view->render())->toContain('value="all" selected','All campuses','Campus two discipline');
    $single=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>1]));
    expect($single->getData()['records']->pluck('id')->all())->toBe([$first->id]);
    $user=supportUser(['view','discipline']);
    expect(fn()=>$this->supportController->index(supportRequest($user,['section'=>'discipline','campus_id'=>'all'])))->toThrow(HttpException::class);
    $normal=$this->supportController->index(supportRequest($user,['section'=>'discipline','campus_id'=>1]));
    expect($normal->getData()['records']->pluck('id')->all())->toBe([$first->id])->and($normal->render())->not->toContain('value="all"');
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'counselling','campus_id'=>'all'])))->toThrow(HttpException::class);
    DB::table('users')->insert(['id'=>3,'name'=>'Central limited reader','is_global'=>true,'status'=>true,'active_campus_id'=>1]);
    DB::table('access_roles')->insert(['id'=>3,'code'=>'limited-discipline','is_global'=>false,'status'=>true]);
    DB::table('access_user_roles')->insert(['user_id'=>3,'role_id'=>3,'campus_id'=>1]);
    foreach(['view','discipline'] as $action)DB::table('access_role_permissions')->insert(['role_id'=>3,'permission_id'=>DB::table('access_permissions')->where('code','student-discipline.'.$action)->value('id')]);
    foreach(['program-workspaces.view','program-workspaces.wis.view'] as $code)DB::table('access_role_permissions')->insert(['role_id'=>3,'permission_id'=>DB::table('access_permissions')->where('code',$code)->value('id')]);
    $limited=$this->supportController->index(supportRequest(User::find(3),['section'=>'discipline','campus_id'=>'all']));
    expect($limited->getData()['records']->pluck('id')->all())->toBe([$first->id]);
});

it('offers All Cases In Progress and Resolved discipline status filters including historical open statuses',function(){
    $ids=[];
    foreach(['referred','open','in_progress','monitoring','closed'] as $i=>$status)$ids[$status]=supportCase(['kind'=>'discipline','student_key'=>$i+1,'status'=>$status])->id;
    $base=['section'=>'discipline','campus_id'=>1];
    $all=$this->supportController->index(supportRequest($this->admin,$base));
    expect($all->getData()['records']->total())->toBe(5);
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$all->render());$xp=new DOMXPath($doc);
    $options=$xp->query('//select[@name="status"]/option');
    expect(array_map(fn($o)=>trim($o->textContent),iterator_to_array($options)))->toBe(['All Cases','In Progress','Resolved']);
    $progress=$this->supportController->index(supportRequest($this->admin,$base+['status'=>'in_progress']))->getData();
    expect($progress['records']->total())->toBe(4)->and($progress['records']->pluck('id')->all())->not->toContain($ids['closed']);
    $resolved=$this->supportController->index(supportRequest($this->admin,$base+['status'=>'closed']))->getData();
    expect($resolved['records']->pluck('id')->all())->toBe([$ids['closed']]);
    $legacy=$this->supportController->index(supportRequest($this->admin,$base+['status'=>'active']));
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$legacy->render());$xp=new DOMXPath($doc);
    expect($xp->evaluate('string(//select[@name="status"]/option[@selected]/@value)'))->toBe('in_progress');
});

it('shows the latest matching discipline case per student before pagination and retains complete history',function(){
    $ids=[];for($i=0;$i<7;$i++)$ids[]=supportCase(['kind'=>'discipline','student_key'=>1,'status'=>$i===6?'closed':'open'])->id;
    for($student=2;$student<=23;$student++)supportCase(['kind'=>'discipline','student_key'=>$student]);
    $base=['section'=>'discipline','campus_id'=>1];
    $first=$this->supportController->index(supportRequest($this->admin,$base))->getData();
    $second=$this->supportController->index(supportRequest($this->admin,$base+['page'=>2]))->getData();
    expect($first['records']->total())->toBe(23)->and($first['records']->count())->toBe(20)
        ->and($second['records']->count())->toBe(3);
    $all=$first['records']->getCollection()->merge($second['records']->getCollection());
    expect($all->pluck('student_key')->unique())->toHaveCount(23)
        ->and($all->firstWhere('student_key',1)->id)->toBe($ids[6])
        ->and($second['caseHistories'][1]->pluck('id')->all())->toEqualCanonicalizing($ids);
    $open=$this->supportController->index(supportRequest($this->admin,$base+['student_filter'=>1,'status'=>'active']))->getData();
    expect($open['records']->pluck('id')->all())->toBe([$ids[5]]);
    $specific=$this->supportController->index(supportRequest($this->admin,$base+['case_filter'=>$ids[0]]))->getData();
    expect($specific['records']->pluck('id')->all())->toBe([$ids[0]]);
});

it('filters discipline cases and student choices within the selected campus without exposing other cases',function(){
    $first=supportCase(['kind'=>'discipline','campus_id'=>1,'student_key'=>1,'title'=>'First concern']);
    $second=supportCase(['kind'=>'discipline','campus_id'=>1,'student_key'=>2,'student_code'=>'002','student_name'=>'Second Student','title'=>'Second concern']);
    $other=supportCase(['kind'=>'discipline','campus_id'=>2,'student_key'=>1]);supportCase(['kind'=>'counselling']);
    $base=['section'=>'discipline','campus_id'=>1];
    $view=$this->supportController->index(supportRequest($this->admin,$base+['case_filter'=>$first->id]));
    expect($view->getData()['records']->pluck('id')->all())->toBe([$first->id])
        ->and($view->getData()['caseChoices']->pluck('id')->all())->toEqualCanonicalizing([$first->id,$second->id])
        ->and($view->getData()['studentChoices']->pluck('student_key')->all())->toBe([1]);
    expect($view->render())->toContain('name="case_filter"','name="student_filter"');
    $student=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>'all','student_filter'=>1]));
    expect($student->getData()['records']->pluck('id')->all())->toBe([$other->id]);
    $mismatch=$this->supportController->index(supportRequest($this->admin,$base+['case_filter'=>$first->id,'student_filter'=>2]));
    expect($mismatch->getData()['records']->total())->toBe(0);
    $user=supportUser(['view','discipline']);
    $blocked=$this->supportController->index(supportRequest($user,$base+['case_filter'=>$other->id]));
    expect($blocked->getData()['records']->total())->toBe(0)->and($blocked->getData()['caseChoices']->pluck('id')->all())->not->toContain($other->id)
        ->and($blocked->getData()['studentChoices'])->toHaveCount(0);
});

it('cascades referral filters defaults to the active year and searches student names within the selection',function(){
    DB::table('tb_academic_year')->where('id',1)->update(['lifecycle_status'=>'pending']);
    DB::table('tb_academic_year')->where('id',2)->update(['lifecycle_status'=>'started']);
    $lookup=app(App\Services\StudentReferralLookup::class);
    $initial=$lookup->load(supportRequest($this->admin));
    expect($initial['selected']['academic_year_id'])->toBe(2);
    DB::table('tb_session')->insert([['id'=>1,'session_short_name'=>'III'],['id'=>2,'session_short_name'=>'M']]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>1,'session_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',3)->update(['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>2,'session_id'=>2]);
    DB::table('tb_student')->where('id',1)->update(['full_name_en'=>'Target Student','full_name_kh'=>'សិស្សគោលដៅ']);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>'1:1','group_filter'=>'session:1'];
    $data=$lookup->load(supportRequest($this->admin,$scope+['q'=>'គោលដៅ']));
    expect($data['students']->pluck('id')->all())->toBe([1])->and($data['groups']->pluck('id')->all())->toBe(['session:1']);
    expect($lookup->load(supportRequest($this->admin,$scope+['q'=>'Target']))['students']->pluck('id')->all())->toBe([1]);
    expect($data['grades']->pluck('label')->all())->toBe(['8A','9A']);
    $other=$lookup->load(supportRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>'2:1','q'=>'Target']));
    expect($other['students'])->toHaveCount(0)->and($other['groups']->pluck('id')->all())->toBe(['session:2']);
    DB::table('tb_class')->insert(['id'=>2,'class_name'=>'B']);
    DB::table('tb_student_enrollment')->where('id',3)->update(['grade_id'=>1,'class_id'=>2]);
    $classB=$lookup->load(supportRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>'1:2']));
    expect($classB['grades']->pluck('label')->all())->toBe(['9A','9B'])->and($classB['students']->pluck('id')->all())->toBe([3]);
    expect($lookup->load(supportRequest($this->admin,$scope))['students']->pluck('id')->all())->toBe([1]);
    $user=supportUser(['view','refer','referrals']);
    expect(fn()=>$lookup->load(supportRequest($user,['academic_year_id'=>1,'campus_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->createCase(supportRequest($this->admin,['campus_id'=>1,'academic_year_id'=>2,'enrollment_id'=>1,'kind'=>'discipline','category'=>'Attendance','title'=>'Referral','description'=>'Observed concern','priority'=>'normal','occurred_on'=>'2026-12-18'])))->toThrow(ValidationException::class);
});

it('registers granular permissions without granting staff access',function(){
    expect(DB::table('access_permissions')->where('module','student-discipline')->count())->toBe(count(SupportAccess::ACTIONS));
    expect(SupportAccess::campuses(User::find(2)))->toBe([]);
    $user=supportUser(['view','calendar']);
    expect(SupportAccess::campuses($user,'calendar'))->toBe([1])->and(SupportAccess::allows($user,'notes',1))->toBeFalse()->and(SupportAccess::allows($user,'calendar',2))->toBeFalse();
    $permissions=\App\Models\Permission::all();$visible=\App\Support\PermissionHierarchy::visibleIds($permissions);
    expect($visible->contains(DB::table('access_permissions')->where('code','student-discipline.notes')->value('id')))->toBeTrue();
});

it('books Cambodia local time in UTC and creates all recurring occurrences atomically',function(){
    $rows=$this->service->book(supportRequest($this->admin),supportBooking(['repeat_count'=>3]));
    expect($rows)->toHaveCount(3)->and($rows[0]->starts_at->format('Y-m-d H:i'))->toBe('2026-12-21 02:00')->and($rows[0]->student_code)->toBe('00123');
    expect($rows[0]->series_id)->not->toBeNull()->and($rows[1]->series_id)->toBe($rows[0]->series_id);
    expect(DB::table('student_support_events')->where('action','appointment.created')->count())->toBe(3);
});

it('rejects staff student room and buffer collisions while allowing a non-overlapping booking',function(){
    $r=supportRequest($this->admin);$this->service->book($r,supportBooking());
    expect(fn()=>$this->service->book($r,supportBooking(['starts_at'=>'2026-12-21T09:40','ends_at'=>'2026-12-21T10:10'])))->toThrow(ValidationException::class);
    $this->service->book($r,supportBooking(['starts_at'=>'2026-12-21T09:50','ends_at'=>'2026-12-21T10:20']));
    expect(StudentSupportAppointment::count())->toBe(2);
});

it('rolls back a recurring series when one occurrence conflicts',function(){
    $r=supportRequest($this->admin);$this->service->book($r,supportBooking(['starts_at'=>'2026-12-28T09:00','ends_at'=>'2026-12-28T09:30']));
    expect(fn()=>$this->service->book($r,supportBooking(['repeat_count'=>3])))->toThrow(ValidationException::class);
    expect(StudentSupportAppointment::count())->toBe(1)->and(DB::table('student_support_events')->count())->toBe(1);
});

it('validates campus hours personal availability and assigned staff permissions',function(){
    $r=supportRequest($this->admin);
    expect(fn()=>$this->service->book($r,supportBooking(['starts_at'=>'2026-12-20T09:00','ends_at'=>'2026-12-20T09:30'])))->toThrow(ValidationException::class);
    expect(fn()=>$this->service->book($r,supportBooking(['host_id'=>2])))->toThrow(ValidationException::class);
    DB::table('student_support_availability')->insert(['user_id'=>1,'data'=>json_encode(['days'=>[1,2,3,4,5],'opens'=>'10:00','closes'=>'16:00','unavailable_dates'=>[]])]);
    expect(fn()=>$this->service->book($r,supportBooking()))->toThrow(ValidationException::class);
    DB::table('student_support_availability')->where('user_id',1)->update(['data'=>json_encode(['days'=>[1,2,3,4,5],'opens'=>'07:00','closes'=>'16:00','unavailable_dates'=>['2026-12-21']])]);
    expect(fn()=>$this->service->book($r,supportBooking()))->toThrow(ValidationException::class);
});

it('books with availability weekdays saved as form strings and normalizes future availability saves',function(){
    $data=['days'=>['1','2','3','4','5','6'],'opens'=>'07:00','closes'=>'17:30','unavailable_dates'=>[]];
    DB::table('student_support_availability')->insert(['user_id'=>1,'data'=>json_encode($data)]);
    $meetings=$this->service->book(supportRequest($this->admin),supportBooking());
    expect($meetings)->toHaveCount(1);
    $this->supportController->availability(supportRequest($this->admin,$data));
    expect(json_decode(DB::table('student_support_availability')->where('user_id',1)->value('data'),true)['days'])->toBe([1,2,3,4,5,6]);
});

it('explains actual staff availability failures with the staff name date and permitted hours',function(){
    $request=supportRequest($this->admin);$name=$this->admin->name;
    $base=['days'=>['1','2','3','4','5'],'opens'=>'07:00','closes'=>'17:30','unavailable_dates'=>[]];
    foreach([
        ['change'=>['unavailable_dates'=>['2026-12-21']],'text'=>'marked Mon, 21 Dec 2026 as unavailable'],
        ['change'=>['days'=>['2','3']],'text'=>'weekly schedule'],
        ['change'=>['opens'=>'10:00'],'text'=>'10:00 to 17:30'],
    ] as $scenario){
        DB::table('student_support_availability')->updateOrInsert(['user_id'=>1],['data'=>json_encode(array_replace($base,$scenario['change']))]);
        try{$this->service->book($request,supportBooking());test()->fail('Unavailable staff must block booking.');}
        catch(ValidationException $e){expect(implode(' ', $e->errors()['starts_at']))->toContain($name,$scenario['text']);}
    }
    expect(StudentSupportAppointment::count())->toBe(0);
});

it('keeps counselling cases assigned and confidential notes separately authorized and encrypted',function(){
    $case=supportCase();$user=supportUser(['view','counselling','counselling-manage']);
    expect($this->service->canRead($user,$case))->toBeFalse();$case->update(['assigned_to'=>2]);
    expect($this->service->canRead($user,$case))->toBeTrue();
    $this->actingAs($user);
    $r=supportRequest($user,['type'=>'confidential','body'=>'Sensitive counselling note']);
    expect(fn()=>$this->supportController->note($r,$case))->toThrow(HttpException::class);
    $user=supportUser(['notes']);$this->supportController->note(supportRequest($user,['type'=>'confidential','body'=>'Sensitive counselling note']),$case);
    expect(DB::table('student_support_notes')->first()->body)->not->toContain('Sensitive counselling note');
    expect(StudentSupportNote::first()->body)->toBe('Sensitive counselling note');
    DB::table('access_user_permission_overrides')->where('user_id',2)->where('permission_id',DB::table('access_permissions')->where('code','student-discipline.notes')->value('id'))->delete();
    $html=$this->supportController->show(supportRequest(User::find(2)),$case)->render();
    expect($html)->not->toContain('Sensitive counselling note');
});

it('masks calendar identity and notes for campus calendar viewers',function(){
    $a=$this->service->book(supportRequest($this->admin),supportBooking(['title'=>'Private appointment']))[0];
    $user=supportUser(['view','calendar']);
    $r=supportRequest($user,['campus_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-31']);
    $data=$this->supportController->calendar($r)->getData(true);
    expect($data)->toHaveCount(1)->and($data[0])->toMatchArray(['title'=>'Student meeting','student'=>null,'id'=>null,'url'=>null]);
    expect(json_encode($data))->not->toContain('Existing school name','Private appointment','Parent One');
    expect(fn()=>$this->supportController->meeting(supportRequest($user),$a))->toThrow(HttpException::class);
});

it('enforces workspace and campus boundaries for case and booking mutations',function(){
    $case=supportCase(['program'=>'gep']);
    expect(fn()=>$this->supportController->show(supportRequest($this->admin,['program'=>'wis']),$case))->toThrow(HttpException::class);
    $user=supportUser(['view','appointments','appointments-manage']);
    expect(fn()=>$this->service->book(supportRequest($user),supportBooking(['campus_id'=>2,'enrollment_id'=>2,'host_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->calendar(supportRequest($user,['campus_id'=>2,'from'=>'2026-12-01','to'=>'2026-12-31'])))->toThrow(HttpException::class);
});

it('preserves version checks rescheduling history and releases cancelled bookings',function(){
    $r=supportRequest($this->admin);$a=$this->service->book($r,supportBooking())[0];
    $this->service->book($r,supportBooking(['version'=>1,'change_reason'=>'Parent requested another time','starts_at'=>'2026-12-21T10:00','ends_at'=>'2026-12-21T10:30']),$a);
    expect($a->fresh()->version)->toBe(2)->and(DB::table('student_support_events')->where('action','appointment.rescheduled')->count())->toBe(1);
    expect(fn()=>$this->service->book($r,supportBooking(['version'=>1,'change_reason'=>'Stale']),$a))->toThrow(HttpException::class);
    $this->supportController->meetingStatus(supportRequest($this->admin,['version'=>2,'status'=>'cancelled','change_reason'=>'Parent cancelled']),$a->fresh());
    expect($a->fresh()->status)->toBe('cancelled');
    $this->service->book($r,supportBooking(['starts_at'=>'2026-12-21T10:00','ends_at'=>'2026-12-21T10:30']));
    expect(StudentSupportAppointment::count())->toBe(2);
});

it('requires discipline approval before actions start and records approvals',function(){
    $case=supportCase(['kind'=>'discipline']);$this->supportController->action(supportRequest($this->admin,['title'=>'Restorative meeting','goal'=>'Agree and complete a restorative plan','owner_id'=>1,'due_on'=>'2026-12-25','type'=>'disciplinary']),$case);
    $a=StudentSupportAction::first();expect($a->status)->toBe('pending_approval');
    expect(fn()=>$this->supportController->updateAction(supportRequest($this->admin,['version'=>1,'status'=>'in_progress','progress'=>'Starting']),$a))->toThrow(HttpException::class);
    $this->supportController->updateAction(supportRequest($this->admin,['version'=>1,'status'=>'approved','progress'=>'Approved after review']),$a);
    expect($a->fresh()->approved_by)->toBe(1);
    $this->supportController->updateAction(supportRequest($this->admin,['version'=>2,'status'=>'completed','progress'=>'Completed meeting']),$a->fresh());
    expect($a->fresh()->status)->toBe('completed');
});

it('renders every module screen and case details without leaking notes into exports',function(){
    $case=supportCase();StudentSupportNote::create(['case_id'=>$case->id,'created_by'=>1,'type'=>'confidential','body'=>'Never export this private note']);
    foreach(array_keys(SupportAccess::SECTIONS) as $section){$html=$this->supportController->index(supportRequest($this->admin,['section'=>$section]))->render();expect($html)->toContain('Student Discipline &amp; Counselling');}
    $html=$this->supportController->show(supportRequest($this->admin),$case)->render();expect($html)->toContain('Never export this private note');
    $response=$this->supportController->export(supportRequest($this->admin,['from'=>'2026-12-01','to'=>'2026-12-31','format'=>'excel']));
    $file=tempnam(sys_get_temp_dir(),'support-test-');file_put_contents($file,$response->getContent());$zip=new ZipArchive;$zip->open($file);
    try{for($i=0;$i<$zip->numFiles;$i++){$xml=$zip->getFromIndex($i);$doc=new DOMDocument;expect($doc->loadXML($xml))->toBeTrue();expect($xml)->not->toContain('Never export this private note');}expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('00123');}finally{$zip->close();unlink($file);}
    $print=$this->supportController->printRecord(supportRequest($this->admin),'case',$case->id)->getContent();expect($print)->not->toContain('Never export this private note');
});

it('writes idempotent private staff reminders and ignores cancelled meetings',function(){
    $a=$this->service->book(supportRequest($this->admin),supportBooking())[0];
    $this->travelTo(\Carbon\Carbon::parse('2026-12-21 01:15:00','UTC'));
    $this->artisan('student-support:reminders')->assertSuccessful();$this->artisan('student-support:reminders')->assertSuccessful();
    expect(DB::table('student_support_reminders')->count())->toBe(1);
    $a->update(['status'=>'cancelled']);$this->artisan('student-support:reminders')->assertSuccessful();expect(DB::table('student_support_reminders')->count())->toBe(1);
});


it('supports GEP identities and prevents cross-workspace collisions for linked Western students',function(){
    Schema::create('tb_gep_student',function(Blueprint $t){$t->id();$t->integer('student_id')->nullable();$t->string('student_identifier')->nullable();$t->string('source')->nullable();$t->string('photo_path')->nullable();$t->json('profile')->nullable();});
    Schema::create('tb_gep_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');});
    Schema::create('tb_gep_term',function(Blueprint $t){$t->id();$t->string('term_name');});
    Schema::create('tb_gep_term_assignment',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->integer('term_id');});
    Schema::create('tb_gep_level',function(Blueprint $t){$t->id();$t->string('level_name');});
    Schema::create('tb_gep_class',function(Blueprint $t){$t->id();$t->string('class_name');});
    Schema::create('tb_gep_enrollment',function(Blueprint $t){$t->id();foreach(['gep_student_id','term_assignment_id','campus_id','level_id','class_id'] as $f)$t->integer($f);$t->string('enrollment_status');$t->softDeletes();});
    DB::table('tb_gep_student')->insert(['id'=>1,'student_id'=>1,'student_identifier'=>'G123','profile'=>json_encode(['full_name_en'=>'GEP Test Student'])]);
    DB::table('tb_gep_academic_year')->insert(['id'=>1,'academic_year'=>'2026']);DB::table('tb_gep_term')->insert(['id'=>1,'term_name'=>'Term 3']);
    DB::table('tb_gep_term_assignment')->insert(['id'=>1,'academic_year_id'=>1,'term_id'=>1]);DB::table('tb_gep_level')->insert(['id'=>1,'level_name'=>'Level 11A']);DB::table('tb_gep_class')->insert(['id'=>1,'class_name'=>'A']);
    DB::table('tb_gep_enrollment')->insert(['id'=>1,'gep_student_id'=>1,'term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'enrollment_status'=>'active']);
    expect($this->service->enrollment('gep',1,1))->toMatchArray(['student_code'=>'G123','student_name'=>'GEP Test Student','academic_label'=>'2026 / Term 3','class_label'=>'Level 11A A']);
    Schema::create('tb_gep_group',function(Blueprint $t){$t->id();$t->string('group_code');$t->string('session_name');});
    Schema::table('tb_gep_enrollment',fn(Blueprint $t)=>$t->integer('group_id')->nullable());
    DB::table('tb_gep_group')->insert(['id'=>1,'group_code'=>'III','session_name'=>'Evening']);DB::table('tb_gep_enrollment')->where('id',1)->update(['group_id'=>1]);
    $reportFilters=app(App\Services\StudentSupportStudentReport::class)->filters(supportRequest($this->admin,['academic_year_id'=>1,'report_grade'=>'1','report_student_id'=>1]),'gep',[1]);
    expect($reportFilters['students'])->toHaveCount(1)->and($reportFilters['selected'])->toMatchArray(['student_id'=>'G123','name_en'=>'GEP Test Student','academic_year'=>'2026','placement'=>'BCH - Level 11A - III']);
    $user=supportUser(['view','appointments','appointments-manage']);
    $id=DB::table('access_permissions')->where('code','program-workspaces.gep.view')->value('id');DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$id,'allowed'=>true]);
    $this->service->book(supportRequest($this->admin),supportBooking());
    $payload=supportBooking(['program'=>'gep','host_id'=>2,'room'=>'Student Affairs Office']);
    expect(fn()=>$this->service->book(supportRequest($user,['program'=>'gep']),$payload))->toThrow(ValidationException::class);
    $this->service->book(supportRequest($user,['program'=>'gep']),array_replace($payload,['starts_at'=>'2026-12-21T10:00','ends_at'=>'2026-12-21T10:30']));
    expect(StudentSupportAppointment::count())->toBe(2);
});

it('assigns referrals with history and protects other-campus and stale assignments',function(){
    $user=supportUser(['view','referrals','refer','assign','discipline','discipline-manage']);
    $this->supportController->createCase(supportRequest($user,['campus_id'=>1,'enrollment_id'=>1,'kind'=>'discipline','category'=>'Behaviour','title'=>'Classroom concern','description'=>'Observed classroom disruption','priority'=>'normal','occurred_on'=>'2026-12-18']));
    $case=StudentSupportCase::first();expect($case->status)->toBe('referred')->and($case->student_code)->toBe('00123');
    $this->supportController->assign(supportRequest($user,['assigned_to'=>2,'version'=>1,'reason'=>'Assigned to discipline officer']),$case);
    expect($case->fresh()->assigned_to)->toBe(2)->and($case->fresh()->status)->toBe('open');
    expect(fn()=>$this->supportController->assign(supportRequest($user,['assigned_to'=>2,'version'=>1,'reason'=>'Stale assignment']),$case))->toThrow(HttpException::class);
    $case->update(['campus_id'=>2]);
    expect(fn()=>$this->supportController->assign(supportRequest($user,['assigned_to'=>2,'version'=>2,'reason'=>'Other campus']),$case))->toThrow(HttpException::class);
    expect(DB::table('student_support_events')->count())->toBe(2);
});

it('stores documents privately and refuses direct downloads by unauthorized users',function(){
    $case=supportCase();
    $request=supportRequest($this->admin);$request->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('meeting.pdf',"%PDF-1.4\nTest document"));
    $this->supportController->upload($request,$case);
    $doc=\App\Models\StudentSupportDocument::first();Storage::disk('local')->assertExists($doc->path);expect($doc->path)->toStartWith('private/student-support/');
    $user=supportUser(['view','counselling','documents']);
    expect(fn()=>$this->supportController->download(supportRequest($user),$doc))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->viewDocument(supportRequest($user),$doc))->toThrow(HttpException::class);
    $case->update(['assigned_to'=>2]);expect($this->supportController->download(supportRequest($user),$doc))->toBeInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class);
    $preview=$this->supportController->viewDocument(supportRequest($user),$doc);
    expect($preview)->toBeInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class)
        ->and($preview->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($preview->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($preview->headers->get('Cache-Control'))->toContain('private','no-store')
        ->and($preview->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    expect(DB::table('student_support_events')->where('action','document.viewed')->where('case_id',$case->id)->count())->toBe(1);
    Storage::disk('local')->delete($doc->path);
    expect(fn()=>$this->supportController->viewDocument(supportRequest($user),$doc))->toThrow(HttpException::class);
});

it('prevents premature attendance and requires an outcome to complete a checked-in meeting',function(){
    $a=$this->service->book(supportRequest($this->admin),supportBooking())[0];
    expect(fn()=>$this->supportController->meetingStatus(supportRequest($this->admin,['version'=>1,'status'=>'checked_in']),$a))->toThrow(HttpException::class);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-21 02:01:00','UTC'));
    $this->supportController->meetingStatus(supportRequest($this->admin,['version'=>1,'status'=>'checked_in']),$a);
    expect(fn()=>$this->supportController->meetingStatus(supportRequest($this->admin,['version'=>2,'status'=>'completed']),$a->fresh()))->toThrow(ValidationException::class);
    $this->supportController->meetingStatus(supportRequest($this->admin,['version'=>2,'status'=>'completed','attendance'=>['Student','Parent'],'outcome'=>'Agreed a weekly check-in and attendance goal']),$a->fresh());
    expect($a->fresh()->status)->toBe('completed')->and($a->fresh()->attendance)->toBe(['Student','Parent']);
});

it('renders appointment records and produces a valid PDF report',function(){
    $a=$this->service->book(supportRequest($this->admin),supportBooking())[0];
    expect($this->supportController->meeting(supportRequest($this->admin),$a)->render())->toContain('Parent One','Reschedule / edit meeting');
    expect($this->supportController->printRecord(supportRequest($this->admin),'invitation',$a->id)->getContent())->toContain('Meeting Invitation','Parent One')->not->toContain('Agreed actions &amp; outcome');
    supportCase();$pdf=$this->supportController->export(supportRequest($this->admin,['from'=>'2026-12-01','to'=>'2026-12-31','format'=>'pdf']));
    expect($pdf->getContent())->toStartWith('%PDF-');
});

it('serves support routes in both authorized workspaces without switching the shared module to WIS',function(){
    Schema::create('tb_gep_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');});
    DB::table('tb_gep_academic_year')->insert(['id'=>1,'academic_year'=>'2026']);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $this->get('/student-discipline')->assertOk()->assertSee('Student Discipline &amp; Counselling',false);
    $this->withSession(['selected_program'=>'gep'])->get('/student-discipline?section=settings')->assertOk()->assertSee('GEP');
    expect(session('selected_program'))->toBe('gep');
});

it('generates realistic UI fixtures for desktop and mobile browser checks',function(){
    DB::table('access_positions')->insert(['id'=>1,'name'=>'Student Affairs']);
    DB::table('access_departments')->insert(['id'=>9,'name'=>'School Counselling']);
    DB::table('hrm_staff')->insert([
        ['id'=>1,'staff_code'=>'ST001','name_en'=>'SOK DARA','name_kh'=>json_decode('"\u179f\u17bb\u1781 \u178f\u17b6\u179a\u17b6"'),'gender'=>'Male','phone'=>'012345678','work_email'=>'dara@example.test','position_id'=>1,'department_id'=>9,'primary_campus_id'=>1],
        ['id'=>2,'staff_code'=>'ST002','name_en'=>'CHAN SOPHEA','name_kh'=>json_decode('"\u1785\u17b6\u1793\u17cb \u179f\u17bb\u1797\u17b6"'),'gender'=>'Female','phone'=>'098765432','work_email'=>'sophea@example.test','position_id'=>1,'department_id'=>9,'primary_campus_id'=>1],
    ]);
    $directory=storage_path('app/private/student-support-check');if(!is_dir($directory))mkdir($directory,0777,true);
    $case=supportCase(['kind'=>'discipline','title'=>'Positive behaviour support']);
    $consequence=enabledDisciplineConsequence();$level=app(\App\Services\StudentDiscipline::class)->options('wis')->firstWhere('code','LEVEL-1');
    app(\App\Services\StudentDiscipline::class)->record(supportRequest($this->admin,disciplineMeeting(['consequence_id'=>$consequence->id,'level_id'=>$level->id])),$case);
    $case->refresh();
    $this->service->book(supportRequest($this->admin),supportBooking());
    foreach(['dashboard','referrals','discipline','counselling','appointments','calendar','plans','reports','settings'] as $section){
        $html=$this->supportController->index(supportRequest($this->admin,['section'=>$section,'date'=>'2026-12-21']))->render();file_put_contents($directory.'/'.$section.'.html',$html);expect($html)->toContain('support-workspace');
    }
    file_put_contents($directory.'/case.html',$this->supportController->show(supportRequest($this->admin),$case)->render());
    $disciplineSummary=app(\App\Services\StudentDisciplineReport::class)->build(supportRequest($this->admin,['campus_id'=>1]));
    file_put_contents($directory.'/discipline-summary.xlsx',app(\App\Services\StudentDisciplineWorkbook::class)->create($disciplineSummary));
    $reportRows=$this->service->cases($this->admin,'wis')->with('assignee')->get();file_put_contents($directory.'/report.xlsx',app(\App\Services\StudentSupportWorkbook::class)->create($reportRows));
    file_put_contents($directory.'/meeting.html',$this->supportController->meeting(supportRequest($this->admin),StudentSupportAppointment::first())->render());
});


it('does not grant confidential support functions when the foundation seeder is refreshed',function(){
    Schema::table('access_roles',function(Blueprint $t){$t->string('name')->nullable();$t->boolean('is_system')->default(false);$t->timestamps();});
    $viewId=DB::table('access_permissions')->where('code','student-discipline.view')->value('id');
    DB::table('access_role_permissions')->insert(['role_id'=>2,'permission_id'=>$viewId]);
    (new \Database\Seeders\AccessFoundationSeeder)->run();
    $codes=DB::table('access_role_permissions')->join('access_permissions','access_permissions.id','=','permission_id')->where('role_id',2)->where('module','student-discipline')->pluck('code')->all();
    expect($codes)->toBe(['student-discipline.view']);
});


it('requires parent viewing permissions before granting support editing functions',function(){
    $user=supportUser(['view','appointments-manage']);
    expect(SupportAccess::allows($user,'appointments-manage',1))->toBeFalse();
    $ids=DB::table('access_permissions')->whereIn('code',['student-discipline.view','student-discipline.appointments-manage'])->pluck('id')->all();
    $normalized=\App\Support\PermissionHierarchy::normalizeIds($ids,\App\Models\Permission::all());
    expect($normalized)->toBe([DB::table('access_permissions')->where('code','student-discipline.view')->value('id')]);
    $user=supportUser(['appointments']);
    expect(SupportAccess::allows($user,'appointments-manage',1))->toBeTrue();
});


it('places student support sections in permission-scoped sidebar submenus',function(){
    $request=supportRequest($this->admin,['section'=>'calendar','campus_id'=>1]);
    $route=app('router')->getRoutes()->match($request);$request->setRouteResolver(fn()=>$route);
    $menu=view('layouts.partials.student-support-menu')->render();
    foreach(SupportAccess::SECTIONS as [$label])expect($menu)->toContain(e($label));
    expect(substr_count($menu,'class="dropdown-item'))->toBe(count(SupportAccess::SECTIONS)+2);
    expect($menu)->toContain('Help Guide','Help Center',route('help.show','discipline-guide'),route('help.index',['category'=>'student-support']));
    $dom=new DOMDocument;@$dom->loadHTML($menu);$xpath=new DOMXPath($dom);
    expect($xpath->query('//a[@aria-current="page"]')->length)->toBe(1)
        ->and(trim($xpath->query('//a[@aria-current="page"]')->item(0)->textContent))->toBe('Calendar');
    $page=$this->supportController->index($request)->render();expect($page)->not->toContain('<nav class="support-nav"');
    $user=supportUser(['view','calendar']);$this->actingAs($user);
    $request=supportRequest($user,['section'=>'calendar','campus_id'=>1]);$request->setRouteResolver(fn()=>$route);
    $menu=view('layouts.partials.student-support-menu')->render();
    expect($menu)->toContain('Overview','Calendar','Settings &amp; Availability')->not->toContain('Counselling Cases','Discipline Cases','Appointments &amp; Meetings','Reports &amp; Documents');
});

it('keeps the corresponding support submenu active when opening a case or meeting',function(){
    $case=supportCase(['kind'=>'counselling']);
    $request=g12Request($this->admin,[], '/student-discipline/cases/'.$case->id);$request->session()->put('selected_program','wis');
    $route=app('router')->getRoutes()->match($request);$route->setParameter('case',$case);$request->setRouteResolver(fn()=>$route);
    $menu=view('layouts.partials.student-support-menu')->render();
    $dom=new DOMDocument;@$dom->loadHTML($menu);$xpath=new DOMXPath($dom);
    expect(trim($xpath->query('//a[@aria-current="page"]')->item(0)->textContent))->toBe('Counselling Cases');
    $appointment=$this->service->book(supportRequest($this->admin),supportBooking())[0];
    $request=g12Request($this->admin,[], '/student-discipline/appointments/'.$appointment->id);
    $route=app('router')->getRoutes()->match($request);$route->setParameter('appointment',$appointment);$request->setRouteResolver(fn()=>$route);
    $menu=view('layouts.partials.student-support-menu')->render();
    $dom=new DOMDocument;@$dom->loadHTML($menu);$xpath=new DOMXPath($dom);
    expect(trim($xpath->query('//a[@aria-current="page"]')->item(0)->textContent))->toBe('Appointments & Meetings');
});


it('filters overview counts and cases by the selected enrollment academic year',function(){
    supportCase(['kind'=>'discipline']);supportCase(['kind'=>'discipline','enrollment_id'=>2,'student_key'=>2,'academic_label'=>'2025-2026']);
    DB::table('tb_student_enrollment')->where('id',2)->update(['academic_year_id'=>2]);
    $view=$this->supportController->index(supportRequest($this->admin,['academic_year_id'=>1]));
    expect($view->getData()['stats']['open'])->toBe(1)->and($view->getData()['records']->total())->toBe(1);
    expect($view->render())->toContain('name="academic_year_id"','All academic years','data-support-select');
    $all=$this->supportController->index(supportRequest($this->admin,['academic_year_id'=>'']));
    expect($all->getData()['stats']['open'])->toBe(2);
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['academic_year_id'=>999])))->toThrow(HttpException::class);
});


it('shows upcoming active meetings in date order within campus year and access filters',function(){
    $rows=$this->service->book(supportRequest($this->admin),supportBooking(['repeat_count'=>3]));
    $rows[1]->update(['status'=>'cancelled']);
    foreach([['starts_at'=>'2026-12-17 02:00:00','ends_at'=>'2026-12-17 02:30:00'],['campus_id'=>2],['enrollment_id'=>2]] as $changes){$copy=$rows[0]->replicate();$copy->fill($changes);$copy->save();}
    DB::table('tb_student_enrollment')->where('id',2)->update(['academic_year_id'=>2]);
    $view=$this->supportController->index(supportRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1]));
    expect($view->getData()['upcomingTotal'])->toBe(2)
        ->and($view->getData()['upcomingAppointments']->pluck('id')->all())->toBe([$rows[0]->id,$rows[2]->id])
        ->and($view->getData()['appointments']->total())->toBe(0);
    expect($view->render())->toContain('Upcoming appointments','Student meeting','09:00');
    $user=supportUser(['view','appointments']);
    expect($this->supportController->index(supportRequest($user))->getData()['upcomingTotal'])->toBe(0);
});


it('lists all active School Counselling staff sorted by campus position and name with matching totals',function(){
    DB::table('tb_school_info')->where('id',1)->update(['campus_name_en'=>'A Campus']);
    DB::table('tb_school_info')->where('id',2)->update(['campus_name_en'=>'B Campus']);
    DB::table('access_positions')->insert([['id'=>1,'name'=>'Student Affairs'],['id'=>2,'name'=>'Registrar'],['id'=>3,'name'=>'School Counsellor']]);
    DB::table('access_departments')->insert([['id'=>10,'name'=>'School Counselling'],['id'=>11,'name'=>' School Counselling Department '],['id'=>12,'name'=>'Discipline']]);
    foreach([
        ['id'=>1,'gender'=>'Male','position_id'=>1,'department_id'=>10,'primary_campus_id'=>1],
        ['id'=>2,'gender'=>'F','position_id'=>3,'department_id'=>10,'primary_campus_id'=>2],
        ['id'=>3,'gender'=>'Female','position_id'=>1,'department_id'=>12,'primary_campus_id'=>1],
        ['id'=>4,'gender'=>'M','position_id'=>1,'department_id'=>10,'primary_campus_id'=>1,'employment_status'=>'resigned'],
        ['id'=>5,'gender'=>'M','position_id'=>1,'department_id'=>10,'primary_campus_id'=>2],
        ['id'=>6,'gender'=>null,'position_id'=>2,'department_id'=>11,'primary_campus_id'=>1],
        ['id'=>7,'gender'=>'Female','position_id'=>1,'department_id'=>10,'primary_campus_id'=>1,'deleted_at'=>now()],
        ['id'=>8,'gender'=>'Female','position_id'=>1,'department_id'=>10,'primary_campus_id'=>1,'name_en'=>'Aaron Counsellor'],
    ] as $person)DB::table('hrm_staff')->insert(array_replace(['staff_code'=>'S'.$person['id'],'name_en'=>'Staff '.$person['id']],$person));
    DB::table('hrm_staff_campuses')->insert([['staff_id'=>1,'campus_id'=>1,'status'=>true],['staff_id'=>2,'campus_id'=>1,'status'=>true],['staff_id'=>5,'campus_id'=>1,'status'=>false]]);
    $view=$this->supportController->index(supportRequest($this->admin));
    expect($view->getData()['directory']->pluck('id')->all())->toBe([6,8,1,2,5])
        ->and($view->getData()['staffTotals'])->toBe(['total'=>5,'male'=>2,'female'=>2]);
    expect($view->getData()['staffByCampus']->all())->toBe(['A Campus'=>['total'=>3,'male'=>1,'female'=>1],'B Campus'=>['total'=>2,'male'=>1,'female'=>1]]);
    expect($view->render())->toContain('Discipline &amp; School Counselling Staff','Gender not recorded: 1','B Campus')->not->toContain('S7');
    $other=$this->supportController->index(supportRequest($this->admin,['campus_id'=>2]));
    expect($other->getData()['directory']->pluck('id')->all())->toBe([6,8,1,2,5]);
});


function disciplineMeeting(array $changes=[]): array
{
    $options=app(App\Services\StudentDiscipline::class)->options('wis');
    $category=$options->firstWhere('code','ACADEMIC');$issue=$options->firstWhere('code','ACADEMIC_1');
    return array_replace(['program'=>'wis','version'=>1,'met_on'=>'2026-12-18','incident_on'=>'2026-12-17','category_id'=>$category->id,'specific_ids'=>[$issue->id],
        'description'=>'Observed concern and agreed support.','parent_required'=>0,'parent_contacted'=>0,'parent_meeting'=>0],$changes);
}
function enabledDisciplineConsequence(bool $document=false): object
{
    DB::table('student_support_discipline_options')->where('program','wis')->where('code','DO-01')->update(['name_en'=>'School-approved response','description'=>'Official policy example for verification.','active'=>true,'requires_document'=>$document]);
    return DB::table('student_support_discipline_options')->where('program','wis')->where('code','DO-01')->first();
}

it('seeds seven disabled consequence codes and keeps school-wide policy editing Central and permission restricted',function(){
    $policy=app(App\Services\StudentDiscipline::class);$codes=$policy->options('wis')->where('kind','consequence');
    expect($codes->count())->toBe(7)->and($codes->where('active',true)->count())->toBe(0);
    $option=$codes->first();$data=['kind'=>'consequence','code'=>$option->code,'option_id'=>$option->id,'version'=>1,'name_en'=>$option->code,'active'=>1,'requires_approval'=>1,'requires_document'=>0,'sort_order'=>1];
    $policy->saveOption(supportRequest($this->admin,$data),'wis',1);
    expect($policy->option('wis',$option->id,'consequence')->name_en)->toBe($option->code);
    $data['version']=2;$data['name_en']='School-approved response';
    $policy->saveOption(supportRequest($this->admin,$data),'wis',1);
    expect($policy->option('wis',$option->id,'consequence')->name_en)->toBe('School-approved response');
    expect(fn()=>$policy->saveOption(supportRequest($this->admin,$data),'wis',1))->toThrow(HttpException::class);
    $user=supportUser(['view','settings','policy']);
    expect(fn()=>$policy->saveOption(supportRequest($user,array_replace($data,['version'=>2])),'wis',1))->toThrow(HttpException::class);
});

it('toggles discipline policy status with Central permission version checks and activation validation',function(){
    $service=app(App\Services\StudentDiscipline::class);$category=$service->options('wis')->firstWhere('code','ACADEMIC');
    $data=['option_id'=>$category->id,'version'=>1,'active'=>0];
    $user=supportUser(['view','settings','policy']);
    expect(fn()=>$service->setStatus(supportRequest($user,$data),'wis',1))->toThrow(HttpException::class);
    $result=$service->setStatus(supportRequest($this->admin,$data),'wis',1);
    expect($result->active)->toBeFalse()->and($result->version)->toBe(2);
    expect(fn()=>$service->setStatus(supportRequest($this->admin,$data),'wis',1))->toThrow(HttpException::class);
    expect(fn()=>$service->setStatus(supportRequest($this->admin,$data),'gep',1))->toThrow(HttpException::class);
    $result=$service->setStatus(supportRequest($this->admin,array_replace($data,['version'=>2,'active'=>1])),'wis',1);
    expect($result->active)->toBeTrue()->and($result->version)->toBe(3);
    $code=$service->options('wis')->firstWhere('code','DO-01');
    $enabled=$service->setStatus(supportRequest($this->admin,['option_id'=>$code->id,'version'=>1,'active'=>1]),'wis',1);
    expect($enabled->active)->toBeTrue()->and(DB::table('student_support_discipline_options')->where('id',$code->id)->value('description'))->toBeNull();
    expect(DB::table('student_support_events')->where('action','policy.status-changed')->count())->toBe(3);
});

it('records multiple meetings on one case and counts cases students and applied consequences independently',function(){
    $case=supportCase(['kind'=>'discipline','student_gender'=>'Male']);$service=app(App\Services\StudentDiscipline::class);$code=enabledDisciplineConsequence();
    $level=$service->options('wis')->firstWhere('code','LEVEL-1');
    $row=$service->record(supportRequest($this->admin,disciplineMeeting(['consequence_id'=>$code->id,'level_id'=>$level->id])),$case);
    expect($row->status)->toBe('pending');
    $service->record(supportRequest($this->admin,disciplineMeeting(['version'=>2])),$case);
    $report=app(App\Services\StudentDisciplineReport::class);
    $scope=['from'=>'2026-12-01','to'=>'2026-12-18','campus_id'=>1];
    $before=$report->build(supportRequest($this->admin,$scope));
    expect($before['totals'])->toMatchArray(['cases'=>1,'students'=>1,'male'=>1])->and($before['rows']->first()['consequences']['DO-01'])->toBe(0);
    expect(fn()=>$service->decision(supportRequest($this->admin,['version'=>1,'action'=>'apply','applied_on'=>'2026-12-18','reason'=>'Applied']),$row))->toThrow(HttpException::class);
    $approver=supportUser(['view','discipline','approve']);
    $service->decision(supportRequest($approver,['version'=>1,'action'=>'approve','reason'=>'Reviewed school policy']),$row);
    expect($row->fresh()->status)->toBe('approved');
    $service->decision(supportRequest($this->admin,['version'=>2,'action'=>'apply','applied_on'=>'2026-12-18','reason'=>'Completed']),$row);
    $after=$report->build(supportRequest($this->admin,$scope));
    expect($after['rows']->first()['consequences']['DO-01'])->toBe(1)->and($after['totals']['cases'])->toBe(1);
    $service->decision(supportRequest($this->admin,['version'=>3,'action'=>'cancel','reason'=>'Correction required']),$row);
    expect($report->build(supportRequest($this->admin,$scope))['rows']->first()['consequences']['DO-01'])->toBe(0);
});

it('preserves decision policy snapshots when Central edits the current policy',function(){
    $case=supportCase(['kind'=>'discipline']);$code=enabledDisciplineConsequence();$service=app(App\Services\StudentDiscipline::class);$level=$service->options('wis')->firstWhere('code','LEVEL-1');
    $row=$service->record(supportRequest($this->admin,disciplineMeeting(['consequence_id'=>$code->id,'level_id'=>$level->id])),$case);
    DB::table('student_support_discipline_options')->where('id',$code->id)->update(['name_en'=>'Changed policy name','requires_document'=>true,'active'=>false]);
    expect($row->fresh()->data['consequence']['name_en'])->toBe('School-approved response')->and($row->fresh()->data['consequence']['requires_document'])->toBe(0);
});

it('rejects unrelated issues inactive codes invalid levels and counselling consequences',function(string $invalid){
    $case=supportCase(['kind'=>$invalid==='counselling'?'counselling':'discipline']);$service=app(App\Services\StudentDiscipline::class);$options=$service->options('wis');$code=enabledDisciplineConsequence();$level=$options->firstWhere('code','LEVEL-1');
    $changes=['consequence_id'=>$code->id,'level_id'=>$level->id];
    if($invalid==='issue')$changes['specific_ids']=[$options->firstWhere('code','DEVICE_1')->id];
    if($invalid==='inactive')DB::table('student_support_discipline_options')->where('id',$code->id)->update(['active'=>false]);
    if($invalid==='level')DB::table('student_support_discipline_options')->where('id',$code->id)->update(['level_ids'=>json_encode([$options->firstWhere('code','LEVEL-2')->id])]);
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting($changes)),$case))->toThrow(HttpException::class);
    expect(App\Models\StudentSupportEncounter::count())->toBe(0);
})->with(['issue','inactive','level','counselling']);

it('validates parent contact and excludes referrals to staff who cannot access the counselling case',function(){
    $case=supportCase();$service=app(App\Services\StudentDiscipline::class);
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting(['parent_contacted'=>1])),$case))->toThrow(ValidationException::class);
    $role=$service->options('wis')->firstWhere('code','COUNSELLOR');
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting(['referral_role_id'=>$role->id,'referral_user_id'=>2,'referral_reason'=>'Needs support'])),$case))->toThrow(HttpException::class);
    expect(App\Models\StudentSupportEncounter::count())->toBe(0);
});

it('requires supporting documents before applying a consequence and rejects stale and closed case writes',function(){
    $case=supportCase(['kind'=>'discipline']);$service=app(App\Services\StudentDiscipline::class);$code=enabledDisciplineConsequence(true);$level=$service->options('wis')->firstWhere('code','LEVEL-1');
    $row=$service->record(supportRequest($this->admin,disciplineMeeting(['consequence_id'=>$code->id,'level_id'=>$level->id])),$case);
    $service->decision(supportRequest($this->admin,['version'=>1,'action'=>'approve','reason'=>'Approved']),$row);
    expect(fn()=>$service->decision(supportRequest($this->admin,['version'=>2,'action'=>'apply','reason'=>'Apply','applied_on'=>'2026-12-18']),$row))->toThrow(HttpException::class);
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting()),$case))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->updateCase(supportRequest($this->admin,['version'=>2,'status'=>'closed','closure_summary'=>'Complete','reason'=>'Close']),$case))->toThrow(HttpException::class);
    $case->update(['status'=>'closed']);
    expect(fn()=>$service->record(supportRequest($this->admin,disciplineMeeting(['version'=>2])),$case))->toThrow(HttpException::class);
});

it('keeps discipline reports campus and year scoped and exports numeric totals as Excel formulas',function(){
    $case=supportCase(['kind'=>'discipline','student_gender'=>'Female']);$service=app(App\Services\StudentDiscipline::class);
    $service->record(supportRequest($this->admin,disciplineMeeting()),$case);
    $other=supportCase(['kind'=>'discipline','campus_id'=>2,'student_key'=>2,'student_gender'=>'Male']);$service->record(supportRequest($this->admin,disciplineMeeting()),$other);
    $report=app(App\Services\StudentDisciplineReport::class)->build(supportRequest($this->admin,['campus_id'=>1,'academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18']));
    expect($report['totals'])->toMatchArray(['cases'=>1,'students'=>1,'female'=>1,'male'=>0]);
    $bytes=app(App\Services\StudentDisciplineWorkbook::class)->create($report);$file=tempnam(sys_get_temp_dir(),'discipline-check');file_put_contents($file,$bytes);
    try{$zip=new ZipArchive;$zip->open($file);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');expect($sheet)->toContain('<f>SUM(C9:D9)+0</f>','<f>SUM(B9:B9)</f>','DO-07')->not->toContain('Private support');$zip->close();}finally{unlink($file);}
    $user=supportUser(['view','reports']);
    expect(fn()=>app(App\Services\StudentDisciplineReport::class)->build(supportRequest($user,['campus_id'=>2])))->toThrow(HttpException::class);
});

it('shows only selected saved meeting contacts in Case Overview and printed case summaries',function(array $roles){
    $intake=['meeting_with'=>$roles,'parents'=>[
        'mother'=>['name_en'=>'Mother Saved','name_kh'=>'ម្តាយ','phone'=>'012111111'],
        'father'=>['name_en'=>'Father Saved','phone'=>'012222222']],
        'guardian'=>['name'=>'Guardian Saved','phone'=>'012333333','relationship'=>'Aunt']];
    $case=supportCase(['kind'=>'discipline','referral_data'=>$intake]);
    $overview=$this->supportController->show(supportRequest($this->admin),$case)->render();
    $print=$this->supportController->printRecord(supportRequest($this->admin),'case',$case->id)->getContent();
    foreach(['mother'=>['Mother Saved','012111111'],'father'=>['Father Saved','012222222'],'guardian'=>['Guardian Saved','012333333']] as $role=>$values){
        foreach([$overview,$print] as $html){
            if(in_array($role,$roles,true))expect($html)->toContain(...$values);
            else expect($html)->not->toContain(...$values);
        }
    }
    if(in_array('mother',$roles,true))expect($print)->toContain('ម្តាយ');
    // Older snapshots must not borrow a different person's details.
    expect(view('student-support.meeting-contacts',['intake'=>['meeting_with'=>['mother']]])->render())->toContain('Mother','Not recorded');
})->with([
    'parent'=>[['mother','father']], 'student and parent'=>[['student','mother']],
    'guardian'=>[['guardian']], 'student and guardian'=>[['student','guardian']], 'student only'=>[['student']],
]);

it('prints the A4 discipline case overview with Logo 1 and student enrollment details',function(){
    Storage::fake('public');
    $logoImage=\Illuminate\Http\UploadedFile::fake()->image('logo.png',250,90);
    $studentImage=\Illuminate\Http\UploadedFile::fake()->image('photo.jpg',120,160);
    Storage::disk('public')->put('school_logo/report-logo-1.png',file_get_contents($logoImage->getPathname()));
    Storage::disk('public')->put('students/print-photo.jpg',file_get_contents($studentImage->getPathname()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'school_logo/report-logo-1.png']);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    DB::table('tb_school_info')->where('id',1)->update(['campus_name_en'=>'STD']);
    $case=supportCase(['kind'=>'discipline','class_label'=>'11 A','student_name'=>'SOK SOPHEA','student_name_kh'=>'សុខ សុភា','student_photo'=>'students/print-photo.jpg','referral_data'=>['issues'=>[['name_en'=>'Classroom disruption']],'additional_comment'=>'Discuss the concern with the family.']]);
    $response=$this->supportController->printRecord(supportRequest($this->admin),'case',$case->id);$html=$response->getContent();
    expect($html)->toContain('Case Summary','(Case #: '.$case->id.')','School Logo 1','school_logo/report-logo-1.png','Student Information','SOK SOPHEA','សុខ សុភា','students/print-photo.jpg','Academic Year','2026-2027','STD - 11A - III','Additional Comment','Discuss the concern with the family.','size:A4 portrait','Print | Save as PDF')
        ->and($response->headers->get('Cache-Control'))->toContain('private','no-store');
    $reader=supportUser(['view','discipline']);
    $case->update(['referral_data'=>array_replace($case->referral_data,['meeting_with'=>['student','guardian'],'guardian'=>['name'=>'Print Guardian','relationship'=>'Aunt','phone'=>'012345678']])]);
    $pdfView=$this->supportController->printRecord(supportRequest($this->admin),'case',$case->id)->getOriginalContent();
    $pdfHtml=view('student-support.case-summary-pdf',$pdfView->getData()+['pdfImage'=>fn($path)=>null])->render();
    expect($pdfHtml)->toContain('Print Guardian','012345678','Guardian','Meeting with','support-meeting-contact','Confidential document','case-confidential-stamp','border-radius:15px','color:#c62828');
    expect($html)->toContain('Confidential document','case-confidential-stamp','border-radius:15px','color:#c62828');
    expect(fn()=>$this->supportController->printRecord(supportRequest($reader),'case',$case->id))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->printRecord(supportRequest($reader,['format'=>'pdf']),'case',$case->id))->toThrow(HttpException::class);
    $pdf=$this->supportController->printRecord(supportRequest($this->admin,['format'=>'pdf']),'case',$case->id);
    expect($pdf->getContent())->toStartWith('%PDF-')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->headers->get('Content-Disposition'))->toContain('attachment;','Case-Summary-'.$case->id.'.pdf');
    expect($this->supportController->printRecord(supportRequest($this->admin),'case',supportCase()->id)->getContent())->not->toContain('class="student-card"');
    if(getenv('DISCIPLINE_PRINT_QA')){
        file_put_contents(storage_path('app/private/wmi-seat-check/case-summary-download.pdf'),$pdf->getContent());
        file_put_contents(storage_path('app/private/wmi-seat-check/case-overview-print.html'),$html);
        $case->description=str_repeat("The student concern was reviewed with the teacher. Follow-up observations and agreed actions should be recorded clearly.\n\n",45);
        $case->save();
        file_put_contents(storage_path('app/private/wmi-seat-check/case-overview-print-long.html'),$this->supportController->printRecord(supportRequest($this->admin),'case',$case->id)->getContent());
        file_put_contents(storage_path('app/private/wmi-seat-check/case-summary-download-long.pdf'),$this->supportController->printRecord(supportRequest($this->admin,['format'=>'pdf']),'case',$case->id)->getContent());
    }
});

it('renders discipline print and PDF summaries and enforces separate output permissions',function(){
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$report=app(App\Services\StudentDisciplineReport::class);
    $scope=['campus_id'=>1,'academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18'];
    $print=$controller->report(supportRequest($this->admin,$scope+['format'=>'print']),$report);
    expect($print->getContent())->toContain('Campus Summary','DO-07','2026-2027')->not->toContain('Private support');
    $pdf=$controller->report(supportRequest($this->admin,$scope+['format'=>'pdf']),$report);
    expect($pdf->getContent())->toStartWith('%PDF-');
    file_put_contents(storage_path('app/private/student-support-check/discipline-summary.pdf'),$pdf->getContent());
    $user=supportUser(['view','reports']);
    foreach(['print','pdf','excel'] as $format)expect(fn()=>$controller->report(supportRequest($user,$scope+['format'=>$format]),$report))->toThrow(HttpException::class);
});

it('can safely resume the discipline migration without replacing configured options',function(){
    $id=DB::table('student_support_discipline_options')->where('program','wis')->where('code','ACADEMIC')->value('id');
    DB::table('student_support_discipline_options')->where('id',$id)->update(['name_en'=>'School academic policy']);
    $count=DB::table('student_support_discipline_options')->count();
    (require database_path('migrations/2026_12_21_000002_add_student_discipline_workflow.php'))->up();
    (require database_path('migrations/2026_12_24_000001_add_discipline_level_consequences.php'))->up();
    (require database_path('migrations/2026_12_30_000001_add_khmer_discipline_issue_descriptions.php'))->up();
    expect(DB::table('student_support_discipline_options')->count())->toBe($count)
        ->and(DB::table('student_support_discipline_options')->where('id',$id)->value('name_en'))->toBe('School academic policy');
});

it('defaults discipline cases to the active academic year while preserving explicit year choices',function(){
    DB::table('tb_academic_year')->where('id',1)->update(['lifecycle_status'=>'pending']);
    DB::table('tb_academic_year')->where('id',2)->update(['lifecycle_status'=>'started']);
    $case=supportCase(['kind'=>'discipline']);
    $defaultRequest=supportRequest($this->admin,['section'=>'discipline','campus_id'=>1]);
    $default=$this->supportController->index($defaultRequest)->getData();
    expect($defaultRequest->integer('academic_year_id'))->toBe(2)
        ->and($default['records']->total())->toBe(0)
        ->and($default['caseChoices'])->toHaveCount(0);
    $chosen=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>1,'academic_year_id'=>1]))->getData();
    expect($chosen['records']->pluck('id')->all())->toBe([$case->id]);
    $allRequest=supportRequest($this->admin,['section'=>'discipline','campus_id'=>1,'academic_year_id'=>'']);
    $all=$this->supportController->index($allRequest)->getData();
    expect($allRequest->input('academic_year_id'))->toBe('')->and($all['records']->total())->toBe(1);
});

it('returns saved settings messages for SweetAlert requests and persists availability and campus settings',function(){
    $hours=['days'=>[1,2,3,4,5],'opens'=>'07:00','closes'=>'17:30'];
    $request=supportRequest($this->admin,$hours+['campus_id'=>1]);$request->headers->set('Accept','application/json');
    $response=$this->supportController->availability($request);
    expect($response->getStatusCode())->toBe(200)->and($response->getData(true)['message'])->toBe('Your availability saved.');
    expect(DB::table('student_support_availability')->where('user_id',$this->admin->id)->exists())->toBeTrue();
    $request=supportRequest($this->admin,$hours+['campus_id'=>1,'rooms'=>['Counselling Room'],'categories'=>['Academic'],'buffer'=>10,'invitation_template'=>'Please attend the meeting.']);$request->headers->set('Accept','application/json');
    $response=$this->supportController->settings($request);
    expect($response->getData(true)['message'])->toBe('Campus settings saved.');
    expect(json_decode(DB::table('student_support_settings')->where('campus_id',1)->where('program','wis')->value('data'),true)['buffer'])->toBe(10);
});

it('defaults Overview to the active year and Central all campuses while keeping campus users scoped',function(){
    DB::table('tb_academic_year')->where('id',2)->update(['lifecycle_status'=>'ended']);
    DB::table('tb_student_enrollment')->where('id',2)->update(['academic_year_id'=>2]);
    $one=supportCase(['kind'=>'discipline','campus_id'=>1]);
    $two=supportCase(['kind'=>'discipline','campus_id'=>2]);
    supportCase(['kind'=>'discipline','campus_id'=>1,'enrollment_id'=>2]);
    $meeting=$this->service->book(supportRequest($this->admin),supportBooking())[0];
    $other=$meeting->replicate();$other->campus_id=2;$other->save();
    $request=supportRequest($this->admin,['section'=>'dashboard']);
    $view=$this->supportController->index($request);$data=$view->getData();
    expect($request->integer('academic_year_id'))->toBe(1)->and($data['allCampuses'])->toBeTrue()
        ->and($data['stats']['open'])->toBe(2)->and($data['upcomingTotal'])->toBe(2)
        ->and($view->render())->toContain('value="all" selected');
    $single=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','campus_id'=>2]))->getData();
    expect($single['allCampuses'])->toBeFalse()->and($single['records']->pluck('id')->all())->toBe([$two->id])->and($single['upcomingTotal'])->toBe(1);
    $allYears=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>'']))->getData();
    expect($allYears['stats']['open'])->toBe(3);
    $user=supportUser(['view','discipline','appointments']);
    $campus=$this->supportController->index(supportRequest($user,['section'=>'dashboard']));
    expect($campus->getData()['campus'])->toBe(1)->and($campus->getData()['allCampuses'])->toBeFalse()
        ->and($campus->getData()['records']->pluck('id')->all())->toBe([$one->id])->and($campus->render())->not->toContain('value="all"');
    expect(fn()=>$this->supportController->index(supportRequest($user,['section'=>'dashboard','campus_id'=>'all'])))->toThrow(HttpException::class);
});

it('simplifies discipline case tabs while keeping counselling management and workflow tabs',function(){
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    $discipline=supportCase(['kind'=>'discipline','class_label'=>'6 A','student_name_kh'=>'Student Khmer name','student_photo'=>'students/identity.webp','referral_data'=>['category'=>['name_en'=>'Behaviour'],'issues'=>[['name_en'=>'Classroom disruption']]]]);
    $document=$discipline->documents()->create(['created_by'=>1,'name'=>'Discipline evidence.pdf','path'=>'private/student-support/example.pdf','mime'=>'application/pdf','size'=>204800]);
    $html=$this->supportController->show(supportRequest($this->admin),$discipline)->render();
    expect($html)->toContain('Student Information','Student Khmer name','Existing school name','students/identity.webp','2026-2027 | BCH | G6A-III','<dt>Issue</dt>','Classroom disruption','Case #'.$discipline->id);
    expect($html)->toContain(route('student-discipline.documents.view',$document),route('student-discipline.documents.download',$document),'ti-eye','sd-document-action','View Discipline evidence.pdf','Download Discipline evidence.pdf');
    expect($html)->toContain('sd-case-tabs-shell','data-case-tab="overview"','data-case-tab="documents"','data-case-tab="history"','role="tablist"','aria-controls="casePanel-overview"')
        ->not->toContain('Manage case','data-case-tab="meetings"','data-case-tab="notes"','data-case-tab="actions"','data-case-panel="meetings"','data-case-panel="notes"','data-case-panel="actions"');
    $counselling=supportCase(['kind'=>'counselling']);
    $counsellingHtml=$this->supportController->show(supportRequest($this->admin),$counselling)->render();
    expect($counsellingHtml)->toContain('Manage case','data-case-tab="meetings"','data-case-tab="notes"','data-case-tab="actions"','data-case-panel="meetings"','data-case-panel="notes"','data-case-panel="actions"')
        ->not->toContain('class="sd-case-tabs-shell"');
    $reader=supportUser(['view','discipline']);
    expect($this->supportController->show(supportRequest($reader),$discipline)->render())->not->toContain('data-case-tab="history"');
    if(getenv('DISCIPLINE_CASE_TABS_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/discipline-case-tabs.html'),$html);
});

it('uploads a batch of case documents and rejects invalid batches before saving files',function(){
    $case=supportCase(['kind'=>'discipline']);
    $pdf=fn($name)=>\Illuminate\Http\UploadedFile::fake()->createWithContent($name,"%PDF-1.4\nTest document");
    $request=supportRequest($this->admin);$request->files->set('files',[$pdf('first.pdf'),$pdf('second.pdf')]);
    $response=$this->supportController->upload($request,$case);
    expect($response->getSession()->get('success'))->toBe('2 private documents uploaded.')
        ->and($case->documents()->count())->toBe(2)->and(DB::table('student_support_events')->where('action','document.uploaded')->count())->toBe(2);
    foreach($case->documents as $document)Storage::disk('local')->assertExists($document->path);
    $bad=supportRequest($this->admin);$bad->files->set('files',[$pdf('third.pdf'),\Illuminate\Http\UploadedFile::fake()->createWithContent('unsafe.php','<?php echo 1;')]);
    expect(fn()=>$this->supportController->upload($bad,$case))->toThrow(ValidationException::class);
    $tooMany=supportRequest($this->admin);$tooMany->files->set('files',array_map(fn($i)=>$pdf("file-$i.pdf"),range(1,11)));
    expect(fn()=>$this->supportController->upload($tooMany,$case))->toThrow(ValidationException::class);
    expect($case->documents()->count())->toBe(2)->and(Storage::disk('local')->allFiles('private/student-support/'.$case->id))->toHaveCount(2);
    expect(fn()=>$this->supportController->upload(supportRequest($this->admin),$case))->toThrow(ValidationException::class);
    $reader=supportUser(['view','discipline','documents']);$denied=supportRequest($reader);$denied->files->set('files',[$pdf('denied.pdf')]);
    expect(fn()=>$this->supportController->upload($denied,$case))->toThrow(HttpException::class);
});

it('renders discipline case student details photo and separate case columns',function(){
    $case=supportCase(['kind'=>'discipline','student_name_kh'=>'Khmer student name','student_photo'=>'students/case-photo.webp']);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>1]));
    $html=$view->render();
    expect($html)->toContain('Student Information','Assigned To','students/case-photo.webp','Khmer student name','data-label="Case"','data-label="Concern"','sd-number-badge');
    expect($view->getData()['casePlacements']->has($case->enrollment_id))->toBeTrue();
});

it('expands authorized student discipline history across years and prepares a student referral',function(){
    DB::table('student_support_discipline_options')->insert(['program'=>'wis','kind'=>'relationship','code'=>'REL-AUNT','name_en'=>'Aunt','active'=>true]);
    $current=supportCase(['kind'=>'discipline','title'=>'Current concern','description'=>'Issue description example','referral_data'=>['additional_comment'=>'Additional comment example']]);
    $past=supportCase(['kind'=>'discipline','enrollment_id'=>4,'status'=>'closed','title'=>'Previous year concern','occurred_on'=>'2025-11-10']);
    supportCase(['kind'=>'counselling','title'=>'Confidential counselling']);
    supportCase(['kind'=>'discipline','student_key'=>999,'title'=>'Different student']);
    supportCase(['kind'=>'discipline','campus_id'=>2,'title'=>'Other campus concern']);
    $user=supportUser(['view','discipline','referrals','refer']);
    $view=$this->supportController->index(supportRequest($user,['section'=>'discipline','case_filter'=>$current->id]));
    $data=$view->getData();
    expect($data['records']->total())->toBe(1)
        ->and($data['caseHistories']->get($current->student_key)->pluck('id')->all())->toBe([$current->id,$past->id]);
    $html=$view->render();
    expect($html)->toContain('data-case-history-toggle','aria-expanded="false"','Discipline History','Previous year concern','data-case-referral=','New Referral','Issue Case','Issue Description','Additional Comment','Issue description example','Additional comment example','Open case #'.$current->id)
        ->not->toContain('Confidential counselling','Other campus concern');
    expect($html)->toContain('name="kind" value="discipline"','referralLockedKind','name="meeting_audience"','Student &amp; Parent','Student &amp; Guardian','data-referral-parent-selection','name="guardian_relationship_id"','Aunt')
        ->not->toContain('name="title"','name="meeting_with[]"','name="priority"');
    expect($html)->toContain('Purpose of the Meeting');
    preg_match('/<select[^>]*name="intake_status"[^>]*>(.*?)<\/select>/s',$html,$statusSelect);
    preg_match_all('/<option value="([^"]*)"/',$statusSelect[1],$statusOptions);
    expect($statusOptions[1])->toBe(['','in_progress','closed']);
    preg_match('/data-case-referral="([^"]+)"/',$html,$match);
    $preset=json_decode(html_entity_decode($match[1],ENT_QUOTES),true);
    expect($preset)->toBe(['academic_year_id'=>1,'campus_id'=>1,'enrollment_id'=>1]);
    $profile=$this->supportController->referralStudent(supportRequest($user,$preset))->getData(true);
    $filters=$this->supportController->referralFilters(supportRequest($user,$preset))->getContent();
    expect($profile['student']['student_code'])->not->toBeEmpty();
    DB::table('access_user_permission_overrides')->where('user_id',2)->where('permission_id',DB::table('access_permissions')->where('code','student-discipline.refer')->value('id'))->update(['allowed'=>false]);
    $readOnly=User::find(2);
    $readHtml=$this->supportController->index(supportRequest($readOnly,['section'=>'discipline','case_filter'=>$current->id]))->render();
    expect($readHtml)->toContain('data-case-history-toggle')->not->toContain('data-case-referral=');
    if(getenv('DISCIPLINE_HISTORY_QA')){
        file_put_contents(storage_path('app/private/wmi-seat-check/discipline-history-page.html'),$html);
        file_put_contents(storage_path('app/private/wmi-seat-check/discipline-history-profile.json'),json_encode($profile));
        file_put_contents(storage_path('app/private/wmi-seat-check/discipline-history-filters.json'),$filters);
    }
});

it('provides report categories with searchable filters and preserves the statistics report',function(){
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'reports','from'=>'2026-12-01','to'=>'2026-12-18']));
    $html=$view->render();
    expect($view->getData()['reportTab'])->toBe('statistics');
    expect($html)->toContain('Case Statistics','Case by Student','Stu. Discipline List','Discipline &amp; counselling report','data-report-date-range','Apply date range');
    $document=new DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($document);
    expect($xpath->query('//form[@data-support-auto-filter]')->length)->toBe(1)
        ->and($xpath->query('//form[@data-support-auto-filter]//select[@data-support-select]')->length)->toBe(2);
    expect($xpath->query('//button[@data-support-report-toggle and @aria-controls="support-report-type-list"]')->length)->toBe(1);
    expect($xpath->query('//nav[@aria-label="Report categories"]//a')->length)->toBe(3);
    if(getenv('DISCIPLINE_REPORT_LAYOUT_QA'))file_put_contents(storage_path('app/private/student-support-check/reports-layout.html'),$html);
    foreach($xpath->query('//nav[@aria-label="Report categories"]//a') as $link){
        parse_str(parse_url($link->getAttribute('href'),PHP_URL_QUERY),$query);
        expect($query['from'])->toBe('2026-12-01')->and($query['to'])->toBe('2026-12-18')->and($query['campus_id'])->toBe('1');
    }
});

it('lists readable student cases across the selected academic year and keeps the discipline summary grouped',function(){
    $user=supportUser(['view','reports','discipline']);
    supportCase(['kind'=>'discipline','status'=>'closed','title'=>'Earlier discipline']);
    $latest=supportCase(['kind'=>'discipline','title'=>'Latest discipline']);
    supportCase(['kind'=>'counselling','title'=>'Hidden confidential case']);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2,'title'=>'Other campus']);
    $newest=supportCase(['kind'=>'discipline','occurred_on'=>'2026-11-30','title'=>'Outside date range']);
    supportCase(['kind'=>'discipline','academic_label'=>'2025-2026','enrollment_id'=>4,'title'=>'Other year']);
    $filters=['section'=>'reports','report_tab'=>'student','campus_id'=>1,'academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18'];
    $view=$this->supportController->index(supportRequest($user,$filters));$data=$view->getData();
    expect($data['studentCaseRows']->total())->toBe(3)
        ->and($data['studentCaseRows']->first()->id)->toBe($newest->id)
        ->and($data['studentCaseRows']->pluck('id')->all())->toBe([$newest->id,$latest->id,$latest->id-1]);
    expect($view->render())->toContain('Latest discipline','Earlier discipline','Outside date range')->not->toContain('Hidden confidential case','Other campus','Other year');
    $discipline=$this->supportController->index(supportRequest($this->admin,array_replace($filters,['report_tab'=>'discipline'])));
    expect((int)$discipline->getData()['studentReportRows']->first()->case_count)->toBe(2);
    expect($discipline->render())->toContain('Latest discipline')->not->toContain('Hidden confidential case');
});

it('validates report categories and reversed date ranges',function(){
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'reports','report_tab'=>'invalid'])))->toThrow(ValidationException::class);
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'reports','from'=>'2026-12-18','to'=>'2026-12-01'])))->toThrow(ValidationException::class);
    expect(fn()=>$this->supportController->index(supportRequest($this->admin,['section'=>'reports','from'=>'2027-01-01'])))->toThrow(ValidationException::class);
});

it('shows the concerned occurrence date with a calendar icon and omits priority from the discipline list',function(){
    supportCase(['kind'=>'discipline','priority'=>'high','occurred_on'=>'2026-12-17','review_on'=>null]);
    supportCase(['kind'=>'discipline','student_key'=>2,'occurred_on'=>'2026-12-16','review_on'=>'2026-12-23']);
    $html=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>1]))->render();
    $document=new DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($document);
    $dates=$xpath->query('//td[@data-label="Concerned Date"]');
    expect($dates->length)->toBe(2);
    $values=[];
    foreach($dates as $cell){
        expect($xpath->query('.//i[contains(@class,"ti-calendar")]',$cell)->length)->toBe(1);
        $values[]=$xpath->evaluate('string(.//time/@datetime)',$cell);
    }
    expect($values)->toContain('2026-12-17','2026-12-16')->not->toContain('2026-12-23');
    foreach($xpath->query('//td[@data-label="Concern"]') as $cell)expect(strtolower($cell->textContent))->not->toContain('priority');
});

it('shows each expanded history entry with its own year campus class and group',function(){
    DB::table('tb_session')->insert([['id'=>1,'session_short_name'=>'III'],['id'=>2,'session_short_name'=>'II']]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['session_id'=>2]);
    supportCase(['kind'=>'discipline','academic_label'=>'2026-2027','class_label'=>'10A','enrollment_id'=>1]);
    supportCase(['kind'=>'discipline','campus_id'=>2,'academic_label'=>'2025-2026','class_label'=>'9B','enrollment_id'=>2]);
    $html=$this->supportController->index(supportRequest($this->admin,['section'=>'discipline','campus_id'=>1]))->render();
    $document=new DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($document);
    $labels=[];
    foreach($xpath->query('//footer[contains(@class,"sd-history-record-footer")]/span[1]') as $label)$labels[]=trim($label->textContent);
    expect($labels)->toContain('2026-2027 - BCH - 10A - III','2025-2026 - BKK - 9B - II');
});

it('lists active referral staff only from the selected campus and Central with profile details',function(){
    DB::table('tb_school_info')->insert(['id'=>3,'campus_name_en'=>'Central Office','status'=>true]);
    DB::table('access_positions')->insert(['id'=>1,'name'=>'School Principal']);
    foreach([
        ['id'=>1,'primary_campus_id'=>1],['id'=>2,'primary_campus_id'=>2],['id'=>3,'primary_campus_id'=>3],
        ['id'=>4,'primary_campus_id'=>2],['id'=>5,'primary_campus_id'=>1,'status'=>false],
        ['id'=>6,'primary_campus_id'=>1,'employment_status'=>'resigned'],['id'=>7,'primary_campus_id'=>2],
    ] as $person)DB::table('hrm_staff')->insert(array_replace(['name_en'=>'Staff '.$person['id'],'name_kh'=>'Khmer '.$person['id'],'position_id'=>1,'photo_path'=>'staff/photo.png','status'=>true,'employment_status'=>'active'],$person));
    DB::table('hrm_staff_campuses')->insert([['staff_id'=>4,'campus_id'=>1,'status'=>true],['staff_id'=>7,'campus_id'=>1,'status'=>false]]);
    $lookup=app(App\Services\StudentReferralLookup::class);
    $rows=collect($lookup->load(supportRequest($this->admin,['campus_id'=>1,'academic_year_id'=>1]))['staff']);
    expect($rows->pluck('id')->all())->toEqualCanonicalizing(['1','3','4']);
    expect($rows->firstWhere('id','1'))->toMatchArray(['name_en'=>'Staff 1','name_kh'=>'Khmer 1','position'=>'School Principal','photo_url'=>asset('storage/staff/photo.png')]);
    $other=collect($lookup->load(supportRequest($this->admin,['campus_id'=>2,'academic_year_id'=>1]))['staff']);
    expect($other->pluck('id')->all())->toEqualCanonicalizing(['2','3','4','7']);
});

it('saves referral staff snapshots and entered homeroom contact details',function(){
    DB::table('access_positions')->insert(['id'=>1,'name'=>'Coordinator']);
    DB::table('hrm_staff')->insert(['id'=>1,'name_en'=>'Staff English','name_kh'=>'Staff Khmer','position_id'=>1,'primary_campus_id'=>1]);
    $case=app(App\Services\StudentReferralIntake::class)->create(supportRequest($this->admin,referralIntakeData([
        'involved_people'=>['1','homeroom'],'homeroom_name'=>'Teacher One','homeroom_phone'=>'012345678',
    ])),'wis',1);
    expect($case->referral_data['involved_staff'][0])->toMatchArray(['id'=>1,'name_en'=>'Staff English','name_kh'=>'Staff Khmer','position'=>'Coordinator'])
        ->and($case->referral_data['homeroom_teacher'])->toBe(['name'=>'Teacher One','phone'=>'012345678']);
    expect($this->supportController->show(supportRequest($this->admin),$case)->render())->toContain('Staff English','Coordinator','Teacher One','012345678');
});

it('rejects referral staff outside the campus scope and requires selected homeroom contact inputs',function(){
    DB::table('hrm_staff')->insert(['id'=>1,'name_en'=>'Other campus staff','primary_campus_id'=>2]);
    $intake=app(App\Services\StudentReferralIntake::class);
    expect(fn()=>$intake->create(supportRequest($this->admin,referralIntakeData(['involved_people'=>['1']])),'wis',1))->toThrow(ValidationException::class);
    expect(fn()=>$intake->create(supportRequest($this->admin,referralIntakeData(['involved_people'=>['homeroom']])),'wis',1))->toThrow(ValidationException::class);
    expect(fn()=>$intake->create(supportRequest($this->admin,referralIntakeData(['involved_people'=>['homeroom'],'homeroom_name'=>'Teacher One'])),'wis',1))->toThrow(ValidationException::class);
    expect(StudentSupportCase::count())->toBe(0);
});

it('shows involved staff profile cards and includes the current case manager once',function(){
    Schema::table('users',fn(Blueprint $table)=>$table->integer('staff_profile_id')->nullable());
    DB::table('access_positions')->insert(['id'=>1,'name'=>'School Counsellor']);
    DB::table('hrm_staff')->insert([
        ['id'=>1,'name_en'=>'Manager English','name_kh'=>'Manager Khmer','position_id'=>1,'photo_path'=>'staff/manager.jpg'],
        ['id'=>2,'name_en'=>'Next Manager','name_kh'=>'Next Khmer','position_id'=>1,'photo_path'=>'staff/next.jpg'],
    ]);
    DB::table('users')->where('id',1)->update(['staff_profile_id'=>1]);
    DB::table('users')->where('id',2)->update(['staff_profile_id'=>2]);
    $case=supportCase(['kind'=>'discipline','referral_data'=>['involved_staff'=>[['id'=>1,'name_en'=>'Manager English','name_kh'=>'Manager Khmer','position'=>'School Counsellor']]]]);
    $view=$this->supportController->show(supportRequest($this->admin),$case);
    expect($view->getData()['involvedPeople'])->toHaveCount(1)
        ->and($view->getData()['involvedPeople'][0])->toMatchArray(['name_en'=>'Manager English','name_kh'=>'Manager Khmer','position'=>'School Counsellor','photo_url'=>asset('storage/staff/manager.jpg'),'manager'=>true]);
    $html=$view->render();
    expect($html)->toContain('sd-involved-card','Manager Khmer','Manager English','School Counsellor','Case manager');
    $case->update(['assigned_to'=>2]);
    $updated=$this->supportController->show(supportRequest($this->admin),$case);
    expect($updated->getData()['involvedPeople'])->toHaveCount(2)
        ->and(collect($updated->getData()['involvedPeople'])->where('manager',true)->pluck('name_en')->all())->toBe(['Next Manager']);
});

it('shows a case manager on legacy cases without referral intake details',function(){
    $case=supportCase(['kind'=>'discipline','referral_data'=>null]);
    $view=$this->supportController->show(supportRequest($this->admin),$case);
    expect($view->getData()['involvedPeople'])->toHaveCount(1);
    expect($view->render())->toContain('Involved Person','Case manager','National Exam Admin');
});

it('prints and exports configured Issue Categories with Logo 1 and three columns',function(){
    $options=app(App\Services\StudentDiscipline::class)->options('wis');
    $category=$options->firstWhere('kind','category');
    DB::table('student_support_discipline_options')->where('id',$category->id)->update(['name_en'=>'=Literal category','name_kh'=>'ប្រភេទ','description'=>'A description <with> details']);
    Storage::fake('public');$logoFile=\Illuminate\Http\UploadedFile::fake()->image('logo.png',180,55);Storage::disk('public')->put('branding/category-logo.png',file_get_contents($logoFile->getRealPath()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'branding/category-logo.png']);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);
    $request=fn($format)=>supportRequest($this->admin,['program'=>'wis','campus_id'=>1,'format'=>$format]);
    $print=$controller->categories($request('print'),$this->service,app(App\Services\StudentDiscipline::class))->getContent();
    expect($print)->toContain('តារាងប្រភេទនៃបញ្ញា','Case Categories','Number','Case Category Name','Description','branding/category-logo.png','=Literal category','A description &lt;with&gt; details');
    expect($print)->not->toContain('Homework not submitted');
    $directory=storage_path('app/private/student-support-check');if(!is_dir($directory))mkdir($directory,0755,true);
    file_put_contents($directory.'/categories.html',$print);
    $excel=$controller->categories($request('excel'),$this->service,app(App\Services\StudentDiscipline::class));
    $path=$directory.'/categories.xlsx';file_put_contents($path,$excel->getContent());
    $zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('Case Category Name','=Literal category','A description &lt;with&gt; details')->not->toContain('<f>');
    foreach(['xl/worksheets/sheet1.xml','xl/styles.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
    $zip->close();
    $pdf=$controller->categories($request('pdf'),$this->service,app(App\Services\StudentDiscipline::class));
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->getContent())->toStartWith('%PDF-');
    expect(preg_match_all('~/Type /Page\b~',$pdf->getContent()))->toBe(1);
    file_put_contents($directory.'/categories.pdf',$pdf->getContent());
});

it('requires settings and output permissions for Issue Category reports',function(){
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);
    $user=supportUser(['view','settings']);
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$controller->categories(supportRequest($user,['campus_id'=>1,'format'=>$format]),$this->service,app(App\Services\StudentDiscipline::class)))->toThrow(HttpException::class);
});

it('exports Specific Issues with Logo 1 and the three column Excel template print layout',function(){
    Schema::table('tb_branding_setting',fn(Blueprint $table)=>$table->string('report_logo_2_path')->nullable());
    $options=app(App\Services\StudentDiscipline::class)->options('wis');
    $category=$options->firstWhere('kind','category');$issue=$options->firstWhere('kind','issue');
    $second=$options->where('kind','issue')->where('parent_id','!=',$category->id)->first();
    DB::table('student_support_discipline_options')->where('kind','issue')->whereNotIn('id',[$issue->id,$second->id])->delete();
    DB::table('student_support_discipline_options')->where('id',$category->id)->update(['name_kh'=>'ប្រភេទសិក្សា']);
    DB::table('student_support_discipline_options')->where('id',$issue->id)->update(['name_en'=>'=Literal specific issue','name_kh'=>'បញ្ហាលម្អិត','description_kh'=>'ព័ត៌មានជាភាសាខ្មែរ','description'=>'English description <escaped>']);
    Storage::fake('public');$logo=\Illuminate\Http\UploadedFile::fake()->image('logo2.png',180,55);Storage::disk('public')->put('branding/logo1.png',file_get_contents($logo->getRealPath()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'branding/logo1.png','report_logo_2_path'=>'branding/wrong-logo2.png']);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$discipline=app(App\Services\StudentDiscipline::class);
    $request=fn($format)=>supportRequest($this->admin,['campus_id'=>1,'format'=>$format]);
    $html=$controller->issues($request('print'),$this->service,$discipline)->getContent();
    expect($html)->toContain('តារាងបញ្ហាលម្អិត','Specific Issue List','KhmerOSmuollight.ttf','branding/logo1.png','Specific Issue','English description &lt;escaped&gt;')->not->toContain('wrong-logo2.png');
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($doc);
    expect($xpath->query('//table/thead/tr/th')->length)->toBe(3)->and($xpath->query('//table/tbody/tr')->length)->toBe(6);
    expect($xpath->query('//tr[@class="issue-kh"]/td[@lang="km"]')->length)->toBe(4)->and($xpath->query('//tr[@class="issue-en"]/td[@lang="en"]')->length)->toBe(4);
    $directory=storage_path('app/private/student-support-check');if(!is_dir($directory))mkdir($directory,0755,true);
    file_put_contents($directory.'/issues.html',$html);
    $excel=$controller->issues($request('excel'),$this->service,$discipline);$path=$directory.'/issues.xlsx';file_put_contents($path,$excel->getContent());
    $zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('A1:C13','ប្រភេទសិក្សា','ព័ត៌មានជាភាសាខ្មែរ','English description &lt;escaped&gt;','=Literal specific issue')->not->toContain('<f>');
    expect($zip->getFromName('xl/styles.xml'))->toContain('Khmer OS Muol Light');
    expect($zip->locateName('xl/media/image1.png'))->not->toBeFalse();
    expect($zip->getFromName('xl/drawings/drawing1.xml'))->toContain('School Logo 1');
    foreach(['xl/worksheets/sheet1.xml','xl/styles.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();$zip->close();
    $pdf=$controller->issues($request('pdf'),$this->service,$discipline);
    expect($pdf->getContent())->toStartWith('%PDF-')->and(preg_match_all('~/Type /Page\b~',$pdf->getContent()))->toBe(1);
    file_put_contents($directory.'/issues.pdf',$pdf->getContent());
    $user=supportUser(['view','settings']);
    expect(fn()=>$controller->issues(supportRequest($user,['campus_id'=>1,'format'=>'excel']),$this->service,$discipline))->toThrow(HttpException::class);
});

it('saves a separate Khmer description for a Specific Issue',function(){
    $service=app(App\Services\StudentDiscipline::class);$issue=$service->options('wis')->firstWhere('kind','issue');
    $service->saveOption(supportRequest($this->admin,['option_id'=>$issue->id,'version'=>$issue->version,'kind'=>'issue','name_en'=>$issue->name_en,'name_kh'=>$issue->name_kh,'parent_id'=>$issue->parent_id,'sort_order'=>$issue->sort_order,'active'=>1,'description'=>'English description','description_kh'=>'ព័ត៌មានជាភាសាខ្មែរ']),'wis',1);
    $saved=DB::table('student_support_discipline_options')->find($issue->id);
    expect($saved->description)->toBe('English description')->and($saved->description_kh)->toBe('ព័ត៌មានជាភាសាខ្មែរ');
});

it('groups Specific Issue exports by category and restarts badge numbering within each category',function(){
    $options=app(App\Services\StudentDiscipline::class)->options('wis');$first=$options->firstWhere('kind','category');
    $same=$options->where('kind','issue')->where('parent_id',$first->id)->take(2)->values();
    $other=$options->where('kind','issue')->where('parent_id','!=',$first->id)->first();
    DB::table('student_support_discipline_options')->where('kind','issue')->whereNotIn('id',[...$same->pluck('id')->all(),$other->id])->delete();
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$discipline=app(App\Services\StudentDiscipline::class);
    $request=fn($format)=>supportRequest($this->admin,['campus_id'=>1,'format'=>$format]);
    $html=$controller->issues($request('print'),$this->service,$discipline)->getContent();
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);
    $numbers=[];foreach($xp->query('//table/tbody/tr/td[@class="number"]') as $badge)$numbers[]=trim($badge->textContent);
    expect($numbers)->toBe(['1.1','1.2','2.1'])->and($xp->query('//tr[@class="category-heading"]/td[@colspan="3"]')->length)->toBe(2);
    $path=tempnam(sys_get_temp_dir(),'grouped-issues-');
    try{
        file_put_contents($path,$controller->issues($request('excel'),$this->service,$discipline)->getContent());
        $zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('<mergeCell ref="A8:C8"/>');$xml=simplexml_load_string($sheet);$xml->registerXPathNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach(['A9'=>'1.1','A11'=>'1.2','A14'=>'2.1'] as $cell=>$value)expect((string)$xml->xpath('//s:c[@r="'.$cell.'"]/s:is/s:t')[0])->toBe($value);
        $zip->close();
    }finally{unlink($path);}
    $pdf=$controller->issues($request('pdf'),$this->service,$discipline)->getContent();
    expect(preg_match_all('~/Type /Page\b~',$pdf))->toBe(1);
    file_put_contents(storage_path('app/private/student-support-check/issues-grouped.pdf'),$pdf);
});

it('prints and exports Disciplinary Levels with assigned bilingual consequences and Logo 1',function(){
    $discipline=app(App\Services\StudentDiscipline::class);$options=$discipline->options('wis');
    $level=$options->firstWhere('kind','level');$consequences=$options->where('kind','consequence')->take(2)->values();
    DB::table('student_support_discipline_options')->where('kind','level')->where('id','!=',$level->id)->delete();
    DB::table('student_support_discipline_options')->where('id',$level->id)->update(['name_en'=>'=Literal level','name_kh'=>'កម្រិតទី១','description_kh'=>'ការពិពណ៌នា','description'=>'Level <description>','consequence_ids'=>json_encode([$consequences[0]->id])]);
    DB::table('student_support_discipline_options')->where('id',$consequences[0]->id)->update(['name_kh'=>'ជួបមាតាបិតា','name_en'=>'Parent conference']);
    Storage::fake('public');$logo=\Illuminate\Http\UploadedFile::fake()->image('logo.png',180,55);Storage::disk('public')->put('branding/level-logo.png',file_get_contents($logo->getRealPath()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'branding/level-logo.png']);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);
    $request=fn($format)=>supportRequest($this->admin,['campus_id'=>1,'format'=>$format]);
    $html=$controller->levels($request('print'),$this->service,$discipline)->getContent();
    expect($html)->toContain('តារាងកម្រិតនៃវិន័យ','List of Disciplinary Level','KhmerOSmuollight.ttf','branding/level-logo.png','ជួបមាតាបិតា','Parent conference','ការពិពណ៌នា','Level &lt;description&gt;')->not->toContain($consequences[1]->name_en);
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($doc);
    expect($xpath->query('//thead/tr/th')->length)->toBe(4)->and($xpath->query('//tbody/tr')->length)->toBe(1);
    $directory=storage_path('app/private/student-support-check');if(!is_dir($directory))mkdir($directory,0755,true);
    file_put_contents($directory.'/levels.html',$html);
    $path=$directory.'/levels.xlsx';file_put_contents($path,$controller->levels($request('excel'),$this->service,$discipline)->getContent());
    $zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('Consequences','ជួបមាតាបិតា',"ជួបមាតាបិតា / Parent conference",'Level &lt;description&gt;','=Literal level','Page &amp;P of &amp;N')->not->toContain('<f>',$consequences[1]->name_en);
    expect($zip->getFromName('xl/media/school-logo-1.png'))->not->toBeFalse();
    foreach(['xl/worksheets/sheet1.xml','xl/styles.xml','xl/workbook.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
    $zip->close();
    $pdf=$controller->levels($request('pdf'),$this->service,$discipline);
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->getContent())->toStartWith('%PDF-');
    expect(preg_match_all('~/Type /Page\b~',$pdf->getContent()))->toBe(1);
    file_put_contents($directory.'/levels.pdf',$pdf->getContent());
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab=level')->assertOk()->assertSee('data-policy-level-actions',false)->assertSee('disciplinary-levels',false);
});

it('requires settings and output permissions for Disciplinary Level reports',function(){
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$discipline=app(App\Services\StudentDiscipline::class);
    foreach([['view','settings'],['view','print','export']] as $actions){
        DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
        $user=supportUser($actions);
        foreach(['print','excel','pdf'] as $format)expect(fn()=>$controller->levels(supportRequest($user,['campus_id'=>1,'format'=>$format]),$this->service,$discipline))->toThrow(HttpException::class);
    }
});

it('prints and exports bilingual Consequences with Logo 1 and three columns',function(){
    $discipline=app(App\Services\StudentDiscipline::class);$options=$discipline->options('wis');$consequence=$options->firstWhere('kind','consequence');
    DB::table('student_support_discipline_options')->where('kind','consequence')->where('id','!=',$consequence->id)->delete();
    $discipline->saveOption(supportRequest($this->admin,['kind'=>'consequence','option_id'=>$consequence->id,'version'=>$consequence->version,'name_en'=>'=Parent conference','name_kh'=>'ជួបមាតាបិតា','description_kh'=>'ការពិពណ៌នា','description'=>'English <description>','sort_order'=>1,'active'=>1]),'wis',1);
    Storage::fake('public');$logo=\Illuminate\Http\UploadedFile::fake()->image('logo.png',180,55);Storage::disk('public')->put('branding/consequence-logo.png',file_get_contents($logo->getRealPath()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'branding/consequence-logo.png']);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$request=fn($format)=>supportRequest($this->admin,['campus_id'=>1,'format'=>$format]);
    $html=$controller->consequences($request('print'),$this->service,$discipline)->getContent();
    expect($html)->toContain('List of Consequences','Consequence Name','branding/consequence-logo.png','ជួបមាតាបិតា','=Parent conference','ការពិពណ៌នា','English &lt;description&gt;')->not->toContain('Case Categories','Case Category Name','Homework not submitted');
    $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($doc);
    expect($xpath->query('//thead/tr/th')->length)->toBe(3)->and($xpath->query('//tbody/tr')->length)->toBe(1);
    $directory=storage_path('app/private/student-support-check');if(!is_dir($directory))mkdir($directory,0755,true);
    file_put_contents($directory.'/consequences.html',$html);
    $path=$directory.'/consequences.xlsx';file_put_contents($path,$controller->consequences($request('excel'),$this->service,$discipline)->getContent());
    $zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('List of Consequences','Consequence Name',"ជួបមាតាបិតា\n=Parent conference", "ការពិពណ៌នា\nEnglish &lt;description&gt;",'Page &amp;P of &amp;N')->not->toContain('<f>');
    expect($zip->getFromName('xl/media/school-logo-1.png'))->not->toBeFalse();
    foreach(['xl/worksheets/sheet1.xml','xl/styles.xml','xl/workbook.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
    $zip->close();
    $pdf=$controller->consequences($request('pdf'),$this->service,$discipline);
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->getContent())->toStartWith('%PDF-');
    expect(preg_match_all('~/Type /Page\b~',$pdf->getContent()))->toBe(1);
    file_put_contents($directory.'/consequences.pdf',$pdf->getContent());
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    $this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab=consequence')->assertOk()->assertSee('data-policy-consequence-actions',false)->assertSee('consequences?program',false)->assertSee('ការពិពណ៌នា');
});

it('requires settings and output permissions for Consequence reports',function(){
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$discipline=app(App\Services\StudentDiscipline::class);
    foreach([['view','settings'],['view','print','export']] as $actions){
        DB::table('access_user_permission_overrides')->where('user_id',2)->delete();$user=supportUser($actions);
        foreach(['print','excel','pdf'] as $format)expect(fn()=>$controller->consequences(supportRequest($user,['campus_id'=>1,'format'=>$format]),$this->service,$discipline))->toThrow(HttpException::class);
    }
});
it('isolates settings export buttons by the selected policy tab',function(){
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    foreach(['category','issue','level','consequence'] as $kind){
        $html=$this->withSession(['selected_program'=>'wis'])->get('/student-discipline?section=settings&campus_id=1&settings_tab='.$kind)->assertOk()->getContent();
        $doc=new DOMDocument;@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($doc);
        $visible=$xpath->query('//div[@data-policy-export-kind and not(@hidden)]');
        expect($visible->length)->toBe(1)->and($visible->item(0)->getAttribute('data-policy-export-kind'))->toBe($kind);
        if($kind==='issue')file_put_contents(storage_path('app/private/student-support-check/export-tabs.html'),$html);
    }
});
it('preserves the Specific Issue Excel template formatting and text numbering beyond nine issues',function(){
    $template=resource_path('templates/student-support/specific-issues.xlsx');$originalHash=hash_file('sha256',$template);
    $issues=collect(range(1,11))->map(fn($i)=>(object)['parent_id'=>4,'category_name_kh'=>'ប្រភេទ','category_name_en'=>'Academic','name_kh'=>'បញ្ហា '.$i,'name_en'=>'=Issue '.$i,'description_kh'=>'ការពិពណ៌នា '.$i,'description'=>'Description '.$i]);
    $service=app(App\Services\StudentDisciplineIssuesWorkbook::class);$path=tempnam(sys_get_temp_dir(),'issue-template-check-');
    $source=new ZipArchive;$source->open($template);
    try{
        foreach([$issues,collect()] as $records){
            file_put_contents($path,$service->create($records));$zip=new ZipArchive;$zip->open($path);
            expect($zip->getFromName('xl/styles.xml'))->toBe($source->getFromName('xl/styles.xml'));
            $sheet=simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));$sheet->registerXPathNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            expect((string)$sheet->cols->col[1]['width'])->toBe('38')->and((string)$sheet->cols->col[2]['width'])->toBe('60.796875');
            expect((string)$sheet->pageSetup['paperSize'])->toBe('9')->and((string)$sheet->pageSetup['orientation'])->toBe('portrait');
            expect((string)$sheet->headerFooter->oddFooter)->toBe('&CPage &P of &N');
            expect($sheet->xpath('//s:c[starts-with(@r,"D")]'))->toBeEmpty();
            if($records->isNotEmpty()){
                foreach(['A27'=>'1.10','A29'=>'1.11','B27'=>'បញ្ហា 10','B28'=>'=Issue 10','C27'=>'ការពិពណ៌នា 10','C28'=>'Description 10'] as $cell=>$value)expect((string)$sheet->xpath('//s:c[@r="'.$cell.'"]/s:is/s:t')[0])->toBe($value);
                expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('ref="A27:A28"')->not->toContain('<f>');
            }else expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('No specific issues configured.','ref="A8:C8"');
            expect(simplexml_load_string($zip->getFromName('xl/sharedStrings.xml')))->not->toBeFalse();$zip->close();
        }
    }finally{$source->close();unlink($path);}
    expect(hash_file('sha256',$template))->toBe($originalHash);
});

it('filters Case Statistics campuses by academic year and removes the Apply Filters button',function(){
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    DB::table('campus_academic_year_availability')->insert([
        ['campus_id'=>1,'academic_year_id'=>2,'is_operating'=>false],
        ['campus_id'=>2,'academic_year_id'=>2,'is_operating'=>true],
    ]);
    $view=$this->supportController->index(supportRequest($this->admin,['section'=>'reports','academic_year_id'=>2,'campus_id'=>'']));
    $data=$view->getData();expect($data['campuses']->modelKeys())->toBe([2])->and($data['campus'])->toBe(2)->and($data['disciplineReport']['campus_ids'])->toBe([2]);
    $html=$view->render();expect($html)->not->toContain('Apply Filters')->toContain('Apply date range','format=print','format=excel','format=pdf');
    DB::table('campus_academic_year_availability')->where('campus_id',2)->where('academic_year_id',2)->update(['is_operating'=>false]);
    $empty=$this->supportController->index(supportRequest($this->admin,['section'=>'reports','academic_year_id'=>2,'campus_id'=>'']))->getData();
    expect($empty['campuses'])->toBeEmpty()->and($empty['disciplineReport']['rows'])->toBeEmpty()->and($empty['reportStudents'])->toBe(0);
});

it('includes School Logo 1 in Case Statistics print PDF and Excel and preserves Excel totals',function(){
    Storage::fake('public');$logo=\Illuminate\Http\UploadedFile::fake()->image('logo.png',180,55);Storage::disk('public')->put('branding/statistics-logo.png',file_get_contents($logo->getRealPath()));
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'branding/statistics-logo.png']);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);$service=app(App\Services\StudentDisciplineReport::class);
    $scope=['campus_id'=>1,'academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18'];
    $html=$controller->report(supportRequest($this->admin,$scope+['format'=>'print']),$service)->getContent();
    expect($html)->toContain('School Logo 1','branding/statistics-logo.png','Print A4','2026-2027');
    $directory=storage_path('app/private/student-support-check');$path=$directory.'/statistics-logo.xlsx';
    file_put_contents($path,$controller->report(supportRequest($this->admin,$scope+['format'=>'excel']),$service)->getContent());
    $zip=new ZipArchive;$zip->open($path);expect($zip->locateName('xl/media/image1.png'))->not->toBeFalse();
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('rId1','SUM(C9:D9)+0','SUM(B9:B9)','topLeftCell="A9"');
    foreach(['xl/workbook.xml','xl/worksheets/sheet1.xml','xl/drawings/drawing1.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();$zip->close();
    $pdf=$controller->report(supportRequest($this->admin,$scope+['format'=>'pdf']),$service)->getContent();expect($pdf)->toStartWith('%PDF-');
    file_put_contents($directory.'/statistics-logo.pdf',$pdf);
});
it('combines All Campuses report statistics and exports only permitted operating campuses',function(){
    supportCase(['kind'=>'discipline','campus_id'=>1,'enrollment_id'=>1]);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2]);
    $filters=['section'=>'reports','campus_id'=>'all','academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18'];
    $view=$this->supportController->index(supportRequest($this->admin,$filters));$data=$view->getData();
    expect($data['allCampuses'])->toBeTrue()->and($data['disciplineReport']['campus_ids'])->toBe([1,2])->and($data['breakdown']->sum('total'))->toBe(2);
    expect($view->render())->toContain('All Campuses','campus_id=all');
    $user=supportUser(['view','reports','discipline','export']);
    $limited=$this->supportController->index(supportRequest($user,$filters))->getData();
    expect($limited['disciplineReport']['campus_ids'])->toBe([1])->and($limited['breakdown']->sum('total'))->toBe(1);
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    DB::table('campus_academic_year_availability')->insert(['campus_id'=>2,'academic_year_id'=>1,'is_operating'=>false]);
    $service=app(App\Services\StudentDisciplineReport::class);
    expect($service->build(supportRequest($this->admin,$filters))['campus_ids'])->toBe([1]);
    $updated=$this->supportController->index(supportRequest($this->admin,$filters))->getData();expect($updated['breakdown']->sum('total'))->toBe(1);
    $controller=app(App\Http\Controllers\StudentDisciplineController::class);
    foreach(['print','excel','pdf'] as $format){$response=$controller->report(supportRequest($this->admin,$filters+['format'=>$format]),$service);expect($response->getStatusCode())->toBe(200);}
});
it('opens reports in the active academic year and uses School Information campus closures when switching years',function(){
    if(!Schema::hasColumn('tb_academic_year','lifecycle_status'))Schema::table('tb_academic_year',fn(Blueprint $table)=>$table->string('lifecycle_status')->nullable());
    DB::table('tb_academic_year')->update(['lifecycle_status'=>'pending']);DB::table('tb_academic_year')->where('id',1)->update(['lifecycle_status'=>'started']);
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    App\Support\CampusAcademicYear::save(2,[1],$this->admin->id);
    App\Support\CampusAcademicYear::save(1,[2],$this->admin->id);
    $request=supportRequest($this->admin,['section'=>'reports','campus_id'=>'all']);
    $view=$this->supportController->index($request);$data=$view->getData();
    expect($request->integer('academic_year_id'))->toBe(1)->and($data['campuses']->modelKeys())->toBe([1])->and($data['disciplineReport']['campus_ids'])->toBe([1]);
    $switched=$this->supportController->index(supportRequest($this->admin,['section'=>'reports','academic_year_id'=>2,'campus_id'=>'all']))->getData();
    expect($switched['campuses']->modelKeys())->toBe([2])->and($switched['disciplineReport']['campus_ids'])->toBe([2]);
    $allYears=$this->supportController->index(supportRequest($this->admin,['section'=>'reports','academic_year_id'=>'','campus_id'=>'all']))->getData();
    expect($allYears['campuses']->modelKeys())->toBe([1,2]);
});
it('uses the supplied campus summary workbook styles and adjusts totals and print area to filtered rows',function(){
    $template=resource_path('templates/student-support/discipline-campus-summary.xlsx');$hash=hash_file('sha256',$template);
    $source=new ZipArchive;$source->open($template);
    $report=app(App\Services\StudentDisciplineReport::class)->build(supportRequest($this->admin,['campus_id'=>'all','academic_year_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18']));
    $path=tempnam(sys_get_temp_dir(),'summary-template-test-');
    try{
        foreach([false,true] as $empty){
            $data=$report;if($empty){$data['rows']=collect();$data['totals']=array_fill_keys(['cases','male','female','students','unknown'],0);}
            file_put_contents($path,app(App\Services\StudentDisciplineWorkbook::class)->create($data));$zip=new ZipArchive;$zip->open($path);
            expect($zip->getFromName('xl/styles.xml'))->toBe($source->getFromName('xl/styles.xml'))->and($zip->getFromName('xl/theme/theme1.xml'))->toBe($source->getFromName('xl/theme/theme1.xml'));
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');expect($sheet)->toContain('Discipline Cases - Campus Summary','ref="A7:A8"','ref="M7:M8"','orientation="landscape"','Page &amp;P of &amp;N','s="23"','s="20"','s="18"');
            expect($zip->getFromName('xl/workbook.xml'))->toContain('_xlnm.Print_Area','_xlnm.Print_Titles','fullCalcOnLoad="1"');
            if($empty)expect($sheet)->toContain('<f>0</f>')->not->toContain('SUM(B9:B9)');
            else expect($sheet)->toContain('SUM(B9:B10)','SUM(C9:D9)+0')->not->toContain('BTB7','SUM(B9:B27)');
            expect($zip->locateName('xl/calcChain.xml'))->toBeFalse();
            foreach(['xl/worksheets/sheet1.xml','xl/workbook.xml','xl/_rels/workbook.xml.rels','[Content_Types].xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
            $zip->close();
        }
    }finally{$source->close();unlink($path);}
    expect(hash_file('sha256',$template))->toBe($hash);
});
it('omits Unknown from campus summary outputs while preserving students with unspecified gender in totals',function(){
    $report=app(App\Services\StudentDisciplineReport::class)->build(supportRequest($this->admin,['campus_id'=>1,'academic_year_id'=>1]));
    $report['rows'][0]=array_replace($report['rows'][0],['male'=>1,'female'=>0,'unknown'=>2,'students'=>3]);$report['totals']=array_replace($report['totals'],['male'=>1,'female'=>0,'unknown'=>2,'students'=>3]);
    expect(view('student-support.discipline-summary-table',['report'=>$report])->render())->not->toContain('Unknown')->toContain('colspan="3"');
    $path=tempnam(sys_get_temp_dir(),'summary-gender-');
    try{
        file_put_contents($path,app(App\Services\StudentDisciplineWorkbook::class)->create($report));$zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->not->toContain('Unknown')->toContain('SUM(C9:D9)+2','ref="C7:E7"','ref="F7:L7"');
        $xml=simplexml_load_string($sheet);$xml->registerXPathNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');expect((string)$xml->xpath('//s:c[@r="E9"]/s:v')[0])->toBe('3');$zip->close();
    }finally{unlink($path);}
});
it('filters Case by Student by year campus grade student and bilingual search and renders the enrollment card',function(){
    DB::table('tb_student')->where('id',1)->update(['student_id'=>'CASE-001','full_name_kh'=>'សុខ ដារ៉ា','full_name_en'=>'SOK DARA','photo_path'=>'students/dara.png']);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    $first=supportCase(['student_key'=>1,'enrollment_id'=>1,'kind'=>'discipline','title'=>'Selected student case']);
    supportCase(['student_key'=>3,'enrollment_id'=>3,'kind'=>'discipline','title'=>'Other grade case']);
    $base=['section'=>'reports','report_tab'=>'student','academic_year_id'=>1,'campus_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-18'];
    $view=$this->supportController->index(supportRequest($this->admin,$base+['report_grade'=>'1:1','report_student_id'=>1]));$data=$view->getData();
    expect($data['studentReportFilters']['grades']->pluck('label')->all())->toBe(['8A','9A']);
    expect($data['studentReportFilters']['students']->pluck('id')->all())->toBe([1]);
    expect($data['studentReportFilters']['selected'])->toMatchArray(['student_id'=>'CASE-001','name_kh'=>'សុខ ដារ៉ា','name_en'=>'SOK DARA','academic_year'=>'2026-2027','placement'=>'BCH - 9A - III']);
    expect($data['studentCaseRows']->total())->toBe(1)->and((int)$data['studentCaseRows']->first()->id)->toBe($first->id);
    expect($view->render())->toContain('Selected student information','students/dara.png','សុខ ដារ៉ា','SOK DARA','BCH - 9A - III','support-report-student-wave','name="report_grade"','name="report_search"')->not->toContain('Other grade case');
    file_put_contents(storage_path('app/private/student-support-check/case-by-student.html'),$view->render());
    foreach(['CASE-001','សុខ','DARA'] as $search){$filtered=$this->supportController->index(supportRequest($this->admin,$base+['report_search'=>$search]))->getData();expect($filtered['studentCaseRows']->total())->toBe(1)->and($filtered['studentReportFilters']['students']->pluck('id')->all())->toBe([1]);}
    $otherYear=$this->supportController->index(supportRequest($this->admin,array_replace($base,['academic_year_id'=>2])))->getData();expect($otherYear['studentReportFilters']['students']->pluck('id')->all())->toBe([4]);
    $otherCampus=$this->supportController->index(supportRequest($this->admin,array_replace($base,['campus_id'=>2])))->getData();expect($otherCampus['studentReportFilters']['students']->pluck('id')->all())->toBe([2]);
});

it('scopes Case by Student lookups and rejects student selections outside the chosen enrollment filters',function(){
    $scope=['academic_year_id'=>1,'campus_id'=>1];$service=app(App\Services\StudentSupportStudentReport::class);
    expect(fn()=>$service->filters(supportRequest($this->admin,$scope+['report_student_id'=>2]),'wis',[1]))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn()=>$service->filters(supportRequest($this->admin,$scope+['report_grade'=>'1:1','report_student_id'=>3]),'wis',[1]))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $user=supportUser(['view','reports','discipline']);$controller=$this->supportController;
    $response=$controller->reportStudents(supportRequest($user,['academic_year_id'=>1,'campus_id'=>'all','student_q'=>'S2']));expect($response->getData(true)['students'])->toBeEmpty();
    expect(fn()=>$controller->reportStudents(supportRequest($user,['academic_year_id'=>1,'campus_id'=>2])))->toThrow(ValidationException::class);
    expect(fn()=>$controller->reportStudents(supportRequest($user,['academic_year_id'=>999,'campus_id'=>'all'])))->toThrow(HttpException::class);
    DB::table('tb_student')->where('id',1)->update(['full_name_kh'=>'ដារ៉ា']);
    expect($controller->reportStudents(supportRequest($user,['academic_year_id'=>1,'campus_id'=>1,'report_grade'=>'1:1','student_q'=>'ដារ៉ា']))->getData(true)['students'][0]['id'])->toBe(1);
});

it('bounds Case by Student options and finds students beyond the first batch',function(){
    for($id=10;$id<70;$id++){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'LOOKUP-'.$id,'full_name_en'=>'Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>$id,'campus_id'=>1,'academic_year_id'=>1,'grade_id'=>1,'class_id'=>1]);
    }
    $scope=['academic_year_id'=>1,'campus_id'=>1];$controller=$this->supportController;
    expect($controller->reportStudents(supportRequest($this->admin,$scope))->getData(true)['students'])->toHaveCount(50);
    $rows=$controller->reportStudents(supportRequest($this->admin,$scope+['student_q'=>'LOOKUP-69']))->getData(true)['students'];expect($rows)->toHaveCount(1)->and($rows[0]['id'])->toBe(69);
});

it('paginates every selected student case by descending case number within the selected academic year',function(){
    $ids=[];for($i=0;$i<23;$i++)$ids[]=supportCase(['student_key'=>1,'enrollment_id'=>1,'kind'=>'discipline','occurred_on'=>$i%2?'2026-11-01':'2026-12-18'])->id;
    supportCase(['student_key'=>3,'enrollment_id'=>3,'kind'=>'discipline','title'=>'Different student']);
    supportCase(['student_key'=>1,'enrollment_id'=>4,'kind'=>'discipline','title'=>'Different academic year']);
    $filters=['section'=>'reports','report_tab'=>'student','academic_year_id'=>1,'campus_id'=>1,'report_student_id'=>1];
    $first=$this->supportController->index(supportRequest($this->admin,$filters))->getData();
    expect($first['studentCaseRows']->total())->toBe(23)->and($first['studentCaseRows']->pluck('id')->all())->toBe(array_slice(array_reverse($ids),0,20));
    $this->app['request']->query->set('page',2);
    try{$second=$this->supportController->index(supportRequest($this->admin,$filters+['page'=>2]))->getData();expect($second['studentCaseRows']->pluck('id')->all())->toBe(array_slice(array_reverse($ids),20));}finally{$this->app['request']->query->remove('page');}
});

it('renders all Discipline dashboard widgets with the same year and campus scoped counts as Overview',function(){
    supportCase(['kind'=>'discipline']);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2]);
    supportCase(['kind'=>'discipline','status'=>'closed']);
    supportCase(['kind'=>'counselling']);
    $codes=array_column(App\Support\DisciplineDashboardWidgets::definitions(),'code');
    $data=app(App\Services\DisciplineDashboard::class)->build($this->admin,1,null,$codes);
    $overview=$this->supportController->index(supportRequest($this->admin,['section'=>'dashboard','academic_year_id'=>1,'campus_id'=>'all']))->getData();
    expect($data['stats'])->toEqual($overview['stats'])
        ->and($data['openDisciplineSummary']['totals'])->toEqual($overview['openDisciplineSummary']['totals']);
    foreach($codes as $code){
        $html=view('student-support.dashboard-widget',$data+['disciplineCode'=>$code])->render();
        expect($html)->toContain('data-discipline-widget=')->not->toContain('data-support-open=');
    }
    $start=view('student-support.dashboard-widget',$data+['disciplineCode'=>'discipline_start'])->render();
    expect($start)->toContain('open=referral','open=appointment');
    $single=app(App\Services\DisciplineDashboard::class)->build($this->admin,1,1,$codes);
    expect($single['stats']['open'])->toBe(1)->and($single['campuses']->modelKeys())->toBe([1]);
});

it('keeps Discipline dashboard widgets within case permissions and campus academic year availability',function(){
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    DB::table('campus_academic_year_availability')->insert(['campus_id'=>2,'academic_year_id'=>1,'is_operating'=>false]);
    supportCase(['kind'=>'discipline']);
    supportCase(['kind'=>'counselling','assigned_to'=>1]);
    supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2]);
    $user=supportUser(['view','discipline']);
    $codes=['discipline_open','discipline_students','discipline_today_cases'];
    $data=app(App\Services\DisciplineDashboard::class)->build($user,1,null,$codes);
    expect($data['stats']['open'])->toBe(1)->and($data['stats']['students'])->toBe(1)->and($data['campuses']->modelKeys())->toBe([1]);
    expect($data)->not->toHaveKeys(['directory','appointments','upcomingAppointments']);
    $empty=app(App\Services\DisciplineDashboard::class)->build($user,1,2,$codes);
    expect($empty['stats']['open'])->toBe(0)->and($empty['campuses'])->toBeEmpty();
    $html=view('student-support.dashboard-widget',$empty+['disciplineCode'=>'discipline_open'])->render();
    expect($html)->toContain('No permitted campuses');
    $denied=App\Models\User::find(3);
    if($denied)expect(App\Support\DisciplineDashboardWidgets::visible($denied,'discipline_open'))->toBeFalse();
});


it('registers Discipline dashboard widgets idempotently without changing assigned layouts',function(){
    Schema::create('dashboard_widgets',function(Blueprint $t){$t->id();foreach(['name','code','type','icon','color','description','permission_code'] as $field)$t->string($field)->nullable();$t->boolean('status');$t->timestamps();});
    $migration=require database_path('migrations/2026_12_31_000001_add_discipline_dashboard_widgets.php');
    $migration->up();$migration->up();
    expect(DB::table('dashboard_widgets')->count())->toBe(12)
        ->and(DB::table('dashboard_widgets')->where('permission_code','student-discipline.view')->count())->toBe(12);
    expect(App\Support\DisciplineDashboardWidgets::visible(App\Models\User::find(2),'discipline_open'))->toBeFalse();
});

it('scopes Discipline dashboard staff cards to the selected campus',function(){
    DB::table('access_departments')->insert(['id'=>9,'name'=>'School Counselling']);
    DB::table('hrm_staff')->insert([
        ['id'=>1,'name_en'=>'Campus One Staff','department_id'=>9,'primary_campus_id'=>1],
        ['id'=>2,'name_en'=>'Campus Two Staff','department_id'=>9,'primary_campus_id'=>2],
    ]);
    $data=app(App\Services\DisciplineDashboard::class)->build($this->admin,1,1,['discipline_staff_total','discipline_staff_campuses','discipline_directory']);
    expect($data['directory']->pluck('name_en')->all())->toBe(['Campus One Staff'])->and($data['staffTotals']['total'])->toBe(1);
    $html=view('student-support.dashboard-widget',$data+['disciplineCode'=>'discipline_directory'])->render();
    expect($html)->toContain('Campus One Staff','Selected campuses')->not->toContain('Campus Two Staff');
});


it('allows campus staff to view and filter all discipline campuses only with the cross campus permission',function(){
    supportCase(['kind'=>'discipline','title'=>'Own campus discipline']);
    $foreign=supportCase(['kind'=>'discipline','campus_id'=>2,'enrollment_id'=>2,'student_key'=>2,'title'=>'Other campus discipline']);
    supportCase(['kind'=>'counselling','campus_id'=>2,'enrollment_id'=>2,'student_key'=>2,'title'=>'Confidential other campus']);
    $user=supportUser(['view','discipline','referrals','refer']);
    expect(fn()=>$this->supportController->index(supportRequest($user,['section'=>'discipline','campus_id'=>2])))->toThrow(HttpException::class);
    $user=supportUser(['view','discipline','discipline-all','referrals','refer','discipline-manage','counselling']);
    $view=$this->supportController->index(supportRequest($user,['section'=>'discipline','campus_id'=>'all','academic_year_id'=>1]));
    $data=$view->getData();
    expect($data['canFilterAllCampuses'])->toBeTrue()->and($data['campuses']->modelKeys())->toBe([1,2])->and($data['records']->total())->toBe(2);
    expect($this->service->canRead($user,$foreign))->toBeTrue();
    expect($this->service->cases($user,'wis')->pluck('title')->all())->not->toContain('Confidential other campus');
    $selected=$this->supportController->index(supportRequest($user,['section'=>'discipline','campus_id'=>2,'academic_year_id'=>1]));
    expect($selected->getData()['records']->pluck('id')->all())->toBe([$foreign->id]);
    expect($selected->getData()['referralCampus'])->toBe(1)->and($selected->getData()['permissions']['refer'])->toBeTrue();
    expect($selected->render())->toContain('data-referral-campus="1"','supportReferralModal');
    expect(SupportAccess::allows($user,'discipline-manage',2))->toBeFalse()->and(SupportAccess::allows($user,'counselling',2))->toBeFalse();
});

it('keeps campus referral creation and student lookups in assigned campuses despite cross campus viewing',function(){
    $user=supportUser(['view','discipline','discipline-all','referrals','refer']);
    $lookup=app(App\Services\StudentReferralLookup::class);
    expect($lookup->load(supportRequest($user,['academic_year_id'=>1]))['campuses']->pluck('id')->all())->toBe([1]);
    expect(fn()=>$lookup->load(supportRequest($user,['academic_year_id'=>1,'campus_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$lookup->detail(supportRequest($user,['campus_id'=>2,'enrollment_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->supportController->createCase(supportRequest($user,['campus_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>app(App\Services\StudentReferralIntake::class)->create(supportRequest($user,['campus_id'=>2]),'wis',2))->toThrow(HttpException::class);
    $own=app(App\Services\StudentReferralIntake::class)->create(supportRequest($user,referralIntakeData(['campus_id'=>1])),'wis',1);
    expect((int)$own->campus_id)->toBe(1)->and((int)$own->created_by)->toBe($user->id);
});

it('allows Central staff to add referrals across permitted campuses and still requires referral permission',function(){
    $user=supportUser(['view','discipline','referrals','refer']);
    DB::table('users')->where('id',$user->id)->update(['is_global'=>true]);$user=User::find($user->id);
    $lookup=app(App\Services\StudentReferralLookup::class);
    expect($lookup->load(supportRequest($user,['academic_year_id'=>1]))['campuses']->pluck('id')->all())->toBe([1,2]);
    $case=app(App\Services\StudentReferralIntake::class)->create(supportRequest($user,referralIntakeData(['campus_id'=>2,'enrollment_id'=>2])),'wis',2);
    expect((int)$case->campus_id)->toBe(2)->and((int)$case->created_by)->toBe($user->id);
    $id=DB::table('access_permissions')->where('code','student-discipline.refer')->value('id');
    DB::table('access_user_permission_overrides')->where('user_id',$user->id)->where('permission_id',$id)->delete();
    expect(fn()=>$lookup->load(supportRequest(User::find($user->id),['academic_year_id'=>1])))->toThrow(HttpException::class);
});
