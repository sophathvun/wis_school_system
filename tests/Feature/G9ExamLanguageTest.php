<?php

use App\Http\Controllers\G9ExamLanguageController;
use App\Models\User;
use App\Services\G9ExamLanguageForms;
use App\Support\G9NationalExamPermissions as Access;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

beforeEach(function(){ createG9ExamLanguageSchema($this); });

it('renders protected cloud photo links on the G9 language page without local photos',function(){
    config(['student_photos.cloud_serve'=>true,'student_photos.cloud_copy'=>false]);
    \Illuminate\Support\Facades\Storage::fake('public');
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'student_photos/cloud-only.webp']);
    $html=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect(preg_match('~src="([^"]*/student-photos/1/image[^\"]*)"~',$html,$matches))->toBe(1);
    $url=html_entity_decode($matches[1],ENT_QUOTES|ENT_HTML5);
    expect(\Illuminate\Support\Facades\URL::hasValidSignature(\Illuminate\Http\Request::create($url)))->toBeTrue()
        ->and($html)->not->toContain('/storage/student_photos/cloud-only.webp');
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('student_photos/cloud-only.webp');
});

it('reads updated enrollment family records even when direct parent links are missing or stale',function(){
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    DB::table('tb_family')->insert([['id'=>1,'family_number'=>'FAMILY-1'],['id'=>2,'family_number'=>'FAMILY-2']]);
    DB::table('tb_family_student')->insert(['student_id'=>1,'family_id'=>1]);
    DB::table('tb_student')->where('id',2)->update(['family_number'=>'FAMILY-2']);
    DB::table('tb_occupation')->insert(['id'=>1,'occupation_name_kh'=>'Updated Occupation']);
    DB::table('tb_family_member')->insert([
        ['id'=>1,'family_id'=>1,'relationship_type'=>'father','full_name_en'=>'Enrollment Father','occupation_id'=>1],
        ['id'=>2,'family_id'=>1,'relationship_type'=>'mother','full_name_en'=>'Enrollment Mother','occupation_id'=>1],
        ['id'=>3,'family_id'=>2,'relationship_type'=>'mother','full_name_en'=>'Family Number Mother','occupation_id'=>1],
        ['id'=>4,'family_id'=>null,'relationship_type'=>'father','full_name_en'=>'Stale Father','occupation_id'=>null],
    ]);
    DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>4,'relationship_type'=>'father']);
    $html=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect($html)->toContain('Enrollment Father','Enrollment Mother','Family Number Mother','Updated Occupation')->not->toContain('Stale Father');
    DB::table('tb_family_member')->where('id',2)->update(['full_name_en'=>'Updated Enrollment Mother']);
    $html=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect($html)->toContain('Updated Enrollment Mother');
    $print=$this->controller->print(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->getContent();
    expect($print)->toContain('Enrollment Father','Updated Enrollment Mother','Family Number Mother','Updated Occupation');
    \App\Models\G9ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>1,'exam_language'=>'khmer','version'=>1,'updated_by'=>1]);
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1]),'list','excel',$this->forms,new \App\Services\G9ExamLanguageReports);
    $file=tempnam(sys_get_temp_dir(),'family-export');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('Enrollment Father','Updated Enrollment Mother','Updated Occupation')->not->toContain('Stale Father');
    $zip->close();unlink($file);
    expect(DB::table('tb_student_family_member')->count())->toBe(1);
});

it('lists Grade 9 students from all campuses in the selected regular year',function(){
    $user=examLanguageUser(['view','exam-language']);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1]))->pluck('student_id')->all())->toBe([1,2]);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]))->pluck('student_id')->all())->toBe([2]);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>2]))->pluck('student_id')->all())->toBe([4]);
    DB::table('tb_student_enrollment')->insert(['id'=>5,'student_id'=>1,'campus_id'=>1,'grade_id'=>1,'academic_year_id'=>1,'class_id'=>1]);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1])))->toHaveCount(2);
    DB::table('tb_academic_year')->where('id',1)->update(['period_type'=>'summer']);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1])))->toHaveCount(0);
});

