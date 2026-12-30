<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('student_support_discipline_options','description_kh'))Schema::table('student_support_discipline_options',fn(Blueprint $table)=>$table->text('description_kh')->nullable());
    }
    public function down(): void
    {
        if(Schema::hasColumn('student_support_discipline_options','description_kh'))Schema::table('student_support_discipline_options',fn(Blueprint $table)=>$table->dropColumn('description_kh'));
    }
};
