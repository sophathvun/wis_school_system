<?php

use App\Http\Controllers\ReportsController;
use App\Models\{SchoolInfo,StudentEnrollment,User};
use App\Support\StudentIdBookCodes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function(){
    Schema::create('access_permissions',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('module');$t->string('action');$t->string('name');$t->timestamps();});
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('period_type')->default('regular');$t->softDeletes();});
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->boolean('status')->default(true);$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->string('grade_short_name');$t->integer('grade_order');$t->softDeletes();});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->string('class_name');$t->integer('class_order');$t->softDeletes();});
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('full_name_en');$t->string('full_name_kh');$t->boolean('status')->default(true);});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();foreach(['academic_year_id','campus_id','student_id','grade_id','class_id'] as $field)$t->integer($field);$t->string('student_type');$t->boolean('status')->default(true);$t->string('enrollment_status')->default('active');$t->string('id_book_list_no')->nullable();$t->timestamps();});
    (require database_path('migrations/2026_12_01_000001_add_student_id_book_code_regeneration.php'))->up();
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2026-2027'],['id'=>2,'academic_year'=>'2025-2026']]);
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BCH'],['id'=>2,'campus_name_en'=>'BKK']]);
    DB::table('tb_grade')->insert([['id'=>1,'grade'=>'Grade 1','grade_short_name'=>'1','grade_order'=>1],['id'=>2,'grade'=>'Grade 2','grade_short_name'=>'2','grade_order'=>2],['id'=>3,'grade'=>'Grade 7','grade_short_name'=>'7','grade_order'=>7]]);
    DB::table('tb_class')->insert(['id'=>1,'class_name'=>'A','class_order'=>1]);
    foreach([1=>'B STUDENT',2=>'A STUDENT',3=>'C STUDENT',4=>'D STUDENT',5=>'E STUDENT',6=>'F STUDENT',7=>'G STUDENT',8=>'H STUDENT'] as $id=>$name){
        DB::table('tb_student')->insert(['id'=>$id,'full_name_en'=>$name,'full_name_kh'=>$name]);
        DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>$id,'academic_year_id'=>$id===6?2:1,'campus_id'=>$id===5?2:1,'grade_id'=>$id===7?3:($id>=3?2:1),'class_id'=>1,'student_type'=>in_array($id,[2,3,5,6,7,8])?'new':'old','enrollment_status'=>$id===8?'withdrawn':'active']);
    }
    $this->allowed=false;
    $this->generateAllowed=true;$this->viewAll=false;
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=10;
    $this->user->active_campus_id=1;
    $this->user->shouldReceive('isSuperAdmin')->andReturn(false);
    $this->user->shouldReceive('accessibleCampuses')->andReturnUsing(fn()=>SchoolInfo::whereKey(1));
    $this->user->shouldReceive('hasPermission')->andReturnUsing(fn($code,$campus=null)=>$campus===1&&match($code){StudentIdBookCodes::REGENERATE=>$this->allowed,StudentIdBookCodes::GENERATE=>$this->generateAllowed,StudentIdBookCodes::VIEW_ALL_CAMPUSES=>$this->viewAll,default=>true});
    Auth::setUser($this->user);
    $this->scope=['academic_year_id'=>1,'campus_id'=>1,'id_book_level'=>'primary','period_type'=>'regular','id_book_start_number'=>383];
    $this->post=function(array $data=[]){$request=Request::create('/reports/student-id-books-moeys/generate-id-book-list-codes','POST',array_replace($this->scope,$data));$request->headers->set('Accept','application/json');$request->setUserResolver(fn()=>$this->user);return (new ReportsController)->generateIdBookListCodes($request,'student-id-books-moeys');};
    $this->rows=fn()=>StudentEnrollment::join('tb_student','tb_student.id','=','tb_student_enrollment.student_id')->whereIn('tb_student_enrollment.id',[1,2,3])->select('tb_student_enrollment.*')->orderBy('grade_id')->orderBy('tb_student.full_name_kh')->get();
});

it('generates five digit codes in preview order only for the selected eligible campus year and book level',function(){
    expect(($this->post)()->getData(true)['count'])->toBe(3);
    expect(DB::table('tb_student_enrollment')->where('id',2)->value('id_book_list_no'))->toBe('00383')
        ->and(DB::table('tb_student_enrollment')->where('id',1)->value('id_book_list_no'))->toBe('00384')
        ->and(DB::table('tb_student_enrollment')->where('id',3)->value('id_book_list_no'))->toBe('00385')
        ->and(DB::table('tb_student_enrollment')->whereNotIn('id',[1,2,3])->whereNotNull('id_book_list_no')->count())->toBe(0);
    expect(fn()=>($this->post)())->toThrow(HttpException::class);
    $run=DB::table('student_id_book_code_runs')->first();
    expect($run->action)->toBe('generate')->and($run->start_number)->toBe(383)->and($run->end_number)->toBe(385);
});

