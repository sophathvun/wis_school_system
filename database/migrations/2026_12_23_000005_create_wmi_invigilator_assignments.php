<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_years',fn(Blueprint $t)=>$t->unsignedInteger('invigilator_version')->default(0));
        Schema::create('wmi_invigilators',function(Blueprint $t){
            $t->id();$t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $t->string('code',60);$t->string('name');$t->string('gender',1);$t->string('phone',40);
            $t->string('position',150);$t->string('campus',150);$t->timestamps();$t->unique(['wmi_year_id','code']);
        });
        Schema::create('wmi_invigilator_assignments',function(Blueprint $t){
            $t->id();$t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $t->foreignId('wmi_exam_center_id')->constrained('wmi_exam_centers')->restrictOnDelete();
            $t->unsignedInteger('room_no');$t->unsignedTinyInteger('slot');
            $t->foreignId('invigilator_id')->constrained('wmi_invigilators')->restrictOnDelete();
            $t->string('attendance',10)->default('present');
            $t->foreignId('substitute_id')->nullable()->constrained('wmi_invigilators')->restrictOnDelete();
            $t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();
            $t->unique(['wmi_exam_center_id','room_no','slot'],'wmi_invigilator_room_slot_unique');
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void
    {
        Schema::dropIfExists('wmi_invigilator_assignments');Schema::dropIfExists('wmi_invigilators');
        Schema::table('wmi_years',fn(Blueprint $t)=>$t->dropColumn('invigilator_version'));
    }
};
