<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_awards',fn(Blueprint $table)=>$table->unsignedInteger('sort_order')->default(1)->index());
    }
    public function down(): void
    {
        Schema::table('wmi_awards',function(Blueprint $table){$table->dropIndex(['sort_order']);$table->dropColumn('sort_order');});
    }
};
