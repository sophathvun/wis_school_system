<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_id_book_code_runs',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('academic_year_id');$table->unsignedBigInteger('campus_id');
            $table->string('book_level',20);$table->string('action',20);$table->unsignedInteger('start_number');$table->unsignedInteger('end_number');
            $table->unsignedBigInteger('changed_by');$table->text('reason')->nullable();$table->json('changes');$table->timestamps();
            $table->index(['academic_year_id','campus_id','book_level'],'id_book_code_runs_scope_idx');
        });
        DB::table('access_permissions')->insertOrIgnore([
            'code'=>\App\Support\StudentIdBookCodes::REGENERATE,'module'=>'reports.student-id-books-moeys','action'=>'regenerate',
            'name'=>'Regenerate MoEYS Student ID Book List Codes (Accessible Campuses Only)','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function down(): void
    {
        $ids=DB::table('access_permissions')->where('code',\App\Support\StudentIdBookCodes::REGENERATE)->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table) DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
        Schema::dropIfExists('student_id_book_code_runs');
    }
};
