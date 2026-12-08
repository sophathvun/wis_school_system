<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tb_gep_graduation',fn(Blueprint $table)=>$table->string('qr_token',40)->nullable()->unique());
        DB::table('tb_gep_graduation')->whereNotNull('certificate_number')->orderBy('id')->chunkById(200,function($rows){
            foreach($rows as $row)DB::table('tb_gep_graduation')->where('id',$row->id)->whereNull('qr_token')->update(['qr_token'=>Str::random(40)]);
        });
    }
    public function down(): void
    {
        Schema::table('tb_gep_graduation',function(Blueprint $table){$table->dropUnique(['qr_token']);$table->dropColumn('qr_token');});
    }
};
