<?php

use App\Models\User;
use App\Support\{HelpCenter,G9NationalExamPermissions};
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function(){
    $this->withoutVite();
    createG12NationalSchema();G9NationalExamPermissions::register();
    foreach(\App\Support\AcademicReportPermissions::catalog() as $permission)\App\Models\Permission::firstOrCreate(['code'=>$permission['code']],$permission);
    \App\Models\Permission::firstOrCreate(['code'=>'reports.view'],['module'=>'reports','action'=>'view','name'=>'View Reports']);
    foreach(['students.search.view','students.enrollment.view','placement-tests.view','summer-school.view','families.view','students.promotion.view','students.transfer.view','students.graduation.view','student-reentry.view','student-id-card-qr.view','student-documents.view','student-skipping-grade.view','western-scholarship.view','student-data-transfer.view'] as $code)\App\Models\Permission::firstOrCreate(['code'=>$code],['module'=>explode('.',$code)[0],'action'=>substr($code,strpos($code,'.')+1),'name'=>$code]);
    foreach(\App\Support\AttendancePermissions::catalog() as $action=>$name)\App\Models\Permission::firstOrCreate(['code'=>'attendance.'.$action],['module'=>'attendance','action'=>$action,'name'=>$name]);
    foreach(['administrator.view','settings.manage','settings.view','classes.view','branding.view','database-backups.view','users.view'] as $code)\App\Models\Permission::firstOrCreate(['code'=>$code],['module'=>explode('.',$code)[0],'action'=>explode('.',$code)[1],'name'=>$code]);
    \Illuminate\Support\Facades\Schema::table('users',fn($table)=>$table->timestamp('last_seen_at')->nullable());
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
});

it('requires authentication for help and individual articles',function(){
    $this->get('/help')->assertRedirect();
    $this->get('/help/g9-certificates')->assertRedirect();
    $this->get('/help/profile-passkeys')->assertRedirect();
});

it('provides a GEP help center with searchable student guides and workspace-safe links',function(){
    $this->actingAs(User::find(1))->withSession(['selected_program'=>'gep']);
    $this->get('/help')->assertOk()->assertSee('GEP Help Center')->assertSee('GEP Student Help Guide')->assertDontSee('G9 National Exams');
    $this->get('/help?q=Unpaid&category=gep-students')->assertOk()->assertSee('Use GEP Stu. Enrollment')->assertDontSee('Use GEP Stu. Transfer');
    $this->get('/help/gep-students-enrollment')->assertOk()->assertSee('Payment Status')->assertSee(route('gep.students.section',['studentSection'=>'enrollment']),false);
    $this->get('/help/gep-students-help-guide')->assertOk()->assertSee('Confirm All')->assertSee('L12')->assertSee('QR Code');
    $this->get('/help/g9-certificates')->assertNotFound();
    $this->get('/help?category=gep-attendance')->assertOk()->assertSee('Record GEP daily attendance');
});

it('explains GEP list level selection and separate class printing',function($section){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-'.$section)->assertOk()
        ->assertSee('All levels')->assertSee('All classes')->assertSee('26 students')
        ->assertSee('Each class starts on a separate page')
        ->assertSee(route('gep.reports.section',['reportSection'=>$section]),false);
})->with(['student-list','student-contact-list']);

it('documents GEP detail statistics and its campus and dropout scope',function(){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-student-statistics-detail')->assertOk()
        ->assertSee('All campuses')->assertSee('Cumulative Drop-Out')->assertSee('Paid / Unpaid')
        ->assertSee(route('gep.reports.section',['reportSection'=>'student-statistics-detail']),false);
});

it('documents GEP summary levels and new-student counts',function(){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-student-statistics')->assertOk()
        ->assertSee('Level Order')->assertSee('Grand Total')->assertSee('New:')
        ->assertSee(route('gep.reports.section',['reportSection'=>'student-statistics']),false);
});

it('documents GEP photo sheet sizes and actual-size printing',function(){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-student-photos')->assertOk()->assertSee('4×6')->assertSee('3×4')
        ->assertSee('Actual Size')->assertSee(route('gep.reports.section',['reportSection'=>'student-photos']),false);
});

