<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function(){
            $row=DB::table('tb_gep_student_id_sequence')->where('id',1)->lockForUpdate()->first();
            if(!$row)throw new RuntimeException('GEP Student ID counter is missing.');
            $last=max((int)$row->last_number,195717,app(\App\Services\GepStudentIdAllocator::class)->highestImportedSequence());
            DB::table('tb_gep_student_id_sequence')->where('id',1)->update(['last_number'=>$last]);
        });
    }
    // Never rewind a permanent Student ID sequence during rollback.
    public function down(): void {}
};
