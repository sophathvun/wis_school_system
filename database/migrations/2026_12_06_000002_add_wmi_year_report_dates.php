<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_years',function(Blueprint $table){
            $table->date('contest_date')->nullable();
            $table->date('candidates_list_date')->nullable();
            $table->time('exam_start')->nullable();
            $table->time('exam_end')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('wmi_years',fn(Blueprint $table)=>$table->dropColumn(['contest_date','candidates_list_date','exam_start','exam_end']));
    }
};
