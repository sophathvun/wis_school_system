<?php
namespace App\Http\Controllers;

use App\Support\ProgramWorkspace;
use App\Models\{AcademicYear,SchoolInfo,StudentEnrollment,StudentCouncilMember,StudentCouncilPosition};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentCouncilController
{
    private function campuses(Request $request,string $action='view'): array
    {
        return \App\Support\StudentCouncilAccess::campuses($request,$action);
    }
    private function memberQuery(array $campuses)
    {
        return StudentCouncilMember::whereHas('enrollment',fn($query)=>$query->whereIn('campus_id',$campuses));
    }
    public function index(Request $request)
    {
        $campusIds=$this->campuses($request);abort_unless($campusIds,403);
        $tabs=[
            'students'=>['Stu. Council Member','ti-users-group','Student Council Members','Manage the students representing your school.'],
            'certificates'=>['Stu. Certificates','ti-certificate','Student Certificates','Prepare certificates for student council members.'],
            'settings'=>['Settings','ti-settings','Student Council Settings','Configure student council positions and certificate preferences.'],
        ];
        $request->validate(['tab'=>'nullable|in:students,certificates,settings','academic_year_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1','leadership_position'=>'nullable|string|max:150','student_id'=>'nullable|integer|min:1','format'=>'nullable|in:print,excel,pdf']);
        $activeTab=$request->input('tab')?:'students';
        $formCampuses=SchoolInfo::whereIn('id',$campusIds)->orderBy('campus_name_en')->get();
        $campuses=SchoolInfo::whereIn('id',$campusIds)->operatingInYear($request->integer('academic_year_id')?:null)->orderBy('campus_name_en')->get();
        if($request->filled('campus_id'))abort_unless(in_array($request->integer('campus_id'),$campusIds,true),403);
        $years=AcademicYear::regular()->orderByDesc('academic_year')->get();
        $yearBase=$this->memberQuery($campusIds);
        if($request->filled('academic_year_id'))$yearBase->whereHas('enrollment',fn($query)=>$query->where('academic_year_id',$request->integer('academic_year_id')));
        $positions=(clone $yearBase)->distinct()->orderBy('leadership_position')->pluck('leadership_position');
        $base=clone $yearBase;
        $scope=function($query)use($request){
            if($request->filled('academic_year_id'))$query->where('academic_year_id',$request->integer('academic_year_id'));
            if($request->filled('campus_id'))$query->where('campus_id',$request->integer('campus_id'));
        };
        $base->whereHas('enrollment',$scope);
        $students=(clone $base)->with('enrollment.student')->get(['id','enrollment_id'])->pluck('enrollment.student')->filter()->unique('id')->sortBy('full_name_en')->values();
        if($request->filled('leadership_position'))$base->where('leadership_position',$request->input('leadership_position'));
        if($request->filled('student_id'))$base->whereHas('enrollment',fn($query)=>$query->where('student_id',$request->integer('student_id')));
        $base->with(['enrollment.student','enrollment.academicYear','enrollment.campus','enrollment.grade','enrollment.schoolClass','enrollment.session','enrollment.schoolGroup'])->leadershipOrder();
        $printCampuses=$this->campuses($request,'print');$exportCampuses=$this->campuses($request,'export');
        if($request->filled('format')){
            $format=$request->input('format');$allowed=$format==='print'?$printCampuses:$exportCampuses;abort_unless($allowed,403);
            if($request->filled('campus_id'))abort_unless(in_array($request->integer('campus_id'),$allowed,true),403);
            $base->whereHas('enrollment',fn($query)=>$query->whereIn('campus_id',$allowed));
            $rows=app(\App\Support\StudentCouncilMemberReport::class)->rows($base->get(),StudentCouncilPosition::withTrashed()->orderByDesc('id')->get()->unique('name_en'));
            $branding=\App\Models\BrandingSetting::query()->first();$yearLabel=$years->firstWhere('id',$request->integer('academic_year_id'))?->academic_year;
            $pdf=$format==='pdf';$filename='Student-Leadership-Members';
            if($format==='excel')return response(app(\App\Services\StudentCouncilMembersWorkbook::class)->create($rows,$branding?->report_logo_1_path,$yearLabel),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="'.$filename.'.xlsx"','Cache-Control'=>'private, no-store']);
            if($pdf)return response(app(\App\Support\StudentSupportCasePdf::class)->render(compact('rows','branding','yearLabel','pdf'),'student-council.members-print',\App\Support\StudentCouncilMemberReport::TITLE_EN),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$filename.'.pdf"','Cache-Control'=>'private, no-store']);
            return response()->view('student-council.members-print',compact('rows','branding','yearLabel','pdf'))->header('Cache-Control','private, no-store');
        }
        if($activeTab==='certificates')$base->with('certificate');
        $certificatePayload=$activeTab==='certificates'?app(\App\Services\StudentCouncilCertificates::class)->payload($request,clone $base):[];
        $members=$base->paginate(20)->withQueryString();
        $createCampuses=$this->campuses($request,'create');$updateCampuses=$this->campuses($request,'update');$deleteCampuses=$this->campuses($request,'delete');
        $canManagePositions=(bool)$this->campuses($request,'settings');
        $positionList=StudentCouncilPosition::orderBy('sort_order')->orderBy('name_en')->orderBy('id')->get();
        $memberPositions=$positionList->where('is_active',true)->values();
        return view('student-council.index',get_defined_vars());
    }

    public function students(Request $request)
    {
        $ids=array_values(array_unique([...$this->campuses($request,'create'),...$this->campuses($request,'update')]));abort_unless($ids,403);
        $request->validate(['academic_year_id'=>'required|integer|min:1','campus_id'=>'required|integer|min:1','q'=>'nullable|string|max:100','selected_id'=>'nullable|integer|min:1']);
        abort_unless(in_array($request->integer('campus_id'),$ids,true),403);
        $scope=StudentEnrollment::with(['student','academicYear','campus','grade','schoolClass','session','schoolGroup'])->where('campus_id',$request->integer('campus_id'))->where('academic_year_id',$request->integer('academic_year_id'));
        $query=(clone $scope)->where('status',true)->whereIn('enrollment_status',['active','completed']);
        if($request->filled('q')){$term='%'.$request->input('q').'%';$query->whereHas('student',fn($student)=>$student->where('student_id','like',$term)->orWhere('full_name_en','like',$term)->orWhere('full_name_kh','like',$term));}
        $rows=$query->orderBy('student_id')->limit(25)->get();
        if($request->filled('selected_id')&& !$rows->contains('id',$request->integer('selected_id'))){$selected=(clone $scope)->find($request->integer('selected_id'));if($selected)$rows->push($selected);}
        return response()->json($rows->map(function($enrollment){
            $student=$enrollment->student;
            $grade=trim(preg_replace('/^(?:Grade\s*|G(?=\d))/i','',$enrollment->grade?->grade_short_name?:$enrollment->grade?->grade??''));
            $class=trim($enrollment->schoolClass?->class_name??'');$gradeClass=preg_match('/^\d/',$class)?$class:$grade.$class;
            return ['id'=>$enrollment->id,'label'=>implode(' | ',array_filter([$student?->student_id,$student?->full_name_kh,$student?->full_name_en,$gradeClass])),
                'student_id'=>$student?->student_id,'name_kh'=>$student?->full_name_kh,'name_en'=>$student?->full_name_en,'photo_url'=>$student?->photo_path?asset('storage/'.$student->photo_path):null,
                'academic_year'=>$enrollment->academicYear?->academic_year,'campus_name'=>$enrollment->campus?->campus_name_en,'campus_name_kh'=>$enrollment->campus?->campus_name_kh,'placement'=>implode(' - ',array_filter([$enrollment->campus?->campus_name_en,$gradeClass,$enrollment->session?->session_short_name?:$enrollment->schoolGroup?->group_name]))];
        }))->header('Cache-Control','private, no-store');
    }

    public function store(Request $request){return $this->saveMember($request);}
    public function storePosition(Request $request){return $this->savePosition($request);}
    public function updatePosition(Request $request,StudentCouncilPosition $position){return $this->savePosition($request,$position);}
    private function savePosition(Request $request,?StudentCouncilPosition $position=null)
    {
        abort_unless($this->campuses($request,'settings'),403);
        $request->merge(['name_en'=>trim((string)$request->input('name_en')),'name_kh'=>trim((string)$request->input('name_kh'))]);
        $data=$request->validate(['name_en'=>['required','string','max:150',\Illuminate\Validation\Rule::unique('student_council_positions','name_en')->whereNull('deleted_at')->ignore($position?->id)],'name_kh'=>'nullable|string|max:150','sort_order'=>'required|integer|min:0|max:99999','is_active'=>'required|boolean','version'=>$position?'required|integer|min:1':'nullable|integer']);
        DB::transaction(function()use($data,$position){
            if($position){$locked=StudentCouncilPosition::lockForUpdate()->findOrFail($position->id);abort_unless($locked->version===(int)$data['version'],409,'This position changed. Reload before editing.');$locked->fill(collect($data)->except('version')->all());$locked->version++;$locked->save();}
            else StudentCouncilPosition::create(collect($data)->except('version')->all());
        });
        return redirect()->route('student-council.index',['tab'=>'settings'])->with('success',$position?'Position updated.':'Position added.');
    }
    public function togglePosition(Request $request,StudentCouncilPosition $position)
    {
        abort_unless($this->campuses($request,'settings'),403);
        $data=$request->validate(['is_active'=>'required|boolean','version'=>'required|integer|min:1']);
        DB::transaction(function()use($data,$position){$locked=StudentCouncilPosition::lockForUpdate()->findOrFail($position->id);abort_unless($locked->version===(int)$data['version'],409,'This position changed. Reload before updating.');$locked->is_active=(bool)$data['is_active'];$locked->version++;$locked->save();});
        return redirect()->route('student-council.index',['tab'=>'settings'])->with('success','Position status updated.');
    }
    public function destroyPosition(Request $request,StudentCouncilPosition $position)
    {
        abort_unless($this->campuses($request,'settings'),403);
        $data=$request->validate(['version'=>'required|integer|min:1']);
        DB::transaction(function()use($data,$position){$locked=StudentCouncilPosition::lockForUpdate()->findOrFail($position->id);abort_unless($locked->version===(int)$data['version'],409,'This position changed. Reload before deleting.');$locked->delete();});
        return redirect()->route('student-council.index',['tab'=>'settings'])->with('success','Position deleted.');
    }
    public function update(Request $request,StudentCouncilMember $member){return $this->saveMember($request,$member);}
    private function saveMember(Request $request,?StudentCouncilMember $member=null)
    {
        $ids=$this->campuses($request,$member?'update':'create');abort_unless($ids,403);
        if($member)abort_unless($member->enrollment&&in_array((int)$member->enrollment->campus_id,$ids,true),403);
        $data=$request->validate(['enrollment_id'=>'required|integer','academic_year_id'=>'required|integer','campus_id'=>'required|integer','leadership_position'=>'required|string|max:150','service_from'=>'required|date_format:Y-m-d','service_to'=>'required|date_format:Y-m-d|after_or_equal:service_from','status'=>'required|in:active,completed','version'=>$member?'required|integer|min:1':'nullable|integer']);
        $enrollment=StudentEnrollment::whereKey($data['enrollment_id'])->whereIn('campus_id',$ids)->first();abort_unless($enrollment,403);
        if((int)$enrollment->academic_year_id!==(int)$data['academic_year_id']||(int)$enrollment->campus_id!==(int)$data['campus_id'])throw \Illuminate\Validation\ValidationException::withMessages(['enrollment_id'=>'Select a student from the chosen academic year and campus.']);
        if((!$member||$member->enrollment_id!==$enrollment->id)&&(!$enrollment->status||!in_array($enrollment->enrollment_status,['active','completed'],true)))throw \Illuminate\Validation\ValidationException::withMessages(['enrollment_id'=>'Select an active or completed enrollment.']);
        unset($data['academic_year_id'],$data['campus_id']);
        $data['leadership_position']=trim($data['leadership_position']);
        if($data['leadership_position']==='')throw \Illuminate\Validation\ValidationException::withMessages(['leadership_position'=>'Enter a leadership position.']);
        if($member?->leadership_position!==$data['leadership_position']&&!StudentCouncilPosition::where('name_en',$data['leadership_position'])->where('is_active',true)->exists())throw \Illuminate\Validation\ValidationException::withMessages(['leadership_position'=>'Select an active leadership position from Settings.']);
        DB::transaction(function()use($request,$data,$member){
            if($member){$locked=StudentCouncilMember::lockForUpdate()->findOrFail($member->id);abort_unless($locked->version===(int)$data['version'],409,'This member changed. Reload before editing.');$locked->fill(collect($data)->except('version')->all());$locked->version++;$locked->save();}
            else StudentCouncilMember::create(collect($data)->except('version')->all()+['created_by'=>$request->user()->id]);
        });
        return redirect()->route('student-council.index',['tab'=>'students','academic_year_id'=>$enrollment->academic_year_id,'campus_id'=>$enrollment->campus_id])->with('success',$member?'Council member updated.':'Council member added.');
    }
    public function destroy(Request $request,StudentCouncilMember $member)
    {
        $ids=$this->campuses($request,'delete');abort_unless($member->enrollment&&in_array((int)$member->enrollment->campus_id,$ids,true),403);
        $data=$request->validate(['version'=>'required|integer|min:1']);
        DB::transaction(function()use($member,$data){$locked=StudentCouncilMember::lockForUpdate()->findOrFail($member->id);abort_unless($locked->version===(int)$data['version'],409,'This member changed. Reload before deleting.');$locked->delete();});
        return back()->with('success','Council member deleted.');
    }
}
