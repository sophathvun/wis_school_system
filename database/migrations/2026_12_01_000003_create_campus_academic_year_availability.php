<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('campus_academic_year_availability', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('campus_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->boolean('is_operating')->default(true);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['campus_id', 'academic_year_id'], 'campus_year_availability_unique');
            $table->index(['academic_year_id', 'is_operating'], 'campus_year_operating_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_academic_year_availability');
    }
};
