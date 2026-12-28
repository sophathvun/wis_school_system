<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void{
        Schema::create('wmi_policy_documents',function(Blueprint $t){
            $t->id();$t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $t->foreignId('wmi_exam_center_id')->nullable()->constrained('wmi_exam_centers')->restrictOnDelete();
            $t->string('kind',30);$t->string('scope',80);$t->unsignedInteger('revision')->default(1);$t->unsignedInteger('version')->default(1);
            $t->string('status',20)->default('draft');$t->json('content');$t->unsignedBigInteger('created_by')->nullable();$t->unsignedBigInteger('approved_by')->nullable();$t->timestamp('approved_at')->nullable();$t->timestamps();
            $t->unique(['wmi_year_id','scope','revision'],'wmi_policy_scope_revision');
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void{Schema::dropIfExists('wmi_policy_documents');}
};