it('allows workspace viewers to print blank, individual and batch forms from all campuses',function(){
    $user=examLanguageUser(['view','exam-language']);
    $html=$this->controller->print(g12Request($user,['academic_year_id'=>1]),$this->forms)->getContent();
    expect(substr_count($html,'<article class="language-sheet">'))->toBe(2)->and($html)->toContain('00123','Student 2');
    $other=$this->controller->print(g12Request($user,['academic_year_id'=>1,'campus_id'=>2,'student_id'=>2]),$this->forms)->getContent();
    expect(substr_count($other,'<article class="language-sheet">'))->toBe(1)->and($other)->toContain('Student 2');
    $blank=$this->controller->print(g12Request($user,['academic_year_id'=>1,'blank'=>1]),$this->forms)->getContent();
    expect(substr_count($blank,'<article class="language-sheet">'))->toBe(1);
    expect(fn()=>$this->controller->print(g12Request($user,['academic_year_id'=>1,'student_id'=>3]),$this->forms))->toThrow(HttpException::class);
});

it('prints exactly five empty declarations with all three signature areas without changing enrollment',function(){
    $before=DB::table('tb_student_enrollment')->get()->toJson();
    $response=$this->controller->print(g12Request($this->admin,['academic_year_id'=>1,'blank'=>1]),$this->forms);
    $html=$response->getContent();
    expect(substr_count($html,'class="language-checkbox"'))->toBe(5)->and($html)->toContain('ភាសាខ្មែរ','ភាសាអង់គ្លេស','language-student-signature','language-guardian-signature','language-director-signature')->not->toContain('checked');
    expect(DB::table('tb_student_enrollment')->get()->toJson())->toBe($before);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('ticks only the matching gender and leaves blank or unknown genders empty',function(){
    foreach(['male','Male','m','ប្រុស','female','Female','f','ស្រី','','unknown'] as $gender){
        $html=view('g9-national-exams.exam-language-print',['pages'=>[['gender'=>$gender]],'year'=>'2026-2027','logo'=>null])->render();
        $male=in_array($gender,['male','Male','m','ប្រុស'],true);
        $female=in_array($gender,['female','Female','f','ស្រី'],true);
        expect($html)->toContain('<i class="language-small-box'.($female?' is-ticked':'').'" aria-hidden="true"></i> ស្រី')
            ->toContain('<i class="language-small-box'.($male?' is-ticked':'').'" aria-hidden="true"></i> ប្រុស');
        expect(substr_count($html,'class="language-checkbox"'))->toBe(5);
    }
});

it('prints all filtered Grade 9 students across pagination with one form per student',function(){
    $html=$this->controller->print(g12Request($this->admin,['academic_year_id'=>1,'per_page'=>25,'page'=>2]),$this->forms)->getContent();
    expect(substr_count($html,'<article class="language-sheet">'))->toBe(2);
    $filtered=$this->controller->print(g12Request($this->admin,['academic_year_id'=>1,'student_id'=>2]),$this->forms)->getContent();
    expect(substr_count($filtered,'<article class="language-sheet">'))->toBe(1)->and($filtered)->toContain('Student 2')->not->toContain('Existing school name');
    expect(G9ExamLanguageForms::classLabel('A'))->toBe('9A')->and(G9ExamLanguageForms::classLabel('9A'))->toBe('9A');
});

it('renders the workspace with scoped filter options and the default page size',function(){
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    DB::table('tb_student')->where('id',1)->update(['date_of_birth'=>'2020-07-11','full_name_kh'=>'សិស្សសាកល្បង','current_address_kh'=>'រាជធានីភ្នំពេញ','birth_province_kh'=>'កំពត']);
    DB::table('tb_occupation')->insert(['id'=>1,'occupation_name_kh'=>'គ្រូបង្រៀន']);
    DB::table('tb_family_member')->insert([
        ['id'=>1,'relationship_type'=>'guardian','full_name_kh'=>'ឪពុកសាកល្បង','full_name_en'=>null,'occupation_id'=>1,'occupation_en'=>null],
        ['id'=>2,'relationship_type'=>'mother','full_name_kh'=>null,'full_name_en'=>'Mother Name','occupation_id'=>null,'occupation_en'=>'Business'],
    ]);
    DB::table('tb_student_family_member')->insert([['student_id'=>1,'family_member_id'=>1,'relationship_type'=>'father'],['student_id'=>1,'family_member_id'=>2,'relationship_type'=>'mother']]);
    $user=examLanguageUser(['view','exam-language']);
    $view=$this->controller->index(g12Request($user,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['records']->total())->toBe(2)->and($view->getData()['records']->perPage())->toBe(25)
        ->and($view->getData()['printCount'])->toBe(2)->and($view->getData()['campuses']->pluck('id')->all())->toBe([1,2]);
    $html=$view->render();
    expect($html)->toContain('Parent Information','ឈ្មោះឪពុក៖','ឈ្មោះម្តាយ៖','ឪពុកសាកល្បង','គ្រូបង្រៀន','Mother Name','Business');
    expect($html)->not->toContain('>Excel</button>','>PDF</button>');
    expect($html)->toContain('Select Exam Language','Blank Form','Grade 9 Class','Print Form','00123','DOB.:','១១ កក្កដា ២០២០')->not->toContain('<th>Date of Birth</th>');
    $studentStart=strpos($html,'<td data-label="Student">');
    $studentCell=substr($html,$studentStart,strpos($html,'<td data-label="Grade">',$studentStart)-$studentStart);
    $photoCell=substr($html,strpos($html,'<td data-label="Photo">'),strpos($html,'<td data-label="Student">')-strpos($html,'<td data-label="Photo">'));
    expect($photoCell)->toContain('00123');
    expect(strpos($photoCell,'exam-language-student-photo'))->toBeLessThan(strpos($photoCell,'00123'));
    expect($studentCell)->not->toContain('រាជធានីភ្នំពេញ','exam-language-address');
    $addressStart=strpos($html,'<td data-label="Address">');
    $addressCell=substr($html,$addressStart,strpos($html,'<td data-label="Exam Language">',$addressStart)-$addressStart);
    expect($addressCell)->toContain('រាជធានីភ្នំពេញ');
    expect($html)->toContain('<th>Parent Information</th><th>Address</th><th>Exam Language</th>');
    expect($studentCell)->toContain('POB.:','កំពត');
    expect(strpos($studentCell,'Existing school name'))->toBeLessThan(strpos($studentCell,'DOB.:'));
    expect(strpos($studentCell,'DOB.:'))->toBeLessThan(strpos($studentCell,'POB.:'));
});

it('saves year specific language choices and requires a reason only for Not Exam',function(){
    $user=examLanguageUser(['view','exam-language','exam-language-edit']);
    $enrollment=\App\Models\StudentEnrollment::find(1);
    $save=fn($data)=>$this->controller->save(g12Request($user,$data,'/g9-national-exams/exam-language/1','POST'),$enrollment,$this->forms);
    expect(fn()=>$save(['exam_language'=>'not_exam','reason'=>'   ','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$save(['exam_language'=>'french','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    $saved=$save(['exam_language'=>'not_exam','reason'=>' Studying abroad ','version'=>0])->getData(true);
    expect($saved['selection'])->toBe(['exam_language'=>'not_exam','reason'=>'Studying abroad','phone_number'=>null,'version'=>1]);
    expect(fn()=>$save(['exam_language'=>'english','version'=>0]))->toThrow(HttpException::class);
    $save(['exam_language'=>'english','reason'=>'old reason','version'=>1]);
    $selection=\App\Models\G9ExamLanguageSelection::sole();
    expect($selection->exam_language)->toBe('english')->and($selection->reason)->toBeNull()->and($selection->version)->toBe(2)->and($selection->academic_year_id)->toBe(1)->and($selection->updated_by)->toBe(2);
    expect(fn()=>$save(['exam_language'=>'khmer','version'=>2,'phone_number'=>'bad number']))->toThrow(\Illuminate\Validation\ValidationException::class);
    $save(['exam_language'=>'khmer','version'=>2,'phone_number'=>'0978988987']);
    expect($selection->fresh()->phone_number)->toBe('097 898 8987');
    $save(['exam_language'=>'khmer','version'=>3,'phone_number'=>'011989898']);
    expect($selection->fresh()->phone_number)->toBe('011 989 898');
    expect(\App\Models\G9ExamLanguageSelection::sole()->exam_language)->toBe('khmer');
    expect($this->controller->index(g12Request($user,['academic_year_id'=>2]),$this->forms)->getData()['selections'])->toHaveCount(0);
});

it('protects editing by campus permission and Grade 9 eligibility',function(){
    $user=examLanguageUser(['view','exam-language']);
    $request=fn()=>g12Request($user,['exam_language'=>'khmer','version'=>0]);
    expect(fn()=>$this->controller->save($request(),\App\Models\StudentEnrollment::find(1),$this->forms))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.exam-language-edit')->value('id'),'allowed'=>true]);
    foreach([2,3] as $id)expect(fn()=>$this->controller->save($request(),\App\Models\StudentEnrollment::find($id),$this->forms))->toThrow(HttpException::class);
    expect(\App\Models\G9ExamLanguageSelection::count())->toBe(0);
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    $view=$this->controller->index(g12Request($user,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['editCampuses'])->toBe([1])->and($view->getData()['printCount'])->toBe(2);
    expect(substr_count($view->render(),'data-language-edit data-url='))->toBe(1);
});

it('requires workspace access even though viewing and printing span all campuses',function(){
    $user=examLanguageUser(['view']);
    expect(fn()=>$this->controller->index(g12Request($user,['academic_year_id'=>1]),$this->forms))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->print(g12Request($user,['academic_year_id'=>1,'blank'=>1]),$this->forms))->toThrow(HttpException::class);
});

it('uses enrollment style pagination while preserving filtered totals and clamping pages',function(){
    for($id=5;$id<=35;$id++){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'S'.$id,'full_name_en'=>'Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['student_id'=>$id,'campus_id'=>1,'grade_id'=>1,'academic_year_id'=>1,'class_id'=>1]);
    }
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'page'=>99,'per_page'=>25]),$this->forms);
    $records=$view->getData()['records'];
    expect($records->total())->toBe(33)->and($records->currentPage())->toBe(2)->and($records->count())->toBe(8);
    $all=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'per_page'=>'all']),$this->forms)->getData()['records'];
    expect($all->lastPage())->toBe(1)->and($all->count())->toBe(33);
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>2,'per_page'=>25]),$this->forms)->getData()['records'];
    expect($filtered->total())->toBe(1)->and($filtered->perPage())->toBe(25);
});