it('documents GEP certificate settings and portrait printing',function(){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-graduated-certificates')->assertOk()->assertSee('A4 portrait')->assertSee('Assign Certificate Numbers')->assertSee(route('gep.reports.section',['reportSection'=>'graduated-certificates']),false);
});

it('documents GEP custom column ordering and Excel export',function(){
    $this->actingAs(User::find(1));
    $this->get('/help/gep-reports-customize-student-list')->assertOk()->assertSee('Family')
        ->assertSee('Excel')->assertSee('All campuses')
        ->assertSee(route('gep.reports.section',['reportSection'=>'customize-student-list']),false);
});

it('documents every Academic Reports tab with a matching direct link',function(){
    $user=User::find(1);$this->actingAs($user);
    $before=DB::table('access_permissions')->count();
    $articles=collect(app(HelpCenter::class)->articles($user))->where('category','academic-reports');
    expect($articles)->toHaveCount(count(\App\Support\AcademicReportPermissions::REPORTS)+1);
    $this->get('/help?category=academic-reports')->assertOk()->assertSee('Find the right Academic Report')->assertSee('Use G12 Certificate (WIS)');
    foreach(\App\Support\AcademicReportPermissions::REPORTS as $type=>$report){
        $article=$articles['reports-'.$type];
        expect($article['action'])->toBe($type)->and($article['route_params'])->toBe(['type'=>$type]);
        $this->get('/help/'.$article['slug'])->assertOk()->assertSee(route('reports.index',['type'=>$type]),false);
    }
    $this->get('/help?q=transcript&category=academic-reports')->assertOk()->assertSee('Use Stu. Transcript Book');
    $this->get('/help/reports-g12-certificate-wis')->assertOk()->assertSee('Confirm Pass')->assertSee('voided');
    $this->get('/help/reports-student-id-books-moeys')->assertOk()->assertSee('00001');
    expect(DB::table('access_permissions')->count())->toBe($before)
        ->and(file_get_contents(resource_path('views/reports/index.blade.php')))->toContain("route('help.show','reports-'.".'$type)');
});

it('requires Reports menu and individual tab permission for Academic Reports guides',function(){
    $user=User::find(2);$this->actingAs($user);
    $this->get('/help/reports-workflow')->assertNotFound();
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','reports.student-list.view')->value('id'),'allowed'=>true]);
    $this->get('/help/reports-student-list')->assertNotFound();
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','reports.view')->value('id'),'allowed'=>true]);
    $this->get('/help?category=academic-reports')->assertOk()->assertSee('Find the right Academic Report')->assertSee('Use Student List')->assertDontSee('Use G12 Certificate (WIS)');
    $this->get('/help/reports-workflow')->assertOk();
    $this->get('/help/reports-student-list')->assertOk();
    $this->get('/help/reports-score-list')->assertNotFound();
    expect(collect(app(HelpCenter::class)->articles($user))->where('category','academic-reports'))->toHaveCount(2);
});

it('offers My Profile guides to signed-in users without administrator or Settings permissions',function(){
    $user=User::find(2);$this->actingAs($user);$before=DB::table('access_permissions')->count();
    $articles=collect(app(HelpCenter::class)->articles($user))->where('category','profile');
    expect($articles)->toHaveCount(5);
    $this->get('/help?category=profile')->assertOk()->assertSee('Find your way around My Profile')->assertSee('Set up face or passkey login')->assertDontSee('Manage academic years and Summer periods');
    foreach($articles as $article)$this->get('/help/'.$article['slug'])->assertOk()->assertSee(route('profile'),false);
    $this->get('/help?q=passkey&category=profile')->assertOk()->assertSee('Set up face or passkey login');
    $this->get('/help/profile-name-card')->assertOk()->assertSee('the current QR code and link will stop working');
    $this->get('/help/profile-edit')->assertOk()->assertSee('Save changes')->assertSee('read-only');
    $this->get('/help/settings-workflow')->assertNotFound();
    expect(DB::table('access_permissions')->count())->toBe($before)
        ->and(file_get_contents(resource_path('views/profile.blade.php')))->toContain("route('help.index',['category'=>'profile'])");
});

