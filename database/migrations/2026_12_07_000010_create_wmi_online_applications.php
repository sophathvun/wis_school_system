<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_registrations',fn(Blueprint $t)=>$t->string('registration_channel',20)->default('staff'));
        Schema::create('wmi_online_settings',function(Blueprint $t){
            $t->id();$t->foreignId('wmi_year_id')->unique()->constrained('wmi_years')->restrictOnDelete();
            $t->string('public_token',64)->unique();$t->boolean('enabled')->default(false);
            $t->dateTime('opens_at')->nullable();$t->dateTime('closes_at')->nullable();$t->text('instructions')->nullable();$t->text('payment_instructions')->nullable();$t->timestamps();
        });
        Schema::create('wmi_online_applications',function(Blueprint $t){
            $t->id();$t->string('reference',45)->unique();$t->string('token_hash',64)->unique();
            $t->foreignId('wmi_year_id')->constrained('wmi_years')->restrictOnDelete();
            $t->string('identity_hash',64);$t->unique(['wmi_year_id','identity_hash']);
            $t->string('status',30)->default('pending_review')->index();$t->json('information');
            $t->string('receipt_path');$t->string('receipt_name');$t->string('payment_reference',150);
            $t->text('review_note')->nullable();$t->unsignedBigInteger('payment_verified_by')->nullable();$t->timestamp('payment_verified_at')->nullable();
            $t->unsignedBigInteger('confirmed_by')->nullable();$t->timestamp('confirmed_at')->nullable();
            $t->foreignId('wmi_registration_id')->nullable()->unique()->constrained('wmi_registrations')->restrictOnDelete();$t->timestamps();
        });
        Schema::create('wmi_online_application_events',function(Blueprint $t){
            $t->id();$t->foreignId('application_id')->constrained('wmi_online_applications')->restrictOnDelete();
            $t->string('action',40);$t->unsignedBigInteger('user_id')->nullable();$t->text('note')->nullable();$t->json('details')->nullable();$t->timestamps();
        });
        \App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void
    {
        Schema::dropIfExists('wmi_online_application_events');Schema::dropIfExists('wmi_online_applications');Schema::dropIfExists('wmi_online_settings');
        Schema::table('wmi_registrations',fn(Blueprint $t)=>$t->dropColumn('registration_channel'));
    }
};
