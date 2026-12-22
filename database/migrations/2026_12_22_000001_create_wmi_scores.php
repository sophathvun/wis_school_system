<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::create('wmi_scores',function(Blueprint $t){
        $t->id();$t->foreignId('registration_id')->unique()->constrained('wmi_registrations')->restrictOnDelete();
        $t->decimal('score_a',12,2)->nullable();$t->decimal('score_b',12,2)->nullable();$t->string('award',100)->nullable();
        $t->unsignedInteger('version')->default(1);$t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();
    });}
    public function down(): void {Schema::dropIfExists('wmi_scores');}
};
