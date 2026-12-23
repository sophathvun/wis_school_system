<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wmi_certificate_templates',function(Blueprint $table){
            $table->id();$table->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $table->string('award_type',20);$table->string('path');$table->string('original_name');$table->string('mime',60);
            $table->decimal('width_mm',8,2);$table->decimal('height_mm',8,2);$table->unsignedInteger('version')->default(1);
            $table->json('layout')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();$table->timestamps();$table->unique(['wmi_year_id','award_type']);
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void{Schema::dropIfExists('wmi_certificate_templates');}
};