it('documents the Settings overview and every visible submenu with valid page links',function(){
    $this->actingAs(User::find(1));$help=app(HelpCenter::class);
    $articles=collect($help->articles(User::find(1)))->where('category','settings');
    expect($articles)->toHaveCount(13);
    $before=DB::table('access_permissions')->count();
    $this->get('/help?category=settings')->assertOk()->assertSee('Find the right Settings page')->assertSee('Configure student document types')->assertDontSee('G12 national examination workflow');
    foreach($articles as $article){$response=$this->get('/help/'.$article['slug'])->assertOk();if($article['route'])$response->assertSee(route($article['route']),false);}
    $this->get('/help?q=Summer&category=settings')->assertOk()->assertSee('Manage academic years and Summer periods');
    $this->get('/help/settings-academic-years')->assertOk()->assertSee('Mark Finished');
    expect(DB::table('access_permissions')->count())->toBe($before)
        ->and(file_get_contents(resource_path('views/layouts/partials/sidebar.blade.php')))->toContain("route('help.index',['category'=>'settings'])");
});

it('requires both Settings menu and submenu access for restricted configuration guides',function(){
    $user=User::find(2);$this->actingAs($user);$help=app(HelpCenter::class);
    $this->get('/help/settings-workflow')->assertNotFound();
    $this->get('/help/settings-classes')->assertNotFound();
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','classes.view')->value('id'),'allowed'=>true]);
    $this->get('/help/settings-classes')->assertNotFound();
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','settings.view')->value('id'),'allowed'=>true]);
    $this->get('/help?category=settings')->assertOk()->assertSee('Find the right Settings page')->assertSee('Maintain classes for student placement')->assertDontSee('Manage academic years and Summer periods');
    $this->get('/help/settings-classes')->assertOk();
    $this->get('/help/settings-school-information')->assertNotFound();
    $this->get('/help/settings-document-types')->assertNotFound();
});

it('serves reviewed articles and searchable Khmer content without changing records',function(){
    $this->actingAs(User::find(1));
    $before=DB::table('access_permissions')->count();
    $this->get('/help')->assertOk()->assertSee('How can we help?')->assertSee('Print and track certificates and student receipt');
    $this->get('/help?q=WebP&category=g9')->assertOk()->assertSee('Print and track certificates and student receipt')->assertDontSee('Assign the end-of-year average');
    $this->get('/help?q=batch&category=g9')->assertOk()->assertSee('Print and track certificates and student receipt');
    $this->get('/help/g9-certificates')->assertOk()->assertSee('Print certificates using filters')->assertSee('Print Certificates')->assertSee('across all list pages');
    $this->get('/help?q='.urlencode('ការិយាល័យសិក្សា'))->assertOk()->assertSee('Print and export G9 result reports');
    $this->get('/help?q=zzzz-no-match')->assertOk()->assertSee('No guides found');
    $this->get('/help/g9-settings')->assertOk()->assertSee('DoEYS Result Issue Date')->assertSee('August 12, 2026')->assertSee('Open page');
    $this->get('/help/not-a-guide')->assertNotFound();
    expect(DB::table('access_permissions')->count())->toBe($before);
});

