<?php
namespace App\Http\Controllers;

use App\Models\{GepReportSignatory,SchoolInfo,Staff};
use App\Support\GepReportSignatoryPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepReportSignatoryController
{
    private function campusStaff(int $campus)
    {
        return Staff::with('position:id,name')->where('status',true)
            ->where(fn($query)=>$query->where('primary_campus_id',$campus)
                ->orWhereHas('campuses',fn($query)=>$query->where('tb_school_info.id',$campus)->where('hrm_staff_campuses.status',true)));
    }

    public function index(Request $request)
    {
        $campuses=Access::campuses($request->user());abort_unless($campuses->isNotEmpty(),403);
        $filterCampuses=Access::campuses($request->user(),'filter');
        $filters=$request->validate(['campus_id'=>['nullable','integer','min:1']]);
        if(!empty($filters['campus_id']))abort_unless(Access::allows($request->user(),'filter',(int)$filters['campus_id']),403);
        $visible=empty($filters['campus_id'])?$campuses:$campuses->where('id',(int)$filters['campus_id'])->values();
        $assignments=GepReportSignatory::whereIn('campus_id',$visible->pluck('id'))->get()->keyBy('campus_id');
        $permissions=$visible->mapWithKeys(fn($campus)=>[$campus->id=>collect(['assign','edit'])->mapWithKeys(fn($action)=>[$action=>Access::allows($request->user(),$action,(int)$campus->id)])->all()]);
        $canManage=$permissions->contains(fn($actions)=>$actions['assign']||$actions['edit']);
        // Only names, staff codes, and positions are needed for this report setting.
        $staffByCampus=$visible->mapWithKeys(fn($campus)=>[$campus->id=>($permissions[$campus->id]['assign']||$permissions[$campus->id]['edit'])
            ?$this->campusStaff((int)$campus->id)->orderBy('name_en')->orderBy('id')->get(['id','staff_code','name_en','name_kh','position_id']):collect()]);
        return view('gep.report-signatories',compact('campuses','filterCampuses','filters','visible','assignments','permissions','staffByCampus','canManage'));
    }

    public function save(Request $request)
    {
        $data=$request->validate([
            'campus_id'=>['required','integer','min:1'],'version'=>['required','integer','min:0'],
            'prepared_by_staff_id'=>['required','integer'],'approved_by_staff_id'=>['required','integer'],
        ]);
        abort_unless(Access::allows($request->user(),'view',(int)$data['campus_id']),403);
        $record=DB::transaction(function()use($request,$data){
            SchoolInfo::whereKey($data['campus_id'])->where('status',true)->lockForUpdate()->firstOrFail();
            $record=GepReportSignatory::where('campus_id',$data['campus_id'])->lockForUpdate()->first();
            abort_unless(Access::allows($request->user(),$record?'edit':'assign',(int)$data['campus_id']),403);
            if(($record?->version??0)!==(int)$data['version'])throw ValidationException::withMessages(['version'=>'This campus assignment changed. Refresh the page before saving again.']);
            $values=['campus_id'=>$data['campus_id'],'updated_by'=>$request->user()->id,'version'=>($record?->version??0)+1];
            foreach(['prepared','approved'] as $role){
                $member=$this->campusStaff((int)$data['campus_id'])->lockForUpdate()->find($data[$role.'_by_staff_id']);
                if(!$member)throw ValidationException::withMessages([$role.'_by_staff_id'=>'Choose an active HRM staff member assigned to this campus.']);
                $values[$role.'_by_staff_id']=$member->id;
                $values[$role.'_by_name']=trim($member->name_en??'')?:trim($member->name_kh??'');
                $values[$role.'_by_position']=$member->position?->name;
            }
            if($record)$record->update($values);
            else $record=GepReportSignatory::create($values+['created_by'=>$request->user()->id]);
            return $record;
        });
        return response()->json(['message'=>'Report signatories saved.','data'=>$record]);
    }
}
