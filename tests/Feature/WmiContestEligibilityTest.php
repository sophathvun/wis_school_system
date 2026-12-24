<?php

use App\Models\WmiYear;
use App\Services\WmiContestEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function(){
    (require database_path('migrations/2026_11_18_000002_create_wmi_years.php'))->up();
    WmiYear::create(['year'=>2026]);WmiYear::create(['year'=>2027]);
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    $this->rules=new WmiContestEligibility();
});

it('installs the supplied DOB table only for WMI 2027 without changing registrations',function(){
    expect(WmiYear::where('year',2027)->first()->grade_zero_birth_from->format('Y-m-d'))->toBe('2020-09-01')
        ->and(WmiYear::where('year',2026)->first()->grade_zero_birth_from)->toBeNull();
});

it('uses inclusive September to August boundaries for every grade including corrected Grade 11',function(){
    for($grade=1;$grade<=12;$grade++){
        foreach([sprintf('%04d-09-01',2020-$grade),sprintf('%04d-08-31',2021-$grade)] as $dob){
            expect($this->rules->range($dob,(string)$grade,'2020-09-01')['recommended'])->toBe((string)$grade);
        }
    }
    expect($this->rules->range('2020-09-01','K3-A','2020-09-01'))->toBe(['recommended'=>'K','current'=>'K','allowed'=>['K']])
        ->and($this->rules->range('2008-08-31','12A','2020-09-01')['recommended'])->toBeNull();
});

it('uses the DOB grade as a minimum and allows intermediate grades up to a higher school grade',function(){
    expect($this->rules->range('2017-10-15','5A','2020-09-01'))->toBe(['recommended'=>'3','current'=>'5','allowed'=>['3','4','5']])
        ->and($this->rules->range('2015-10-15','Grade 3','2020-09-01'))->toBe(['recommended'=>'5','current'=>'3','allowed'=>['5']])
        ->and($this->rules->range('2018-10-15','K2-E','2020-09-01')['allowed'])->toBe(['2']);
    foreach(['6','7','8'] as $current)expect($this->rules->range('2012-10-15',$current,'2020-09-01')['allowed'])->toBe(['8']);
    expect($this->rules->range('2012-10-15','10','2020-09-01')['allowed'])->toBe(['8','9','10']);
});

it('rejects out of range choices and missing or unrecognized inputs for configured years',function(){
    $year=WmiYear::where('year',2027)->first();
    foreach(['3','4','5'] as $grade)$this->rules->validate($year,['date_of_birth'=>'2017-10-15','current_grade'=>'5A','grade_contest'=>$grade]);
    foreach([
        ['date_of_birth'=>'2017-10-15','current_grade'=>'5A','grade_contest'=>'2'],
        ['date_of_birth'=>'2012-10-15','current_grade'=>'Grade 6','grade_contest'=>'6'],
        ['date_of_birth'=>'2012-10-15','current_grade'=>'Grade 7','grade_contest'=>'7'],
        ['date_of_birth'=>'','current_grade'=>'5A','grade_contest'=>'5'],
        ['date_of_birth'=>'2017-10-15','current_grade'=>'Grade 13','grade_contest'=>'5'],
        ['date_of_birth'=>'2008-08-31','current_grade'=>'12A','grade_contest'=>'12'],
    ] as $data)expect(fn()=>$this->rules->validate($year,$data))->toThrow(ValidationException::class);
});

it('keeps a year with no configured eligibility table unchanged',function(){
    $this->rules->validate(WmiYear::where('year',2026)->first(),['grade_contest'=>'12']);
    expect(DB::table('wmi_years')->count())->toBe(2);
});

it('accepts compact kindergarten classes without confusing their level with contest grade',function(){
    $year=WmiYear::where('year',2027)->first();
    foreach(['K3B','K1A','K2C','K3B - Morning'] as $class){
        expect($this->rules->range('2021-06-03',$class,'2020-09-01'))->toBe(['recommended'=>'K','current'=>'K','allowed'=>['K']]);
        $this->rules->validate($year,['date_of_birth'=>'2021-06-03','current_grade'=>$class,'grade_contest'=>'K']);
    }
    foreach(['Kitchen','K3Blue'] as $invalid)expect(WmiContestEligibility::grade($invalid))->toBeNull();
});
