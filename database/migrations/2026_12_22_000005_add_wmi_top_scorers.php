<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_scores',fn(Blueprint $table)=>$table->boolean('top_scorer')->default(false));
        if(Schema::hasTable('access_permissions'))\App\Support\WmiPermissions::registerMissing();
    }
    public function down(): void { Schema::table('wmi_scores',fn(Blueprint $table)=>$table->dropColumn('top_scorer')); }
};
