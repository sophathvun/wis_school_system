<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('access_permissions')->insertOrIgnore(['code'=>'student-council.view','module'=>'student-council','action'=>'view','name'=>'View Student Council','created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        // Keep permission assignments intact on rollback.
    }
};
