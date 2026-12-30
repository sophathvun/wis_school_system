<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach(['print'=>'Print Student Council Members','export'=>'Export Student Council Members'] as $action=>$name)DB::table('access_permissions')->insertOrIgnore(['code'=>'student-council.'.$action,'module'=>'student-council','action'=>$action,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void {}
};
