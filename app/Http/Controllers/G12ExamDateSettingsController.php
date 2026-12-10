<?php
namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Support\G12NationalExamPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class G12ExamDateSettingsController
{
    public function edit(Request $request)
    {
        abort_unless(Access::allows($request->user(),'exam-date-settings'),403);
        $request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id']);
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $years=AcademicYear::regular()->orderByDesc('academic_year')->get();
        $setting=DB::table('g12_exam_date_settings')->where('academic_year_id',$year->id)->first();
        if($request->expectsJson())return response()->json(['academic_year_id'=>$year->id,'academic_year'=>$year->academic_year,'exam_date'=>$setting->exam_date??'','version'=>$setting->version??0]);
        $modal=$request->boolean('modal');
        return view($modal?'g12-national-exams.exam-date-settings-content':'g12-national-exams.exam-date-settings',compact('year','years','setting','modal'));
    }

    public function save(Request $request)
    {
        abort_unless(Access::allows($request->user(),'exam-date-settings'),403);
        if(blank($request->input('exam_date')))$request->merge(['exam_date'=>null]);
        $data=$request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id','exam_date'=>'nullable|date_format:Y-m-d','version'=>'required|integer|min:0']);
        $version=DB::transaction(function()use($request,$data){
            AcademicYear::regular()->whereKey($data['academic_year_id'])->lockForUpdate()->firstOrFail();
            $saved=DB::table('g12_exam_date_settings')->where('academic_year_id',$data['academic_year_id'])->first();
            abort_unless((int)($saved->version??0)===(int)$data['version'],409,'The exam date has changed. Refresh the settings before saving again.');
            $values=['exam_date'=>$data['exam_date'],'version'=>($saved->version??0)+1,'updated_by'=>$request->user()->id,'updated_at'=>now()];
            if($saved)DB::table('g12_exam_date_settings')->where('id',$saved->id)->update($values);
            else DB::table('g12_exam_date_settings')->insert($values+['academic_year_id'=>$data['academic_year_id'],'created_at'=>now()]);
            return $values['version'];
        });
        if($request->expectsJson())return response()->json(['message'=>'G12 exam date saved for this academic year.','version'=>$version]);
        return redirect()->route('g12-national-exams.exam-date-settings',['academic_year_id'=>$data['academic_year_id']])->with('success','G12 exam date saved for this academic year.');
    }
}
