<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wmi_exam_committees',function(Blueprint $t){
            $t->id();
            $t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $t->foreignId('wmi_exam_center_id')->constrained('wmi_exam_centers')->restrictOnDelete();
            $t->unsignedInteger('revision')->default(1);$t->unsignedInteger('version')->default(0);
            $t->string('status',20)->default('draft');$t->string('declaration_number',100)->nullable();
            $t->json('content');$t->json('snapshot')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();$t->unsignedBigInteger('updated_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();$t->unsignedBigInteger('issued_by')->nullable();
            $t->timestamp('approved_at')->nullable();$t->timestamp('issued_at')->nullable();$t->timestamps();
            $t->unique(['wmi_year_id','wmi_exam_center_id','revision'],'wmi_committee_center_revision');
            $t->index(['wmi_year_id','declaration_number'],'wmi_committee_number');
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void{Schema::dropIfExists('wmi_exam_committees');}
};
