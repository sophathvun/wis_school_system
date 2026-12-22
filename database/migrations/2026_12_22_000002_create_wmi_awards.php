<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wmi_awards',function(Blueprint $table){
            $table->id();$table->string('name',100);$table->string('name_key',100)->unique();
            $table->decimal('discount',5,2)->default(0);$table->boolean('status')->default(true);$table->timestamps();
        });
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void { Schema::dropIfExists('wmi_awards'); }
};
