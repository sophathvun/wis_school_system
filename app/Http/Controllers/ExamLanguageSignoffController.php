<?php
namespace App\Http\Controllers;
use App\Models\{AcademicYear,SchoolInfo,Staff};
use App\Services\ExamLanguageSignoffs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ExamLanguageSignoffController
{
    private function campusStaff(int $campusId)
    {
        return Staff::with('position')->where('status',1)
            ->where(fn($q)=>$q->where('primary_campus_id',$campusId)->orWhereHas('campuses',fn($q)=>$q->where('tb_school_info.id',$campusId)->where('hrm_staff_campuses.status',1)))
            ->orderBy('name_en');
    }
    private function access(string $module): string{abort_unless(in_array($module,['g9','g12'],true),404);return $module==='g9'?\App\Support\G9NationalExamPermissions::class:\App\Support\G12NationalExamPermissions::class;}
    public function edit(Request $request,string $module,ExamLanguageSignoffs $service)
    {
        $access=$this->access($module);$ids=$access::campusIds($request->user(),'exam-language-edit');abort_unless($ids,403);
        $request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id','campus_id'=>'nullable|integer']);
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));$campusId=$request->integer('campus_id')?:$ids[0];abort_unless(in_array($campusId,$ids,true),403);
        $campuses=SchoolInfo::whereIn('id',$ids)->orderBy('campus_name_en')->get();$settings=$service->get($module,$year->id,$campusId);
        $staff=$this->campusStaff($campusId)->get();
        if($request->expectsJson())return response()->json(['campus_id'=>$campusId,'settings'=>$settings,'staff'=>$staff->map(fn($person)=>['id'=>$person->id,'name'=>$person->name_kh?:$person->name_en,'label'=>implode(' | ',array_filter([$person->name_kh,$person->name_en,$person->staff_code])),'position'=>$person->position?->name])]);
        return view($request->boolean('modal')?'shared.exam-language-signoff-content':'shared.exam-language-signoff',compact('module','year','campusId','campuses','settings','staff'));
    }
    public function save(Request $request,string $module)
    {
        $access=$this->access($module);$data=$request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id','campus_id'=>'required|integer',...collect(['prepared','approved'])->flatMap(fn($r)=>[$r.'_name'=>'nullable|string|max:255',$r.'_position'=>'nullable|string|max:255',$r.'_date'=>'nullable|date_format:Y-m-d'])->all()]);
        abort_unless($access::allows($request->user(),'exam-language-edit',(int)$data['campus_id']),403);AcademicYear::regular()->findOrFail($data['academic_year_id']);
        $request->validate(['prepared_staff_id'=>'nullable|integer','approved_staff_id'=>'nullable|integer']);
        foreach(['prepared','approved'] as $role){
            if(!$request->filled($role.'_staff_id'))continue;
            $person=$this->campusStaff((int)$data['campus_id'])->find($request->integer($role.'_staff_id'));
            if(!$person)throw \Illuminate\Validation\ValidationException::withMessages([$role.'_staff_id'=>'Select a staff member assigned to this campus.']);
            $data[$role.'_name']=$person->name_kh?:$person->name_en;
            $data[$role.'_position']=$person->position?->name;
        }
        $scope=['module'=>$module,'academic_year_id'=>$data['academic_year_id'],'campus_id'=>$data['campus_id']];$values=collect($data)->except(['academic_year_id','campus_id'])->map(fn($v)=>is_string($v)?(trim($v)?:null):$v)->all();
        DB::table('exam_language_signoffs')->upsert([$scope+$values+['updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]],['module','academic_year_id','campus_id'],[...array_keys($values),'updated_by','updated_at']);
        if($request->expectsJson())return response()->json(['message'=>'Statistics signature settings saved.']);
        return redirect()->route('exam-language-signoff.edit',['module'=>$module,'academic_year_id'=>$data['academic_year_id'],'campus_id'=>$data['campus_id']])->with('success','Statistics signature settings saved.');
    }
}