it('prints the students Khmer nationality with country and English fallbacks',function(){
    DB::table('tb_country')->insert(['id'=>1,'nationality_name_kh'=>'ខ្មែរ','country_name_kh'=>'កម្ពុជា','nationality_name_en'=>'Cambodian','country_name_en'=>'Cambodia']);
    DB::table('tb_student')->where('id',1)->update(['nationality_country_id'=>1]);
    $print=fn()=>$this->controller->print(g12Request($this->admin,['academic_year_id'=>1,'student_id'=>1]),$this->forms)->getContent();
    expect($print())->toContain('សញ្ជាតិ: <b class="language-fill">ខ្មែរ</b>');
    DB::table('tb_country')->where('id',1)->update(['nationality_name_kh'=>null]);
    expect($print())->toContain('សញ្ជាតិ: <b class="language-fill">កម្ពុជា</b>');
    DB::table('tb_country')->where('id',1)->update(['country_name_kh'=>null]);
    expect($print())->toContain('សញ្ជាតិ: <b class="language-fill">Cambodian</b>');
    DB::table('tb_student')->where('id',1)->update(['nationality_country_id'=>null]);
    expect($print())->toContain('សញ្ជាតិ: <b class="language-fill"></b>');
});

it('displays and filters session groups with a fallback to class groups',function(){
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'M']);
    DB::table('tb_group')->insert(['id'=>1,'group_name'=>'III']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1,'group_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['group_id'=>1]);
    $request=g12Request($this->admin,['academic_year_id'=>1]);
    $view=$this->controller->index($request,$this->forms);
    expect($view->getData()['groups']->pluck('group_name')->values()->all())->toBe(['III','M']);
    expect($view->render())->toContain('BCH - 9A - M','BKK - 9A - III');
    expect($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'group_id'=>'session:1']))->pluck('student_id')->all())->toBe([1]);
    expect($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'group_id'=>'group:1']))->pluck('student_id')->all())->toBe([2]);
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'group_id'=>'session:1']),$this->forms);
    expect($filtered->getData()['students']->pluck('id')->all())->toBe([1])->and($filtered->getData()['printCount'])->toBe(1);
    $html=$this->controller->print(g12Request($this->admin,['academic_year_id'=>1,'group_id'=>'session:1']),$this->forms)->getContent();
    expect(substr_count($html,'<article class="language-sheet">'))->toBe(1);
});
