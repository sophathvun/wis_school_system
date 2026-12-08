<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tb_gep_report_signatories',function(Blueprint $table){
            $table->date('prepared_on')->nullable()->change();
            $table->date('approved_on')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep legacy dates nullable: restoring NOT NULL would reject assignments saved without dates.
    }
};
