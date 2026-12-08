<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_gep_report_signatories',function(Blueprint $table){
            $table->id();
            $table->foreignId('campus_id')->unique()->constrained('tb_school_info')->restrictOnDelete();
            foreach(['prepared','approved'] as $role){
                $table->foreignId($role.'_by_staff_id')->constrained('hrm_staff')->restrictOnDelete();
                $table->string($role.'_by_name');$table->string($role.'_by_position')->nullable();$table->date($role.'_on');
            }
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        \App\Support\GepReportPermissions::registerMissing();
    }
    public function down(): void
    {
        Schema::dropIfExists('tb_gep_report_signatories');
        DB::table('access_permissions')->where('code','like','gep-reports.assign-signatories.%')->delete();
    }
};
