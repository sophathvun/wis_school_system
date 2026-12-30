<?php
require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

use App\Http\Controllers\StudentCouncilController;
use App\Support\ProgramWorkspace;
use Illuminate\Support\Facades\DB;

beforeEach(function(){
    createG9ExamLanguageSchema($this);ProgramWorkspace::registerMissing();
    (require database_path('migrations/2026_12_30_000002_add_student_council_permission.php'))->up();
    (require database_path('migrations/2026_12_30_000003_create_student_council_members.php'))->up();
    (require database_path('migrations/2026_12_30_000004_create_student_council_positions.php'))->up();
    (require database_path('migrations/2026_12_30_000005_add_student_council_report_permissions.php'))->up();
    view()->share('errors',new \Illuminate\Support\ViewErrorBag);
    $this->actingAs($this->admin)->withoutVite();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
});

it('provides the three Student Council pages with a member workspace',function(){
    foreach(['students','certificates','settings'] as $tab){
        $request=g12Request($this->admin,['tab'=>$tab],'/students/council');$request->session()->put('selected_program','wis');
        $view=app(StudentCouncilController::class)->index($request);
        expect($view->getData()['activeTab'])->toBe($tab);
        $html=$view->render();
        expect($html)->toContain('Stu. Council Member','Stu. Certificates','Settings','data-council-toggle','council-navigation');
        if($tab==='students'){
            expect($html)->toContain('data-council-member-form','modal-dialog','Add New Member','data-bs-dismiss="modal"')->not->toContain('data-council-form-toggle');
            file_put_contents(storage_path('app/private/student-council-check.html'),$html);
        }
        if($tab==='settings')file_put_contents(storage_path('app/private/student-council-settings-check.html'),$html);
    }
});

it('manages ordered bilingual leadership positions with status permissions and concurrency checks',function(){
    $controller=app(StudentCouncilController::class);
    $data=['name_en'=>'President','name_kh'=>'ប្រធាន','sort_order'=>2,'is_active'=>1];
    $controller->storePosition(councilRequest($this->admin,$data));$position=\App\Models\StudentCouncilPosition::firstOrFail();
    expect($position->name_kh)->toBe('ប្រធាន')->and($position->is_active)->toBeTrue();
    expect(fn()=>$controller->storePosition(councilRequest($this->admin,$data)))->toThrow(\Illuminate\Validation\ValidationException::class);
    $controller->storePosition(councilRequest($this->admin,['name_en'=>'Secretary','sort_order'=>1,'is_active'=>0]));
    $view=$controller->index(councilRequest($this->admin,['tab'=>'settings']));
    expect($view->getData()['positionList']->pluck('name_en')->all())->toBe(['Secretary','President']);
    expect($view->getData()['memberPositions']->pluck('name_en')->all())->toBe(['President']);
    $html=$view->render();expect($html)->toContain('Leadership Position (English)','Leadership Position (Khmer)','data-council-position-edit','role="switch"','ប្រធាន');
    file_put_contents(storage_path('app/private/student-council-settings-check.html'),$html);
    $controller->updatePosition(councilRequest($this->admin,$data+['version'=>1]),$position);
    expect($position->fresh()->version)->toBe(2);
    expect(fn()=>$controller->togglePosition(councilRequest($this->admin,['version'=>1,'is_active'=>0]),$position))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $controller->togglePosition(councilRequest($this->admin,['version'=>2,'is_active'=>0]),$position);
    expect($position->fresh()->is_active)->toBeFalse();
    $user=councilUser(['view']);
    expect(fn()=>$controller->storePosition(councilRequest($user,$data)))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($controller->index(councilRequest($user,['tab'=>'settings']))->getData()['canManagePositions'])->toBeFalse();
    $controller->destroyPosition(councilRequest($this->admin,['version'=>3]),$position);
    expect($position->fresh()->trashed())->toBeTrue();
});

