<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::create('exam_language_signoffs',function(Blueprint $t){$t->id();$t->string('module',3);$t->unsignedBigInteger('academic_year_id');$t->unsignedBigInteger('campus_id');foreach(['prepared','approved'] as $role){$t->string($role.'_name')->nullable();$t->string($role.'_position')->nullable();$t->date($role.'_date')->nullable();}$t->unsignedBigInteger('updated_by');$t->timestamps();$t->unique(['module','academic_year_id','campus_id'],'exam_signoff_scope_unique');});}
    public function down(): void {Schema::dropIfExists('exam_language_signoffs');}
};
