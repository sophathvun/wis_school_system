<?php

use App\Models\Student;
use App\Support\StudentRemarks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};

function generatedStudentReview(): string
{
    return "Registrar review — Student Information.xlsx row 12422:\nfull_name_kh: Missing Khmer name\nnationality_country_id: Unmatched KH_Nationality [original]\naddress_location: Conflicting current commune values\naddress_commune_id: Unmatched Home Address [boeung trabek]\naddress_location: Location left for registrar review\n\nKH_Sangkat: original commune\n\nKH_Khan: original district\n\nKH_City: original city";
}

it('removes generated import diagnostics and preserves staff remarks and previous IDs',function(){
    $automatic=generatedStudentReview();
    expect(StudentRemarks::userText($automatic))->toBeNull()
        ->and(StudentRemarks::userText('Previous ID: 13141118'))->toBe('Previous ID: 13141118')
        ->and(StudentRemarks::userText("Staff note before\n\n".$automatic."\n\nPrevious ID: 13141118\nContact parent after 5 PM"))->toBe("Staff note before\n\nPrevious ID: 13141118\nContact parent after 5 PM")
        ->and(StudentRemarks::userText('Registrar review: entered by a staff member'))->toBe('Registrar review: entered by a staff member')
        ->and(StudentRemarks::userText("KH_City: manually entered\naddress_location: call parent"))->toBe("KH_City: manually entered\naddress_location: call parent");
});

it('excludes automatic remarks from student forms lists exports and future imports',function(){
    $student=new Student;
    $student->setRawAttributes(['remarks'=>generatedStudentReview()."\n\nUser remark"]);
    expect($student->remarks)->toBe('User remark')->and($student->toArray()['remarks'])->toBe('User remark');
    $student->remarks=generatedStudentReview()."\n\nUser remark";
    expect($student->getAttributes()['remarks'])->toBe('User remark');
    $student->remarks=generatedStudentReview();
    expect($student->getAttributes()['remarks'])->toBe('User remark');
    $student->remarks=null;
    expect($student->getAttributes()['remarks'])->toBeNull();
});

it('removes all known diagnostic and source-location lines within a generated block',function(){
    $text="Registrar review — Student Information.xlsx row 10:\nbirth_location: Inconsistent birth commune hierarchy\ncurrent_address_kh: Mixed-language text\ncurrent_address_en: Text placed according to its language [original]\nemail: Unrecognized email left blank [original]\ndate_of_birth: Future date left blank [original]\n\nProvince of Birth: original\n\nKH_Place_of_Birth: original\n\nKH_phoum_pob: original\nsangkat_pob: original\nkhan_pob: original\n\nChange: KHUM KUNVATH to KHOM KUNVATH";
    expect(StudentRemarks::userText($text))->toBe('Change: KHUM KUNVATH to KHOM KUNVATH');
});

it('previews without writes then cleans stored remarks with a full recovery backup',function(){
    Storage::fake('local');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id');$t->text('remarks')->nullable();});
    DB::table('tb_student')->insert([
        ['student_id'=>'1','remarks'=>generatedStudentReview()],
        ['student_id'=>'2','remarks'=>generatedStudentReview()."\n\nPrevious ID: 13141118"],
        ['student_id'=>'3','remarks'=>'Staff note'],
    ]);
    $this->artisan('students:clean-auto-remarks')->assertSuccessful();
    expect(DB::table('tb_student')->where('student_id','1')->value('remarks'))->toBe(generatedStudentReview())
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    $this->artisan('students:clean-auto-remarks',['--apply'=>true])->assertSuccessful();
    expect(DB::table('tb_student')->where('student_id','1')->value('remarks'))->toBeNull()
        ->and(DB::table('tb_student')->where('student_id','2')->value('remarks'))->toBe('Previous ID: 13141118')
        ->and(DB::table('tb_student')->where('student_id','3')->value('remarks'))->toBe('Staff note');
    $files=Storage::disk('local')->allFiles();expect($files)->toHaveCount(1);
    $journal=array_map(fn($line)=>json_decode($line,true),explode("\n",trim(Storage::disk('local')->get($files[0]))));
    expect($journal)->toHaveCount(2)->and($journal[0]['before'])->toBe(generatedStudentReview())->and($journal[1]['after'])->toBe('Previous ID: 13141118');
    $this->artisan('students:clean-auto-remarks',['--apply'=>true])->expectsOutputToContain('0 student remark(s) cleaned.')->assertSuccessful();
});

it('rolls back the cleanup if any student update fails',function(){
    Storage::fake('local');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id');$t->text('remarks')->nullable();});
    DB::table('tb_student')->insert([['id'=>1,'student_id'=>'1','remarks'=>generatedStudentReview()],['id'=>2,'student_id'=>'2','remarks'=>generatedStudentReview()]]);
    DB::statement("CREATE TRIGGER reject_remark_update BEFORE UPDATE ON tb_student WHEN OLD.id = 2 BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
    $this->artisan('students:clean-auto-remarks',['--apply'=>true])->assertFailed();
    expect(DB::table('tb_student')->where('id',1)->value('remarks'))->toBe(generatedStudentReview())
        ->and(DB::table('tb_student')->where('id',2)->value('remarks'))->toBe(generatedStudentReview());
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});