it('rejects invalid Student Council tabs and access from the GEP workspace',function(){
    $request=g12Request($this->admin,['tab'=>'invalid'],'/students/council');$request->session()->put('selected_program','wis');
    expect(fn()=>app(StudentCouncilController::class)->index($request))->toThrow(\Illuminate\Validation\ValidationException::class);
    $request=g12Request($this->admin,[],'/students/council');$request->session()->put('selected_program','gep');
    expect(fn()=>app(StudentCouncilController::class)->index($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('protects Student Council with authentication and its view permission',function(){
    $route=app('router')->getRoutes()->getByName('student-council.index');
    expect($route->gatherMiddleware())->toContain('auth','campus.context','permission:student-council.view');
});

function councilRequest($user,array $data=[]){$request=g12Request($user,$data,'/students/council');$request->session()->put('selected_program','wis');return $request;}
function councilMember(array $data=[]){return \App\Models\StudentCouncilMember::create(array_replace(['enrollment_id'=>1,'leadership_position'=>'President','service_from'=>'2026-09-01','service_to'=>'2027-08-31','status'=>'active'],$data));}
function councilUser(array $actions){foreach(['program-workspaces.view','program-workspaces.wis.view'] as $code)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code',$code)->value('id'),'allowed'=>true]);foreach($actions as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','student-council.'.$action)->value('id'),'allowed'=>true]);return \App\Models\User::find(2);}

it('filters Council members by year campus position and student and renders placement details',function(){
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    DB::table('tb_student')->where('id',1)->update(['full_name_kh'=>'ឈ្មោះសិស្ស','photo_path'=>'students/photo.jpg']);
    $first=councilMember();councilMember(['enrollment_id'=>2,'leadership_position'=>'Secretary']);councilMember(['enrollment_id'=>4,'leadership_position'=>'Vice President']);
    $controller=app(StudentCouncilController::class);
    $view=$controller->index(councilRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'leadership_position'=>'President','student_id'=>1]));
    expect($view->getData()['members']->pluck('id')->all())->toBe([$first->id]);
    $html=$view->render();expect($html)->toContain('BCH - 9A - III','Leadership Position','Period of Service','data-council-edit','data-council-delete','students/photo.jpg','ឈ្មោះសិស្ស','data-council-student-card','data-council-card-year');
    expect($controller->index(councilRequest($this->admin,['academic_year_id'=>2]))->getData()['members']->total())->toBe(1);
    file_put_contents(storage_path('app/private/student-council-members-check.html'),$html);
});

it('creates updates and soft deletes Council memberships with validated service periods',function(){
    foreach(['President','Vice President'] as $name)\App\Models\StudentCouncilPosition::create(['name_en'=>$name,'is_active'=>true]);
    $controller=app(StudentCouncilController::class);
    $data=['academic_year_id'=>1,'campus_id'=>1,'enrollment_id'=>1,'leadership_position'=>'President','service_from'=>'2026-09-01','service_to'=>'2027-08-31','status'=>'active'];
    $controller->store(councilRequest($this->admin,$data));$member=\App\Models\StudentCouncilMember::firstOrFail();
    expect($member->created_by)->toBe($this->admin->id);
    $controller->update(councilRequest($this->admin,array_replace($data,['version'=>1,'leadership_position'=>'Vice President','status'=>'completed'])),$member);
    expect($member->fresh()->leadership_position)->toBe('Vice President')->and($member->fresh()->version)->toBe(2)->and($member->fresh()->status)->toBe('completed');
    expect(fn()=>$controller->update(councilRequest($this->admin,$data+['version'=>1]),$member->fresh()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$controller->store(councilRequest($this->admin,array_replace($data,['service_to'=>'2025-01-01']))))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$controller->store(councilRequest($this->admin,array_replace($data,['academic_year_id'=>2]))))->toThrow(\Illuminate\Validation\ValidationException::class);
    $controller->destroy(councilRequest($this->admin,['version'=>2]),$member->fresh());
    expect(\App\Models\StudentCouncilMember::count())->toBe(0)->and(\App\Models\StudentCouncilMember::withTrashed()->count())->toBe(1);
});

it('scopes filter options by year and students by campus independently of leadership position',function(){
    \Illuminate\Support\Facades\Schema::create('campus_academic_year_availability',function(\Illuminate\Database\Schema\Blueprint $table){$table->integer('campus_id');$table->integer('academic_year_id');$table->boolean('is_operating');});
    DB::table('campus_academic_year_availability')->insert(['campus_id'=>2,'academic_year_id'=>2,'is_operating'=>false]);
    councilMember();councilMember(['enrollment_id'=>2,'leadership_position'=>'Secretary']);councilMember(['enrollment_id'=>3,'leadership_position'=>'Treasurer']);councilMember(['enrollment_id'=>4,'leadership_position'=>'Past President']);
    $controller=app(StudentCouncilController::class);
    $all=$controller->index(councilRequest($this->admin,['academic_year_id'=>1]))->getData();
    expect($all['members']->total())->toBe(3)->and($all['students']->pluck('id')->sort()->values()->all())->toBe([1,2,3])->and($all['positions']->all())->toBe(['President','Secretary','Treasurer']);
    $campus=$controller->index(councilRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'leadership_position'=>'President']))->getData();
    expect($campus['students']->pluck('id')->sort()->values()->all())->toBe([1,3])->and($campus['positions']->all())->toBe(['President','Secretary','Treasurer'])->and($campus['members']->total())->toBe(1);
    $past=$controller->index(councilRequest($this->admin,['academic_year_id'=>2]));$data=$past->getData();
    expect($data['campuses']->pluck('id')->all())->not->toContain(2);
    expect($data['positions']->all())->toBe(['Past President'])->and($data['students']->pluck('id')->all())->toBe([4]);
    expect($past->render())->not->toContain('Apply Filters','>Reset</a>');
});

