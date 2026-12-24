<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('student_support_discipline_options','consequence_ids'))Schema::table('student_support_discipline_options',fn(Blueprint $table)=>$table->json('consequence_ids')->nullable());
    }
    public function down(): void
    {
        if(Schema::hasColumn('student_support_discipline_options','consequence_ids'))Schema::table('student_support_discipline_options',fn(Blueprint $table)=>$table->dropColumn('consequence_ids'));
    }
};
