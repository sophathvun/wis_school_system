<?php
namespace App\Http\Controllers;
use App\Models\{AcademicYear,SchoolInfo};
use App\Services\ExamLanguageSignoffs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ExamLanguageSignoffController
{
    private function access(string $module): string{abort_unless(in_array($module,['g9','g12'],true),404);return $module==='g9'?\App\Support\G9NationalExamPermissions::class:\App\Support\G12NationalExamPermissions::class;}
    public function edit(Request $request,string $module,ExamLanguageSignoffs $service)
    {
        $access=$this->access($module);$ids=$access::campusIds($request->user(),'exam-language-edit');abort_unless($ids,403);
        $request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id','campus_id'=>'nullable|integer']);
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));$campusId=$request->integer('campus_id')?:$ids[0];abort_unless(in_array($campusId,$ids,true),403);
        $campuses=SchoolInfo::whereIn('id',$ids)->orderBy('campus_name_en')->get();$settings=$service->get($module,$year->id,$campusId);
        return view('shared.exam-language-signoff',compact('module','year','campusId','campuses','settings'));
    }
    public function save(Request $request,string $module)
    {
        $access=$this->access($module);$data=$request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id','campus_id'=>'required|integer',...collect(['prepared','approved'])->flatMap(fn($r)=>[$r.'_name'=>'nullable|string|max:255',$r.'_position'=>'nullable|string|max:255',$r.'_date'=>'nullable|date_format:Y-m-d'])->all()]);
        abort_unless($access::allows($request->user(),'exam-language-edit',(int)$data['campus_id']),403);AcademicYear::regular()->findOrFail($data['academic_year_id']);
        $scope=['module'=>$module,'academic_year_id'=>$data['academic_year_id'],'campus_id'=>$data['campus_id']];$values=collect($data)->except(['academic_year_id','campus_id'])->map(fn($v)=>is_string($v)?(trim($v)?:null):$v)->all();
        DB::table('exam_language_signoffs')->upsert([$scope+$values+['updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]],['module','academic_year_id','campus_id'],[...array_keys($values),'updated_by','updated_at']);
        return redirect()->route('exam-language-signoff.edit',['module'=>$module,'academic_year_id'=>$data['academic_year_id'],'campus_id'=>$data['campus_id']])->with('success','Statistics signature settings saved.');
    }
}