it('requires the regeneration permission and campus access and records every overwritten code',function(){
    ($this->post)();$before=DB::table('tb_student_enrollment')->orderBy('id')->get();
    $data=['regenerate'=>true,'id_book_start_number'=>100,'regeneration_reason'=>'Correct the original start code.','code_version'=>StudentIdBookCodes::version(($this->rows)())];
    expect(StudentIdBookCodes::canRegenerate($this->user,1))->toBeFalse();
    expect(fn()=>($this->post)($data))->toThrow(HttpException::class);
    $this->allowed=true;
    expect(StudentIdBookCodes::canRegenerate($this->user,1))->toBeTrue()->and(StudentIdBookCodes::canRegenerate($this->user,2))->toBeFalse();
    expect(fn()=>($this->post)($data+['campus_id'=>2]))->toThrow(HttpException::class);
    expect(($this->post)($data)->getData(true)['message'])->toBe('Regenerated 3 list codes.');
    expect(DB::table('tb_student_enrollment')->where('id',2)->value('id_book_list_no'))->toBe('00100');
    $run=DB::table('student_id_book_code_runs')->latest('id')->first();
    expect($run->action)->toBe('regenerate')->and($run->changed_by)->toBe(10)->and($run->reason)->toBe($data['regeneration_reason'])
        ->and(json_decode($run->changes,true)[0])->toMatchArray(['enrollment_id'=>2,'previous'=>'00383','code'=>'00100']);
    $after=DB::table('tb_student_enrollment')->orderBy('id')->get();
    foreach($after as $row){$old=$before->firstWhere('id',$row->id);expect(collect((array)$row)->except(['id_book_list_no','updated_at'])->all())->toEqual(collect((array)$old)->except(['id_book_list_no','updated_at'])->all());}
});

it('rejects stale previews missing reasons empty scopes and overflowing ranges without changing codes',function(){
    ($this->post)();$this->allowed=true;
    $data=['regenerate'=>true,'id_book_start_number'=>99999,'regeneration_reason'=>'Correction','code_version'=>StudentIdBookCodes::version(($this->rows)())];
    $before=DB::table('tb_student_enrollment')->get()->toJson();
    expect(fn()=>($this->post)($data))->toThrow(ValidationException::class);
    expect(fn()=>($this->post)(array_replace($data,['regeneration_reason'=>''])))->toThrow(ValidationException::class);
    expect(fn()=>($this->post)(array_replace($data,['code_version'=>str_repeat('0',64)])))->toThrow(HttpException::class);
    DB::table('tb_student')->where('id',2)->update(['full_name_kh'=>'Z STUDENT']);
    expect(fn()=>($this->post)(array_replace($data,['id_book_start_number'=>100])))->toThrow(HttpException::class);
    expect(fn()=>($this->post)(['academic_year_id'=>2,'id_book_level'=>'secondary']))->toThrow(HttpException::class);
    expect(DB::table('tb_student_enrollment')->get()->toJson())->toBe($before)->and(DB::table('student_id_book_code_runs')->count())->toBe(1);
});

it('renders the saved range with leading zeros and scope version for the preview header',function(){
    ($this->post)();$this->allowed=true;
    $html=view('reports._id-book-code-summary',['enrollments'=>($this->rows)(),'filters'=>$this->scope])->render();
    expect($html)->toContain('00383','00385','3 of 3 students assigned','data-can-regenerate="1"',StudentIdBookCodes::version(($this->rows)()));
    $html=view('reports._id-book-code-summary',['enrollments'=>collect(),'filters'=>[]])->render();
    expect($html)->toContain('0 of 0 students assigned','data-can-regenerate="0"');
});

it('requires Generate separately from view and regeneration permissions',function(){
    $this->generateAllowed=false;
    expect(StudentIdBookCodes::canGenerate($this->user,1))->toBeFalse();
    expect(fn()=>($this->post)())->toThrow(HttpException::class);
    expect(DB::table('tb_student_enrollment')->whereNotNull('id_book_list_no')->count())->toBe(0);
    $this->generateAllowed=true;($this->post)();$this->generateAllowed=false;$this->allowed=true;
    expect(StudentIdBookCodes::canGenerate($this->user,1))->toBeFalse()->and(StudentIdBookCodes::canRegenerate($this->user,1))->toBeTrue();
    ($this->post)(['regenerate'=>true,'regeneration_reason'=>'Correct original number','code_version'=>StudentIdBookCodes::version(($this->rows)()),'id_book_start_number'=>1]);
    expect(DB::table('tb_student_enrollment')->where('id',2)->value('id_book_list_no'))->toBe('00001');
});

it('permits all-campus ID Book viewing and campus filters without granting other-campus writes or access to other reports',function(){
    $controller=new ReportsController;$query=new ReflectionMethod($controller,'enrollments');$campuses=new ReflectionMethod($controller,'campuses');
    $request=Request::create('/reports');$request->setUserResolver(fn()=>$this->user);
    $filters=['academic_year_id'=>1,'campus_id'=>2,'id_book_level'=>'primary','period_type'=>'regular'];
    expect($query->invoke($controller,$request,$filters,'student-id-books-moeys')->withoutEagerLoads()->pluck('tb_student_enrollment.id')->all())->toBe([]);
    expect($campuses->invoke($controller,$request,['academic_year_id'=>1],'student-id-books-moeys')->pluck('id')->all())->toBe([1]);
    $this->viewAll=true;
    expect(StudentIdBookCodes::canViewAllCampuses($this->user))->toBeTrue();
    expect($query->invoke($controller,$request,$filters,'student-id-books-moeys')->withoutEagerLoads()->pluck('tb_student_enrollment.id')->all())->toBe([5]);
    expect($campuses->invoke($controller,$request,['academic_year_id'=>1],'student-id-books-moeys')->pluck('id')->all())->toBe([1,2]);
    expect($query->invoke($controller,$request,$filters,'student-list')->withoutEagerLoads()->pluck('tb_student_enrollment.id')->all())->toBe([]);
    $this->allowed=true;
    expect(StudentIdBookCodes::canGenerate($this->user,2))->toBeFalse()->and(StudentIdBookCodes::canRegenerate($this->user,2))->toBeFalse();
    expect(fn()=>($this->post)(['campus_id'=>2]))->toThrow(HttpException::class);
    expect(fn()=>($this->post)(['campus_id'=>2,'regenerate'=>true,'regeneration_reason'=>'Cross campus','code_version'=>str_repeat('0',64)]))->toThrow(HttpException::class);
});