it('derives campus representation from the members own enrollment',function(){
    $member=councilMember(['leadership_position'=>'Campus Representative']);
    expect($member->represented_campus)->toBe('BCH');
    $other=councilMember(['enrollment_id'=>2,'leadership_position'=>'Campus Representative']);
    expect($other->represented_campus)->not->toBe('BCH');
    $html=app(StudentCouncilController::class)->index(councilRequest($this->admin))->render();
    expect($html)->toContain('Campus Representative [BCH]','ដំណាងសាខា (','data-council-representation');
    $ordinary=councilMember(['leadership_position'=>'President']);expect($ordinary->represented_campus)->toBeNull();
});

it('derives the class monitor placement from the selected enrollment',function(){
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    $member=councilMember(['leadership_position'=>'Class Monitor']);
    expect($member->monitored_class)->toBe('BCH - 9A - III');
    $html=app(StudentCouncilController::class)->index(councilRequest($this->admin))->render();
    expect($html)->toContain('Class Monitor [BCH - 9A - III]');
    $other=councilMember(['enrollment_id'=>2,'leadership_position'=>'Class Monitor']);
    expect($other->monitored_class)->not->toBe('BCH - 9A - III');
    expect(councilMember()->monitored_class)->toBeNull();
});

it('exports all filtered leadership members with bilingual names Logo 1 photos and service dates',function(){
    \Illuminate\Support\Facades\Storage::fake('public');
    foreach(['council-logo.png'=>[240,80,'WIS'],'council-photo.png'=>[90,120,'STUDENT']] as $path=>[$width,$height,$label]){
        $image=imagecreatetruecolor($width,$height);$background=imagecolorallocate($image,230,240,250);imagefill($image,0,0,$background);$ink=imagecolorallocate($image,41,57,89);imagestring($image,5,10,20,$label,$ink);ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);\Illuminate\Support\Facades\Storage::disk('public')->put($path,$bytes);
    }
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'council-logo.png']);
    DB::table('tb_student')->where('id',1)->update(['full_name_kh'=>'សិស្ស សាកល្បង','photo_path'=>'council-photo.png']);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    \App\Models\StudentCouncilPosition::create(['name_en'=>'President','name_kh'=>'ប្រធាន','is_active'=>true]);
    for($i=0;$i<22;$i++)councilMember();councilMember(['enrollment_id'=>2]);councilMember(['enrollment_id'=>4]);
    $controller=app(StudentCouncilController::class);$filter=['academic_year_id'=>1,'campus_id'=>1,'leadership_position'=>'President'];
    $response=$controller->index(councilRequest($this->admin,$filter+['format'=>'print']));$html=$response->getContent();
    expect($html)->toContain(\App\Support\StudentCouncilMemberReport::TITLE_KH,'School Logo 1','សិស្ស សាកល្បង','ប្រធាន','9A-III','From: 01-Sep-2026','To: 31-Aug-2027','Total: 22 member(s)')->not->toContain('Student 2');
    file_put_contents(storage_path('app/private/student-council-report-check.html'),$html);
    $excel=$controller->index(councilRequest($this->admin,$filter+['format'=>'excel']));$path=storage_path('app/private/student-council-report.xlsx');file_put_contents($path,$excel->getContent());
    $zip=new \ZipArchive;expect($zip->open($path))->toBeTrue();$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->toContain('Student Information','សិស្ស សាកល្បង','ប្រធាន','From: 01-Sep-2026','A29','A7:E29')->not->toContain('Student 2');
    expect($zip->getFromName('xl/drawings/drawing1.xml'))->toContain('School Logo 1','Student photo 22');
    for($i=0;$i<$zip->numFiles;$i++){$name=$zip->getNameIndex($i);if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();}$zip->close();
    $pdf=$controller->index(councilRequest($this->admin,$filter+['format'=>'pdf']));expect($pdf->headers->get('Content-Type'))->toBe('application/pdf');expect($pdf->getContent())->toStartWith('%PDF-');file_put_contents(storage_path('app/private/student-council-report.pdf'),$pdf->getContent());
});

