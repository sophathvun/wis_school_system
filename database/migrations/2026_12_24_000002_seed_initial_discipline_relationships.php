<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('student_support_discipline_options'))return;
        $defaults=[
            ['GRANDFATHER','Grandfather','ជីតា'],['GRANDMOTHER','Grandmother','ជីដូន'],
            ['UNCLE','Uncle','ពូ'],['AUNT','Aunt','មីង'],
            ['BROTHER','Brother','បងប្រុស'],['SISTER','Sister','បងស្រី'],['OTHER','Other','ផ្សេងៗ'],
        ];
        foreach(['wis','gep'] as $program)DB::transaction(function()use($program,$defaults){
            if(DB::table('student_support_discipline_options')->where('program',$program)->where('kind','relationship')->exists())return;
            foreach($defaults as $index=>[$code,$english,$khmer]){
                DB::table('student_support_discipline_options')->insertOrIgnore(['program'=>$program,'kind'=>'relationship','code'=>'REL-'.$code,'name_en'=>$english,'name_kh'=>$khmer,'active'=>true,'requires_approval'=>false,'requires_document'=>false,'sort_order'=>$index+1,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
    }
    public function down(): void
    {
        // Relationship IDs may be retained in saved referrals; preserve their history.
    }
};
