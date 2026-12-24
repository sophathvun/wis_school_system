<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('wmi_answer_papers',function(Blueprint $t){
            $t->id();$t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();$t->string('grade',3);$t->string('set',1);
            $t->unsignedInteger('question_count');$t->json('choices');$t->json('draft_answers')->nullable();$t->json('draft_points')->nullable();
            $t->unsignedInteger('version')->default(1);$t->timestamps();$t->unique(['wmi_year_id','grade','set']);
        });
        Schema::create('wmi_answer_keys',function(Blueprint $t){
            $t->id();$t->foreignId('paper_id')->constrained('wmi_answer_papers')->restrictOnDelete();$t->unsignedInteger('revision');
            $t->json('answers');$t->json('points');$t->unsignedBigInteger('approved_by');$t->timestamps();$t->unique(['paper_id','revision']);
        });
        Schema::create('wmi_answer_sheets',function(Blueprint $t){
            $t->id();$t->foreignId('paper_id')->constrained('wmi_answer_papers')->restrictOnDelete();
            $t->foreignId('registration_id')->constrained('wmi_registrations')->restrictOnDelete();$t->string('token',24)->unique();
            $t->json('snapshot');$t->string('fingerprint',64);$t->timestamps();$t->unique(['paper_id','registration_id','fingerprint'],'wmi_sheet_snapshot_unique');
        });
        Schema::create('wmi_answer_scans',function(Blueprint $t){
            $t->id();$t->foreignId('sheet_id')->constrained('wmi_answer_sheets')->restrictOnDelete();
            $t->foreignId('key_id')->constrained('wmi_answer_keys')->restrictOnDelete();$t->string('image_path');$t->string('image_hash',64);
            $t->json('detected');$t->json('flags');$t->json('absence')->nullable();$t->json('responses')->nullable();
            $t->string('status',15)->default('pending');$t->string('attendance',10)->nullable();$t->decimal('score',8,2)->nullable();$t->unsignedInteger('score_version')->default(0);
            $t->unsignedBigInteger('uploaded_by');$t->unsignedBigInteger('verified_by')->nullable();$t->text('reason')->nullable();$t->timestamps();
            $t->unique(['sheet_id','key_id','image_hash'],'wmi_scan_image_unique');
        });
        Schema::create('wmi_answer_events',function(Blueprint $t){
            $t->id();$t->foreignId('paper_id')->constrained('wmi_answer_papers')->restrictOnDelete();$t->string('action',40);
            $t->unsignedBigInteger('user_id');$t->json('details');$t->timestamps();
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void{foreach(['wmi_answer_events','wmi_answer_scans','wmi_answer_sheets','wmi_answer_keys','wmi_answer_papers'] as $table)Schema::dropIfExists($table);}
};
