<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('wmi_exam_centers',function(Blueprint $table){$table->string('map_image_path')->nullable();$table->text('map_url')->nullable();}); }
    public function down(): void { Schema::table('wmi_exam_centers',fn(Blueprint $table)=>$table->dropColumn(['map_image_path','map_url'])); }
};
