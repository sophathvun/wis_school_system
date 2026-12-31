<?php

use App\Support\StudentSupportPermissions as Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (['discipline','discipline-all','refer'] as $action) {
            DB::table('access_permissions')->updateOrInsert(['code'=>Access::MODULE.'.'.$action], [
                'module'=>Access::MODULE,'action'=>$action,'name'=>Access::ACTIONS[$action],
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }
    public function down(): void
    {
        DB::table('access_permissions')->where('code',Access::MODULE.'.discipline-all')->delete();
        DB::table('access_permissions')->where('code',Access::MODULE.'.discipline')->update(['name'=>'View discipline cases']);
        DB::table('access_permissions')->where('code',Access::MODULE.'.refer')->update(['name'=>'Submit student referrals']);
    }
};