it('requires report permissions and limits exported campuses to the users grants',function(){
    councilMember();councilMember(['enrollment_id'=>2]);$controller=app(StudentCouncilController::class);$user=councilUser(['view']);
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$controller->index(councilRequest($user,['format'=>$format])))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    foreach(['print','export'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','student-council.'.$action)->value('id'),'allowed'=>true]);
    $user=\App\Models\User::find(2);$user->beginAccessRequest();
    $html=$controller->index(councilRequest($user,['format'=>'print']))->getContent();expect($html)->toContain('Total: 1 member(s)')->not->toContain('Student 2');
    expect(fn()=>$controller->index(councilRequest($user,['format'=>'print','campus_id'=>2])))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('orders members and reports by position order campus and numeric grade before pagination',function(){
    \App\Models\StudentCouncilPosition::create(['name_en'=>'President','sort_order'=>2]);
    \App\Models\StudentCouncilPosition::create(['name_en'=>'Secretary','sort_order'=>1]);
    $expected=[];
    foreach(range(1,12) as $grade)DB::table('tb_grade')->insert(['id'=>100+$grade,'grade'=>'Grade '.$grade,'grade_short_name'=>'G'.$grade]);
    foreach([1,2] as $campus){
        foreach(array_reverse(range(1,12)) as $grade){
            // Deliberately use IDs unrelated to the desired academic order.
            $enrollment=DB::table('tb_student_enrollment')->insertGetId(['student_id'=>1,'campus_id'=>$campus,'grade_id'=>100+$grade,'academic_year_id'=>1,'class_id'=>1]);
            $expected[$campus][$grade]=councilMember(['enrollment_id'=>$enrollment])->id;
        }
        ksort($expected[$campus]);
    }
    $first=councilMember(['enrollment_id'=>2,'leadership_position'=>'Secretary']);
    $ordered=[$first->id,...array_values($expected[1]),...array_values($expected[2])];
    $view=app(StudentCouncilController::class)->index(councilRequest($this->admin));
    expect($view->getData()['members']->pluck('id')->all())->toBe(array_slice($ordered,0,20))->and($view->getData()['members']->total())->toBe(25);
    $html=app(StudentCouncilController::class)->index(councilRequest($this->admin,['format'=>'print']))->getContent();
    expect(strpos($html,'2A'))->toBeLessThan(strpos($html,'10A'));
});

it('scopes Council lists lookups and mutations to granted campuses and action permissions',function(){
    $local=councilMember();$other=councilMember(['enrollment_id'=>2]);$user=councilUser(['view']);$controller=app(StudentCouncilController::class);
    expect($controller->index(councilRequest($user))->getData()['members']->pluck('id')->all())->toBe([$local->id]);
    expect(fn()=>$controller->index(councilRequest($user,['campus_id'=>2])))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$controller->destroy(councilRequest($user,['version'=>1]),$local))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$controller->students(councilRequest($user,['academic_year_id'=>1,'campus_id'=>1])))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    foreach(['create','update','delete'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','student-council.'.$action)->value('id'),'allowed'=>true]);
    $user=\App\Models\User::find(2);$user->beginAccessRequest();
    expect(fn()=>$controller->destroy(councilRequest($user,['version'=>1]),$other))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->admin->beginAccessRequest();
    $rows=$controller->students(councilRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'q'=>'00123']))->getData(true);
    expect(array_column($rows,'id'))->toBe([1]);
    expect($rows[0])->toHaveKeys(['student_id','name_kh','name_en','photo_url','academic_year','placement']);
    expect($rows[0]['academic_year'])->toBe('2026-2027')->and($rows[0]['placement'])->toBe('BCH - 9A');
    $selected=$controller->students(councilRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'q'=>'no match','selected_id'=>1]))->getData(true);
    expect(array_column($selected,'id'))->toBe([1]);
    $outside=$controller->students(councilRequest($this->admin,['academic_year_id'=>1,'campus_id'=>1,'q'=>'no match','selected_id'=>2]))->getData(true);
    expect($outside)->toBe([]);
});
