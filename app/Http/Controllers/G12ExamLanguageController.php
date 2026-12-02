<?php

namespace App\Http\Controllers;

use App\Models\{AcademicYear,G12ExamLanguageSelection,StudentEnrollment};
use App\Services\G12ExamLanguageChoices;
use App\Support\G12NationalExamPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class G12ExamLanguageController
{
    private function validateFilters(Request $request): void
    {
        $request->validate(['academic_year_id'=>'nullable|integer|exists:tb_academic_year,id',
            'campus_id'=>'nullable|integer','class_id'=>'nullable|integer','group_id'=>['nullable','regex:/^(?:(?:session|group):)?[0-9]+$/'],'student_id'=>'nullable|integer',
            'exam_stream'=>'nullable|in:science,social_science','search'=>'nullable|string|max:255','page'=>'nullable|integer|min:1','per_page'=>'nullable|in:25,50,75,100,all']);
        $request->validate(['exam_language'=>['nullable',Rule::in(['english','khmer','not_exam','unselected'])]]);
    }

    public function index(Request $request,G12ExamLanguageChoices $forms)
    {
        $this->validateFilters($request);
        $base=$forms->base($request);
        $years=AcademicYear::whereIn('id',(clone $base)->select('academic_year_id'))->orderByDesc('academic_year')->get();
        if(!$request->filled('academic_year_id')&&$years->isNotEmpty())$request->merge(['academic_year_id'=>$years->firstWhere('lifecycle_status','started')?->id??$years->first()->id]);
        $optionsQuery=(clone $base)->where('academic_year_id',$request->integer('academic_year_id'));
        \App\Support\CampusAcademicYear::apply($optionsQuery,$request->integer('academic_year_id'),'tb_student_enrollment.campus_id');
        $options=$optionsQuery->with(['campus','schoolClass','schoolGroup','session','student'])->get();
        $campuses=$options->pluck('campus')->filter()->unique('id')->sortBy('campus_name_en');
        if($request->filled('campus_id'))$options=$options->where('campus_id',$request->integer('campus_id'));
        $classes=$options->pluck('schoolClass')->filter()->unique('id')->sortBy('class_name',SORT_NATURAL);
        if($request->filled('class_id'))$options=$options->where('class_id',$request->integer('class_id'));
        $groups=$options->filter(fn($e)=>$forms::groupLabel($e)!=='')->map(fn($e)=>(object)['id'=>$forms::groupKey($e),'group_name'=>$forms::groupLabel($e)])->unique('id')->sortBy('group_name');
        if($request->filled('group_id'))$options=$options->filter(fn($e)=>$forms::matchesGroup($e,(string)$request->input('group_id')));
        $students=$options->pluck('student')->filter()->unique('id')->sortBy('full_name_en');
        $records=$forms->rows($request);$total=$records->count();
        $selections=G12ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'))->whereIn('student_id',$records->pluck('student_id'))->get()->keyBy('student_id');
        $languageSummary=array_fill_keys(['khmer','english','not_exam','unselected'],['total'=>0,'male'=>0,'female'=>0]);
        foreach($records as $record){
            $language=$selections->get($record->student_id)?->exam_language??'unselected';
            $languageSummary[$language]['total']++;
            $gender=match(mb_strtolower(trim((string)$record->student->gender))){'male','m','ប្រុស'=>'male','female','f','ស្រី'=>'female',default=>null};
            if($gender)$languageSummary[$language][$gender]++;
        }
        $size=$request->input('per_page','25');$perPage=$size==='all'?max(1,$total):(int)$size;
        $page=max(1,min($request->integer('page',1),(int)ceil(max(1,$total)/$perPage)));
        $records=new \Illuminate\Pagination\LengthAwarePaginator($records->forPage($page,$perPage)->values(),$total,$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
        $records->getCollection()->loadMissing(['student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthProvince']);
        $editCampuses=Access::campusIds($request->user(),'exam-language-edit');
        return view('g12-national-exams.exam-language',compact('years','campuses','classes','groups','students','records','editCampuses','selections','languageSummary'));
    }

    public function save(Request $request,StudentEnrollment $enrollment,G12ExamLanguageChoices $forms)
    {
        abort_unless(Access::allows($request->user(),'exam-language-edit',(int)$enrollment->campus_id),403);
        abort_unless($forms->base($request,'exam-language-edit')->whereKey($enrollment->id)->exists(),422,'Only eligible Grade 12 enrollments can be updated.');
        \App\Support\CampusAcademicYear::assertOperating((int)$enrollment->campus_id,(int)$enrollment->academic_year_id);
        $request->merge(['reason'=>trim((string)$request->input('reason'))]);
        $data=$request->validate(['exam_language'=>['required',Rule::in(['english','khmer','not_exam'])],
            'exam_stream'=>['nullable','required_unless:exam_language,not_exam',Rule::in(['science','social_science'])],
            'reason'=>['nullable','required_if:exam_language,not_exam','string','max:2000'],'version'=>'required|integer|min:0']);
        $selection=DB::transaction(function()use($enrollment,$request,$data){
            // Serialize choices across duplicate placements for the same student/year.
            DB::table('tb_student')->where('id',$enrollment->student_id)->lockForUpdate()->first();
            $selection=G12ExamLanguageSelection::where('academic_year_id',$enrollment->academic_year_id)->where('student_id',$enrollment->student_id)->lockForUpdate()->first();
            abort_unless((int)($selection?->version??0)===(int)$data['version'],409,'This selection changed since you opened it. Refresh the page before editing again.');
            $selection??=new G12ExamLanguageSelection(['academic_year_id'=>$enrollment->academic_year_id,'student_id'=>$enrollment->student_id]);
            $selection->fill(['exam_stream'=>$data['exam_language']==='not_exam'?null:$data['exam_stream'],'exam_language'=>$data['exam_language'],'reason'=>$data['exam_language']==='not_exam'?$data['reason']:null,
                'version'=>($selection->exists?$selection->version:0)+1,'updated_by'=>$request->user()->id])->save();
            return $selection;
        });
        return response()->json(['message'=>'Exam language selection saved.','selection'=>$selection->only(['exam_language','exam_stream','reason','version'])])->header('Cache-Control','private, no-store');
    }

}
