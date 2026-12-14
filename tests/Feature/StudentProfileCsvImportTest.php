<?php

use App\Http\Controllers\StudentDataTransferController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

beforeEach(function () {
    $columns=(new ReflectionClass(StudentDataTransferController::class))->getConstant('STUDENT_COLUMNS');
    Schema::create('tb_student',function(Blueprint $t)use($columns){
        $t->id();$t->string('student_no')->unique();
        foreach(array_diff($columns,['student_no']) as $column)$t->text($column)->nullable();
        $t->timestamps();
    });
    (require database_path('migrations/2026_10_07_000001_create_student_number_sequence.php'))->up();
    foreach(['country','province','district','commune','village'] as $level){
        Schema::create('tb_'.$level,function(Blueprint $t)use($level){$t->id();$t->string($level.'_name_en');$t->string($level.'_name_kh');
            foreach(['country','province','district','commune'] as $parent)if($parent!==$level)$t->integer($parent.'_id')->nullable();
            if($level==='country'){$t->string('nationality_name_en')->nullable();$t->string('nationality_name_kh')->nullable();}
        });
    }
    DB::table('tb_country')->insert(['id'=>1,'country_name_en'=>'Cambodia','country_name_kh'=>'កម្ពុជា']);
    DB::table('tb_province')->insert(['id'=>21,'province_name_en'=>'Phnom Penh','province_name_kh'=>'ភ្នំពេញ','country_id'=>1]);
    DB::table('tb_district')->insert(['id'=>3,'district_name_en'=>'Sen Sok','district_name_kh'=>'សែនសុខ','province_id'=>21]);
    DB::table('tb_commune')->insert(['id'=>4,'commune_name_en'=>'Example Commune','commune_name_kh'=>'ឃុំគំរូ','district_id'=>3]);
    $this->controller=new StudentDataTransferController();
    $this->import=function(array $values){return DB::transaction(fn()=>(new ReflectionMethod($this->controller,'importRow'))->invoke($this->controller,'students',$values,2));};
});

it('assigns the required student number before inserting a new CSV student',function(){
    ($this->import)(['student_id'=>'07140019','full_name_en'=>'CHEA SOVANNARY']);
    expect(DB::table('tb_student')->first()->student_no)->toBe('00000001')
        ->and(DB::table('tb_student')->first()->student_id)->toBe('07140019');
    ($this->import)(['student_id'=>'NEXT','full_name_en'=>'NEXT STUDENT']);
    expect(DB::table('tb_student')->where('student_id','NEXT')->value('student_no'))->toBe('00000002');
});

it('keeps an existing student number when the CSV omits or leaves it blank',function(){
    DB::table('tb_student')->insert(['student_id'=>'EXISTING','student_no'=>'00000345']);
    foreach([['student_id'=>'EXISTING'],['student_id'=>'EXISTING','student_no'=>'']] as $row)($this->import)($row);
    expect(DB::table('tb_student')->value('student_no'))->toBe('00000345')
        ->and(DB::table('tb_student_number_sequence')->value('last_number'))->toBe(0);
});

it('accepts a provided number and allocates subsequent numbers after it',function(){
    ($this->import)(['student_id'=>'EXPLICIT','student_no'=>'00000250']);
    ($this->import)(['student_id'=>'NEXT']);
    expect(DB::table('tb_student')->where('student_id','NEXT')->value('student_no'))->toBe('00000251');
});

it('matches Khmer locations and the reviewed Sen Sok spelling within their parents',function(){
    foreach(['Saen Sokh','សែនសុខ','Khan Sen Sok'] as $i=>$district){
        ($this->import)(['student_id'=>'LOCATION'.$i,'birth_country_id'=>'Cambodia','birth_province_id'=>'រាជធានីភ្នំពេញ','birth_district_id'=>$district]);
        $row=DB::table('tb_student')->where('student_id','LOCATION'.$i)->first();
        expect((int)$row->birth_province_id)->toBe(21)->and((int)$row->birth_district_id)->toBe(3);
    }
});

it('resolves repeated commune names within the selected district and rejects unknown or mismatched parents',function(){
    DB::table('tb_commune')->insert(['id'=>5,'commune_name_en'=>'Example Commune','commune_name_kh'=>'ឃុំគំរូ','district_id'=>99]);
    ($this->import)(['student_id'=>'MATCH','birth_district_id'=>'Sen Sok','birth_commune_id'=>'Example Commune']);
    expect((int)DB::table('tb_student')->value('birth_commune_id'))->toBe(4);
    expect(fn()=>($this->import)(['student_id'=>'BAD','birth_district_id'=>'Unknown District']))->toThrow(RuntimeException::class,'found 0');
    expect(fn()=>($this->import)(['student_id'=>'BAD','birth_province_id'=>999,'birth_district_id'=>3]))->toThrow(RuntimeException::class,'found 0');
    expect(DB::table('tb_student')->count())->toBe(1);
});

it('rolls back student creation and number allocation if a later import step fails',function(){
    // Fail the address resolver after the student insert, inside the row transaction.
    Schema::drop('tb_country');
    expect(fn()=>($this->import)(['student_id'=>'ROLLBACK']))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_student')->count())->toBe(0)
        ->and(DB::table('tb_student_number_sequence')->value('last_number'))->toBe(0);
});
