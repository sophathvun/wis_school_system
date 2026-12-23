<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_online_settings',fn(Blueprint $t)=>$t->string('telegram_group_url',255)->nullable());
        $year=DB::table('wmi_years')->where('year',2027)->value('id');
        if($year){
            DB::table('wmi_online_settings')->insertOrIgnore(['wmi_year_id'=>$year,'public_token'=>\Illuminate\Support\Str::random(48),'enabled'=>false,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('wmi_online_settings')->where('wmi_year_id',$year)->update(['telegram_group_url'=>'https://t.me/+Tq88uoPGyK8zMGQ1']);
        }
    }
    public function down(): void{Schema::table('wmi_online_settings',fn(Blueprint $t)=>$t->dropColumn('telegram_group_url'));}
};
