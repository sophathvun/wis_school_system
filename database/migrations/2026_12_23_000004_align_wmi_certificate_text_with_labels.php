<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $this->align(['student'=>141,'category'=>154.5,'school'=>168],-2);
    }

    public function down(): void
    {
        $this->align(['student'=>139,'category'=>152.5,'school'=>166],2);
    }

    private function align(array $positions,int $offset): void
    {
        DB::transaction(function()use($positions,$offset){
            foreach(DB::table('wmi_certificate_templates')->lockForUpdate()->get() as $template){
                $layout=json_decode($template->layout??'null',true);
                if(!is_array($layout))continue;
                $changed=false;
                foreach($positions as $field=>$y){
                    // Align the original default fields while retaining custom positions.
                    if(isset($layout[$field]['y'])&&(float)$layout[$field]['y']===(float)$y){
                        $layout[$field]['y']=$y+$offset;$changed=true;
                    }
                }
                if($changed)DB::table('wmi_certificate_templates')->where('id',$template->id)->update([
                    'layout'=>json_encode($layout),'version'=>$template->version+1,'updated_at'=>now(),
                ]);
            }
        });
    }
};
