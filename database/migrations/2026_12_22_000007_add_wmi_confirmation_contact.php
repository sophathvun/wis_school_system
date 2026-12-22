<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_online_applications',function(Blueprint $table){
            $table->string('confirmation_contact',20)->nullable();
            $table->unsignedBigInteger('confirmation_contact_by')->nullable();
            $table->timestamp('confirmation_contact_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('wmi_online_applications',fn(Blueprint $table)=>$table->dropColumn(['confirmation_contact','confirmation_contact_by','confirmation_contact_at']));
    }
};