it('limits the catalog search and direct links to the users existing module permissions',function(){
    $this->actingAs(User::find(2));
    $this->get('/help')->assertOk()->assertSee('Get started with the school system')->assertDontSee('G9 examination workflow');
    $this->get('/help/g9-certificates')->assertNotFound();
    foreach(['view','results'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.'.$action)->value('id'),'allowed'=>true]);
    $this->get('/help?category=g9')->assertOk()->assertSee('Explore results, graphs, and statistics')->assertDontSee('Generate certificate numbers safely');
    $this->get('/help/g9-results')->assertOk();
    $this->get('/help/g9-certificate-numbers')->assertNotFound();
});

it('validates filters and renders all catalog documents with safe markdown',function(){
    $this->actingAs(User::find(1));
    $controller=app(\App\Http\Controllers\HelpCenterController::class);
    expect(fn()=>$controller->index(g12Request(User::find(1),['category'=>'invalid']),app(HelpCenter::class)))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$controller->index(g12Request(User::find(1),['q'=>str_repeat('x',201)]),app(HelpCenter::class)))->toThrow(\Illuminate\Validation\ValidationException::class);
    $help=app(HelpCenter::class);
    foreach($help->articles(User::find(1)) as $article){
        expect($article['body'])->not->toBeEmpty();
        $this->get('/help/'.$article['slug'])->assertOk()->assertSee($article['title']);
        if(getenv('HELP_CENTER_QA')){
            $folder=storage_path('app/testing/help-center');if(!is_dir($folder))mkdir($folder,0755,true);
            file_put_contents($folder.'/'.$article['slug'].'.html',$this->get('/help/'.$article['slug'])->getContent());
        }
    }
    expect($help->render('<script>alert(1)</script> [unsafe](javascript:alert(1))'))->not->toContain('<script','href="javascript:');
    if(getenv('HELP_CENTER_QA'))file_put_contents(storage_path('app/testing/help-center/index.html'),$this->get('/help')->getContent());
});

it('keeps G12 help separate from G9 permissions and links to the correct module',function(){
    $this->actingAs(User::find(1));
    $this->get('/help?category=g12')->assertOk()->assertSee('G12 national examination workflow')->assertDontSee('G9 examination workflow');
    $this->get('/help/g12-certificates')->assertOk()->assertSee(route('g12-national-exams.certificates'),false)->assertSee('Student-Signed Receipt');
    $this->get('/help?q=OCR&category=g12')->assertOk()->assertSee('Scan and review MoEYS result images');
    $this->actingAs(User::find(2));
    $this->get('/help/g12-certificates')->assertNotFound();
    foreach(['view','certificates'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g12-national-exams.'.$action)->value('id'),'allowed'=>true]);
    $this->get('/help?category=g12')->assertOk()->assertSee('Track G12 certificates and collection')->assertDontSee('Scan and review MoEYS result images');
    $this->get('/help/g12-certificates')->assertOk();
    $this->get('/help/g9-certificates')->assertNotFound();
    $this->get('/help/g12-ocr')->assertNotFound();
});

it('filters Attendance guides by the appropriate workspace and report tab permissions',function(){
    $this->actingAs(User::find(1));
    $this->get('/help?category=attendance')->assertOk()->assertSee('Record admin daily attendance')->assertDontSee('G12 national examination workflow');
    $this->get('/help/attendance-daily')->assertOk()->assertSee(route('attendance.admin-daily'),false)->assertSee('P — Apply to Blank');
    $this->get('/help?q='.urlencode('ច្បាប់').'&category=attendance')->assertOk()->assertSee('Record and manage approved student leave');
    $this->actingAs(User::find(2));
    $this->get('/help/attendance-daily')->assertNotFound();
    foreach(['view','daily'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','attendance.'.$action)->value('id'),'allowed'=>true]);
    $this->get('/help?category=attendance')->assertOk()->assertSee('Record admin daily attendance')->assertDontSee('Configure school days and public holidays');
    $this->get('/help/attendance-daily')->assertOk();
    $this->get('/help/attendance-statistics')->assertNotFound();
    $this->get('/help/g12-records')->assertNotFound();
});

it('protects administrator guides and keeps super administrator tools restricted',function(){
    $this->actingAs(User::find(1));
    $this->get('/help?category=administrator')->assertOk()->assertSee('Create and maintain user accounts')->assertDontSee('Record admin daily attendance');
    $this->get('/help/admin-role-permissions')->assertOk()->assertSee(route('access-management.index'),false)->assertSee('Save Role Permissions');
    $this->get('/help?q=SQL&category=administrator')->assertOk()->assertSee('Create and download database backups');
    $this->actingAs(User::find(2));
    $this->get('/help/admin-role-permissions')->assertNotFound();
    foreach(['administrator.view','settings.manage','users.view'] as $code)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code',$code)->value('id'),'allowed'=>true]);
    $this->get('/help/admin-role-permissions')->assertOk();
    $this->get('/help/admin-backups')->assertOk();
    $this->get('/help/admin-users')->assertNotFound();
    $this->get('/help/admin-roles')->assertNotFound();
    $this->get('/help/admin-dashboards')->assertNotFound();
    $this->get('/help/admin-branding')->assertNotFound();
});

it('covers every Student submenu and restricts its guides to workspace permissions',function(){
    $this->actingAs(User::find(1));
    $articles=app(HelpCenter::class)->articles(User::find(1));
    expect(collect($articles)->where('category','students'))->toHaveCount(16);
    $this->get('/help?category=students')->assertOk()->assertSee('Find the right Student workspace')->assertSee('Import and export student CSV data')->assertDontSee('G12 national examination workflow');
    $this->get('/help/students-enrollment')->assertOk()->assertSee(route('studentEnrollment.index'),false);
    $this->get('/help?q=CSV&category=students')->assertOk()->assertSee('Import and export student CSV data');
    $this->actingAs(User::find(2));
    $this->get('/help/students-enrollment')->assertNotFound();
    foreach(['students.view','students.enrollment.view','summer-school.view','student-skipping-grade.view'] as $code)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code',$code)->value('id'),'allowed'=>true]);
    $this->get('/help?category=students')->assertOk()->assertSee('Register and manage student enrollment')->assertSee('Register Summer School students')->assertDontSee('Run a student placement test');
    $this->get('/help/students-enrollment')->assertOk();
    $this->get('/help/students-summer')->assertOk();
    $this->get('/help/students-skipping')->assertOk();
    $this->get('/help/students-placement')->assertNotFound();
    $this->get('/help/students-data-transfer')->assertNotFound();
});

it('provides searchable Discipline and Counselling guides with direct page links in WIS and GEP',function(){
    $this->actingAs(User::find(1));
    $articles=collect(app(HelpCenter::class)->articles(User::find(1)))->where('category','student-support');
    expect($articles)->toHaveCount(10);
    $this->get('/help?category=student-support')->assertOk()->assertSee('Discipline &amp; Counselling Help Guide',false)->assertSee('Configure Settings &amp; Availability',false);
    foreach($articles as $article){
        $this->get('/help/'.$article['slug'])->assertOk()->assertSee(route('student-discipline.index',$article['route_params']),false);
        expect($article['route_prefix'])->toBe('')->and($article['body'])->not->toBeEmpty();
    }
    $this->get('/help?q=co-hosts&category=student-support')->assertOk()->assertSee('Book and manage appointments')->assertDontSee('Manage Discipline Cases');
    $this->withSession(['selected_program'=>'gep'])->get('/help?category=student-support')->assertOk()->assertSee('GEP Help Center')->assertSee('Discipline &amp; Counselling Help Guide',false);
    $this->get('/help/discipline-guide')->assertOk()->assertSee('active academic year')->assertSee('All campuses');
});

it('restricts student support help articles by module and section permissions',function(){
    foreach(\App\Support\StudentSupportPermissions::ACTIONS as $action=>$name)\App\Models\Permission::firstOrCreate(['code'=>'student-discipline.'.$action],['module'=>'student-discipline','action'=>$action,'name'=>$name]);
    $user=User::find(2);$this->actingAs($user);
    $this->get('/help/discipline-guide')->assertNotFound();
    $this->get('/help/discipline-cases')->assertNotFound();
    $grant=function($action){DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','student-discipline.'.$action)->value('id'),'allowed'=>true]);};
    $grant('view');
    $this->get('/help/discipline-guide')->assertOk();
    $this->get('/help/discipline-settings')->assertOk();
    $this->get('/help/discipline-cases')->assertNotFound();
    $grant('discipline');
    $this->get('/help/discipline-cases')->assertOk();
    $this->get('/help/discipline-counselling')->assertNotFound();
    $this->get('/help/discipline-reports')->assertNotFound();
});
