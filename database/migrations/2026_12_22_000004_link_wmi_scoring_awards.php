<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_scores',fn(Blueprint $table)=>$table->foreignId('award_id')->nullable()->constrained('wmi_awards')->nullOnDelete());
        DB::table('wmi_scores')->whereNotNull('award')->orderBy('id')->chunkById(200,function($rows){
            foreach($rows as $row){
                $key=mb_strtolower(preg_replace('/\s+/u',' ',trim($row->award)));
                $id=DB::table('wmi_awards')->where('name_key',$key)->value('id');
                if($id)DB::table('wmi_scores')->where('id',$row->id)->update(['award_id'=>$id]);
            }
        });
    }
    public function down(): void
    {
        Schema::table('wmi_scores',fn(Blueprint $table)=>$table->dropConstrainedForeignId('award_id'));
    }
};
