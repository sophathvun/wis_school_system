<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_council_positions',function(Blueprint $table){
            $table->id();$table->string('name_en',150);$table->string('name_kh',150)->nullable();
            $table->unsignedInteger('sort_order')->default(0);$table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);$table->timestamps();$table->softDeletes();
        });
        DB::table('access_permissions')->insertOrIgnore(['code'=>'student-council.settings','module'=>'student-council','action'=>'settings','name'=>'Manage Student Council Settings','created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void { Schema::dropIfExists('student_council_positions'); }
};
