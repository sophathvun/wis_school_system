<?php
namespace App\Http\Controllers;

use App\Models\{StudentSupportCase,StudentSupportEncounter};
use App\Services\{StudentSupport,StudentDiscipline,StudentDisciplineReport};
use App\Support\StudentSupportPermissions as Access;
use Illuminate\Http\Request;

class StudentDisciplineController
{
    private function save(callable $work): void
    {
        try{$work();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $error){
            if(!in_array($error->getStatusCode(),[409,422],true))throw $error;
            throw \Illuminate\Validation\ValidationException::withMessages(['discipline'=>$error->getMessage()?:'Please review the selected values.']);
        }
    }
    public function option(Request $r,StudentSupport $support,StudentDiscipline $discipline)
    {
        $program=$support->program($r);$r->validate(['campus_id'=>'required|integer']);$campus=$r->integer('campus_id');
        $this->save(fn()=>$discipline->saveOption($r,$program,$campus));
        if($r->expectsJson())return response()->json(['message'=>$r->filled('option_id')?'Configuration updated successfully.':'New configuration added successfully.']);
        return back()->with('success','Discipline configuration saved. Existing decisions retain their original labels and requirements.');
    }
    public function status(Request $r,StudentSupport $support,StudentDiscipline $discipline)
    {
        $program=$support->program($r);$r->validate(['campus_id'=>'required|integer']);
        $option=$discipline->setStatus($r,$program,$r->integer('campus_id'));
        return response()->json(['status'=>'success','active'=>$option->active,'version'=>$option->version])->header('Cache-Control','private, no-store');
    }
    public function deleteRelationship(Request $r,StudentSupport $support,StudentDiscipline $discipline)
    {
        $program=$support->program($r);$r->validate(['campus_id'=>'required|integer']);
        $this->save(fn()=>$discipline->deleteRelationship($r,$program,$r->integer('campus_id')));
        return response()->json(['message'=>'Relationship deleted successfully.']);
    }
    public function record(Request $r,StudentSupportCase $case,StudentDiscipline $discipline)
    {
        $this->save(fn()=>$discipline->record($r,$case));return redirect()->route('student-discipline.cases.show',['case'=>$case->id,'tab'=>'meetings'])->with('success','Meeting recorded. A consequence requiring approval is pending until reviewed.');
    }
    public function decision(Request $r,StudentSupportEncounter $encounter,StudentDiscipline $discipline)
    {
        $this->save(fn()=>$discipline->decision($r,$encounter));return redirect()->route('student-discipline.cases.show',['case'=>$encounter->case_id,'tab'=>'meetings'])->with('success','Decision updated and recorded in the case history.');
    }
    public function report(Request $r,StudentDisciplineReport $report)
    {
        $data=$report->build($r);$format=$r->input('format','print');abort_unless(in_array($format,['print','pdf','excel'],true),422);
        if($format!=='print')foreach($data['campus_ids'] as $id)abort_unless(Access::allows($r->user(),'export',$id),403);
        else foreach($data['campus_ids'] as $id)abort_unless(Access::allows($r->user(),'print',$id),403);
        if($format==='excel')return response(app(\App\Services\StudentDisciplineWorkbook::class)->create($data),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="Discipline-Campus-Summary.xlsx"','Cache-Control'=>'private, no-store']);
        if($format==='pdf')return \Barryvdh\DomPDF\Facade\Pdf::loadView('student-support.discipline-report-print',['report'=>$data,'pdf'=>true])->setPaper('a4','landscape')->download('Discipline-Campus-Summary.pdf');
        return response()->view('student-support.discipline-report-print',['report'=>$data])->header('Cache-Control','private, no-store');
    }

    public function issues(Request $r,StudentSupport $support,StudentDiscipline $discipline)
    {
        return $this->categories($r,$support,$discipline,'issue');
    }

    public function categories(Request $r,StudentSupport $support,StudentDiscipline $discipline,string $kind='category')
    {
        $program=$support->program($r);
        $data=$r->validate(['campus_id'=>'required|integer|min:1','format'=>'required|in:print,excel,pdf']);
        $campus=(int)$data['campus_id'];$format=$data['format'];
        abort_unless(Access::allows($r->user(),'settings',$campus)&&Access::allows($r->user(),$format==='print'?'print':'export',$campus),403);
        $specificIssues=$kind==='issue';
        $options=$discipline->options($program);$parents=$options->where('kind','category')->keyBy('id');
        $categories=$options->where('kind',$kind)->values();
        if($specificIssues)$categories=$categories->sortBy(fn($issue)=>[$parents->get($issue->parent_id)?->sort_order??PHP_INT_MAX,$issue->parent_id,$issue->sort_order,$issue->id])->values()->map(function($issue)use($parents){
            $parent=$parents->get($issue->parent_id);$issue->category_name_kh=$parent?->name_kh;$issue->category_name_en=$parent?->name_en;return $issue;
        });
        $title=$specificIssues?'Specific Issue List':'Case Categories';$filename=$specificIssues?'Specific-Issue-List':'Case-Categories';
        $branding=\App\Models\BrandingSetting::query()->first();
        if($format==='excel')return response(app(\App\Services\StudentDisciplineCategoriesWorkbook::class)->create($categories,$specificIssues,$branding?->report_logo_1_path),200,[
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="'.$filename.'.xlsx"','Cache-Control'=>'private, no-store']);
        $pdf=$format==='pdf';
        if($pdf)return response(app(\App\Support\StudentSupportCasePdf::class)->render(get_defined_vars(),'student-support.categories-print',$title),200,[
            'Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$filename.'.pdf"','Cache-Control'=>'private, no-store']);
        return response()->view('student-support.categories-print',get_defined_vars())->header('Cache-Control','private, no-store');
    }
}
