<?php

use App\Http\Controllers\WmiManagementController;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(true);
    $this->withoutVite();
    (require database_path('migrations/2026_11_18_000002_create_wmi_years.php'))->up();
    (require database_path('migrations/2026_11_18_000003_create_wmi_exam_centers.php'))->up();
    (require database_path('migrations/2026_07_31_000001_create_location_tables.php'))->up();
    (require database_path('migrations/2026_11_18_000004_create_wmi_schools.php'))->up();
    (require base_path('tests/Fixtures/wmi-enrollment-schema.php'))();
    (require database_path('migrations/2026_11_18_000006_create_wmi_registrations.php'))->up();
    (require database_path('migrations/2026_12_22_000001_create_wmi_scores.php'))->up();
    (require database_path('migrations/2026_12_23_000001_add_attendance_to_wmi_scores.php'))->up();
    \Illuminate\Support\Facades\Schema::create('access_permissions',function(\Illuminate\Database\Schema\Blueprint $t){$t->id();$t->string('code')->unique();$t->string('module');$t->string('action');$t->string('name');$t->timestamps();});
    (require database_path('migrations/2026_12_22_000002_create_wmi_awards.php'))->up();
    (require database_path('migrations/2026_12_22_000003_add_wmi_award_sort_order.php'))->up();
    (require database_path('migrations/2026_12_22_000004_link_wmi_scoring_awards.php'))->up();
    (require database_path('migrations/2026_12_22_000005_add_wmi_top_scorers.php'))->up();
    (require database_path('migrations/2026_12_23_000003_create_wmi_certificate_templates.php'))->up();
    (require database_path('migrations/2026_12_23_000005_create_wmi_invigilator_assignments.php'))->up();
    (require database_path('migrations/2026_12_28_000001_create_wmi_exam_committees.php'))->up();
    (require database_path('migrations/2026_12_28_000002_create_wmi_policy_documents.php'))->up();
    (require database_path('migrations/2026_12_23_000007_create_wmi_answer_sheets.php'))->up();
    (require database_path('migrations/2026_12_07_000010_create_wmi_online_applications.php'))->up();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/wmi-views'));
});

it('opens the preliminary round by default',function () {
    $response=(new WmiManagementController)->index();
    expect($response->getTargetUrl())->toBe(route('wmi-management.section','preliminary-round'));
});

it('offers only started regular academic years in the WMI registration enrollment picker',function(){
    foreach(['draft','pending','started','finished','archived'] as $i=>$status){
        \App\Models\AcademicYear::create(['academic_year'=>(2024+$i).'-'.(2025+$i),'period_type'=>'regular','lifecycle_status'=>$status]);
    }
    \App\Models\AcademicYear::create(['academic_year'=>'Summer 2026','period_type'=>'summer','lifecycle_status'=>'started']);
    $deleted=\App\Models\AcademicYear::create(['academic_year'=>'Deleted year','period_type'=>'regular','lifecycle_status'=>'started']);
    $deleted->delete();
    $data=(new \App\Http\Controllers\WmiRegistrationController)->pageData(Request::create('/wmi-management/preliminary-round','GET',['tab'=>'pre-registration']));
    expect($data['registrationAcademicYears']->pluck('academic_year')->all())->toBe(['2026-2027']);
});

it('renders all preliminary sections in two columns with the selected tab highlighted',function () {
    foreach(WmiManagementController::SECTIONS['preliminary-round']['tabs'] as $key=>$tab){
        $view=(new WmiManagementController)->section(Request::create('/wmi-management/preliminary-round','GET',['tab'=>$key]),'preliminary-round');
        $html=$view->render();
        expect($view->getData()['tab'])->toBe($key)
            ->and($html)->toContain('wmi-navigation','wmi-content','aria-current="page"','data-wmi-toggle');
        foreach(['Pre Registration','List of Candidates','Scoring','Result','Certificates'] as $label)expect($html)->toContain($label);
        expect($html)->not->toContain('tab=exam-card');
    }
});

it('renders settings navigation and the final round landing page',function () {
    foreach(WmiManagementController::SECTIONS['settings']['tabs'] as $key=>$tab){
        $html=(new WmiManagementController)->section(Request::create('/wmi-management/settings','GET',['tab'=>$key]),'settings')->render();
        foreach(['WMI Year','Assign Exam Center','Assign Schools','Assign Date/Time','Awarding Ceremony'] as $label)expect($html)->toContain($label);
    }
    $html=(new WmiManagementController)->section(Request::create('/wmi-management/final-round'),'final-round')->render();
    expect($html)->toContain('Final Round','wmi-workspace-single')->not->toContain('data-wmi-toggle');
});

it('rejects unknown sections and tabs',function () {
    foreach([['invalid',[]],['settings',['tab'=>'bad-tab']],['preliminary-round',['tab'=>['bad']]],['preliminary-round',['tab'=>'exam-card']]] as [$section,$query]){
        expect(fn()=>(new WmiManagementController)->section(Request::create('/wmi-management/'.$section,'GET',$query),$section))
            ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    }
});

it('shows the WMI main menu with the three requested submenus in order',function () {
    $html=view('layouts.partials.wmi-menu',['wmiMenuIcon'=>'/images/wmi_logo.png'])->render();
    expect($html)->toContain('WMI Management','Preliminary Round','Final Round','Settings');
    expect(strpos($html,'Preliminary Round'))->toBeLessThan(strpos($html,'Final Round'));
    expect(strpos($html,'Final Round'))->toBeLessThan(strpos($html,'>Settings<'));
    expect(strpos($html,'>Settings<'))->toBeLessThan(strpos($html,'Import/Export Data'));
});

it('places room allocation in settings and import export in its own submenu',function () {
    $html=(new WmiManagementController)->section(Request::create('/wmi-management/settings','GET',['tab'=>'room-seats']),'settings')->render();
    expect($html)->toContain('wmiSeatModal','data-seat-form')->not->toContain('data-id-import-form','data-registration-form');
    $html=(new WmiManagementController)->section(Request::create('/wmi-management/import-export'),'import-export')->render();
    expect($html)->toContain('Export Candidates','Import WMI IDs','wmiIdImportModal','data-id-import-form')->not->toContain('data-seat-form','data-registration-form');
});
