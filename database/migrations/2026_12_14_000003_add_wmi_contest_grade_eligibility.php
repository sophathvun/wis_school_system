<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_years',fn(Blueprint $table)=>$table->date('grade_zero_birth_from')->nullable());
        \Illuminate\Support\Facades\DB::table('wmi_years')->where('year',2027)->update(['grade_zero_birth_from'=>'2020-09-01']);
    }
    public function down(): void
    {
        Schema::table('wmi_years',fn(Blueprint $table)=>$table->dropColumn('grade_zero_birth_from'));
    }
};
