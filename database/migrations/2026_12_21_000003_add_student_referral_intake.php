<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { if(!Schema::hasColumn('student_support_cases','referral_data'))Schema::table('student_support_cases',fn(Blueprint $t)=>$t->json('referral_data')->nullable()); }
    public function down(): void { Schema::table('student_support_cases',fn(Blueprint $t)=>$t->dropColumn('referral_data')); }
};
