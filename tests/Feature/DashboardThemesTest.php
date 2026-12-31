<?php

use App\Http\Controllers\DashboardController;
use App\Models\{DashboardUserPreference, User};
use App\Support\DashboardThemes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function () {
    createG12NationalSchema();
    Schema::table('users',function(Blueprint $t){$t->string('photo_path')->nullable();$t->integer('position_id')->nullable();$t->timestamp('last_seen_at')->nullable();});
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');});
    Schema::create('dashboard_templates', function (Blueprint $t) {
        $t->id(); $t->boolean('status')->default(true); $t->boolean('is_default')->default(false); $t->integer('display_order')->default(0);
    });
    Schema::create('dashboard_assignments', function (Blueprint $t) {
        $t->id(); $t->integer('dashboard_template_id'); $t->string('assignment_type'); $t->integer('assignment_id'); $t->boolean('status'); $t->integer('priority');
    });
    (require database_path('migrations/2026_08_24_000109_create_dashboard_user_preferences_table.php'))->up();
    $this->admin = User::find(1);
    $this->controller = new DashboardController;
    $this->withoutVite(); $this->actingAs($this->admin);
    view()->share('errors',new Illuminate\Support\ViewErrorBag);
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
});

it('saves each dashboard theme for the current user while preserving layout and filters', function () {
    $layout = ['sections' => [['id'=>'my-section','title'=>'My widgets','columns'=>'3']], 'widgets'=>[['id'=>12,'width'=>'full']]];
    DashboardUserPreference::create(['user_id'=>1,'settings'=>$layout]);
    DashboardUserPreference::create(['user_id'=>2,'settings'=>['theme'=>'classic']]);
    foreach (array_keys(DashboardThemes::catalog()) as $theme) {
        $response = $this->controller->saveTheme(g12Request($this->admin, ['theme'=>$theme,'user_id'=>2,'academic_year_id'=>1,'campus_id'=>1,'period_type'=>'regular'], '/dashboard/theme','POST'));
        $saved = DashboardUserPreference::where('user_id',1)->first()->settings;
        expect($saved)->toBe($layout+['theme'=>$theme]);
        expect($response->getTargetUrl())->toContain('academic_year_id=1','campus_id=1','period_type=regular');
    }
    expect(DashboardUserPreference::where('user_id',2)->first()->settings['theme'])->toBe('classic');
    expect(fn () => $this->controller->saveTheme(g12Request($this->admin,['theme'=>'unknown'], '/dashboard/theme','POST')))->toThrow(ValidationException::class);
});

it('preserves the visual theme when saving and resetting a dashboard layout', function () {
    DashboardUserPreference::create(['user_id'=>1,'settings'=>['theme'=>'aurora','sections'=>[['id'=>'old-section']],'widgets'=>[['id'=>12]]]]);
    $this->controller->saveCustomization(g12Request($this->admin,['widget_ids'=>[], 'sections_payload'=>json_encode([['id'=>'new-section','title'=>'New section','columns'=>'3']])], '/dashboard/customize','POST'));
    $settings=DashboardUserPreference::where('user_id',1)->first()->settings;
    expect($settings['theme'])->toBe('aurora')->and($settings['sections'][0]['id'])->toBe('new-section');
    $this->controller->resetCustomization(g12Request($this->admin,[], '/dashboard/customize','DELETE'));
    expect(DashboardUserPreference::where('user_id',1)->first()->settings)->toBe(['theme'=>'aurora']);
});

it('renders all available theme choices and a dashboard preview without changing widget values', function () {
    DB::table('users')->where('id',1)->update(['name'=>'Current Profile Owner','photo_path'=>'users/current-profile.webp']);
    $profile=(new ReflectionMethod(DashboardController::class,'staffProfiles'))->invoke($this->controller,1)->first();
    expect($profile['name'])->toBe('Current Profile Owner')->and($profile['photo'])->toBe(asset('storage/users/current-profile.webp'));
    $widgets=collect([
        (object)['code'=>'dashboard_hero','name'=>'My Profile','type'=>'hero','color'=>'blue','icon'=>'ti-user','pivot'=>(object)['width'=>'full']],
        (object)['code'=>'total_students','name'=>'Total Students','type'=>'stat_card','color'=>'blue','icon'=>'ti-users','pivot'=>(object)['width'=>'col-2']],
        (object)['code'=>'active_students','name'=>'Active Students','type'=>'stat_card','color'=>'green','icon'=>'ti-user-check','pivot'=>(object)['width'=>'col-2']],
        (object)['code'=>'students_by_grade_chart','name'=>'Students by Grade','type'=>'chart','color'=>'purple','icon'=>'ti-chart-bar','pivot'=>(object)['width'=>'full']],
    ]);
    foreach (array_keys(DashboardThemes::catalog()) as $theme) {
        $html=view('dashboard',[
            'dashboardTheme'=>$theme,'dashboardThemes'=>DashboardThemes::catalog(),'disciplineDashboard'=>[],'dashboardProfile'=>$profile,
            'template'=>null,'widgets'=>$widgets,'metrics'=>[
                'dashboard_hero'=>['profiles'=>[['name'=>'Outdated cached profile','photo'=>null]]],
                'total_students'=>['value'=>128,'male'=>68,'female'=>60],
                'active_students'=>['value'=>96,'male'=>50,'female'=>46],
                'students_by_grade_chart'=>['chart'=>[['label'=>'10A','value'=>35,'color'=>'#735bb8'],['label'=>'11A','value'=>52,'color'=>'#32a48c'],['label'=>'12A','value'=>41,'color'=>'#3e7acb']]],
            ],'academicYears'=>collect([(object)['id'=>1,'academic_year'=>'2026-2027','lifecycle_status'=>'started']]),
            'campuses'=>collect(),'canSelectCampus'=>false,'selectedAcademicYearId'=>1,'selectedCampusId'=>null,'selectedPeriodType'=>'regular',
            'dashboardSections'=>[['id'=>'section-1','title'=>'Dashboard','columns'=>'4']],
        ])->render();
        $document=new DOMDocument;@$document->loadHTML($html);$xpath=new DOMXPath($document);
        expect($xpath->query('//input[@type="radio" and @name="theme"]')->length)->toBe(count(DashboardThemes::catalog()))
            ->and($xpath->evaluate('string(//input[@name="theme" and @checked]/@value)'))->toBe($theme);
        expect($html)->toContain('data-dashboard-theme="'.$theme.'"','128','96','Students by Grade');
        expect($xpath->evaluate('string(//a[contains(@class,"dashboard-staff-hero ")]//h2)'))->toBe('Current Profile Owner')
            ->and($xpath->evaluate('string(//div[@class="dashboard-staff-hero-photo"]/img/@src)'))->toBe(asset('storage/users/current-profile.webp'));
        if($theme==='classic')file_put_contents(storage_path('app/private/dashboard-theme-check.html'),$html);
    }
});
