<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepTermAssignment,GepFamily,SchoolInfo};
use App\Support\{GepReportPermissions,GepReportBranding,GepCustomStudentList,AttendanceRecordExport};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Pagination\LengthAwarePaginator;

class GepCustomStudentListController
{
    private const PREFERENCE='gep-custom-student-list';

    public function savePreference(Request $request)
    {
        abort_unless(GepReportPermissions::allows($request->user(),'customize-student-list'),403);
        $data=$request->validate([
            'selected_columns'=>['present','array','max:150'],
            'selected_columns.*'=>['string','distinct',Rule::in(array_keys(app(GepCustomStudentList::class)->columns()))],
        ]);
        \App\Support\CustomStudentListPreference::save($request->user()->id,$data['selected_columns'],self::PREFERENCE);
        return response()->json(['message'=>'Your GEP selected columns and order have been saved.']);
    }

    public function payload(Request $request,bool $export=false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'customize-student-list'),403);
        $service=app(GepCustomStudentList::class);$columns=$service->columns();
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1','level_class'=>'nullable|regex:/^\d+:\d+$/','group_id'=>'nullable|integer|min:1',
            'selected_columns'=>'nullable|array','selected_columns.*'=>['string','distinct',Rule::in(array_keys($columns))],'columns_submitted'=>'nullable|in:1',
            'sort_by'=>['nullable',Rule::in(['row_no',...array_keys($columns)])],'sort_dir'=>'nullable|in:asc,desc','perPage'=>'nullable|in:25,50,100,all']);
        $submitted=$request->has('columns_submitted')||$request->has('selected_columns');
        $saved=$submitted?null:\App\Support\CustomStudentListPreference::columns($request->user()->id,self::PREFERENCE);
        $filters['selected_columns']=$submitted?($filters['selected_columns']??[]):array_values(array_intersect($saved??GepCustomStudentList::DEFAULTS,array_keys($columns)));
        $keys=$filters['selected_columns'];$filters['sort_dir']??='asc';
        if(!in_array($filters['sort_by']??'',array_merge(['row_no'],$keys),true))unset($filters['sort_by']);
        $campuses=SchoolInfo::where('status',1)->orderBy('campus_name_en')->get()->filter(fn($c)=>GepReportPermissions::allows($request->user(),'customize-student-list',(int)$c->id))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,$t->sort_order])->values();
        if(!empty($filters['term_assignment_id']))abort_unless($terms->contains('id',(int)$filters['term_assignment_id']),422);
        $ready=!empty($filters['term_assignment_id']);
        if($export)abort_unless($ready&&$keys,422,'Select a term and at least one column before exporting.');
        $query=GepEnrollment::with(['gepStudent','campus','level','schoolClass','classType','group','termAssignment.academicYear','termAssignment.term'])->whereIn('campus_id',$campuses->pluck('id'))->where('term_assignment_id',$filters['term_assignment_id']??0);
        $campuses=$campuses->whereIn('id',(clone $query)->distinct()->pluck('campus_id'))->values();
        if(!empty($filters['campus_id'])&&!$campuses->contains('id',(int)$filters['campus_id']))unset($filters['campus_id'],$filters['level_class'],$filters['group_id']);
        if(!empty($filters['campus_id']))$query->where('campus_id',$filters['campus_id']);
        $enrollments=$query->orderBy('gep_student_id')->orderBy('id')->get();
        $classes=$enrollments->sortBy(fn($e)=>[$e->level?->sort_order,$e->schoolClass?->class_name])->unique(fn($e)=>$e->level_id.':'.$e->class_id)->map(fn($e)=>['value'=>$e->level_id.':'.$e->class_id,'label'=>$e->level?->level_name.' - '.$e->schoolClass?->class_name])->values();
        if(!empty($filters['level_class'])&&!$classes->contains('value',$filters['level_class']))unset($filters['level_class'],$filters['group_id']);
        if(!empty($filters['level_class']))$enrollments=$enrollments->filter(fn($e)=>$e->level_id.':'.$e->class_id===$filters['level_class'])->values();
        $groups=$enrollments->pluck('group')->filter()->unique('id')->sortBy('sort_order')->values();
        if(!empty($filters['group_id'])&&!$groups->contains('id',(int)$filters['group_id']))unset($filters['group_id']);
        if(!empty($filters['group_id']))$enrollments=$enrollments->where('group_id',(int)$filters['group_id'])->values();
        $needsFamily=collect($keys)->contains(fn($key)=>preg_match('/^(mother|father|guardian)_/',$key));
        $families=$needsFamily?GepFamily::whereIn('family_number',$enrollments->map(fn($e)=>$e->gepStudent->profile['family_number']??'')->filter()->unique())->get()->keyBy('family_number'):collect();
        $rows=$enrollments->map(function($e)use($service,$keys,$families,$needsFamily){
            $parents=$needsFamily?($families->get($e->gepStudent->profile['family_number']??'')?->parent_information??$e->gepStudent->familyInformation()):[];
            return $service->values($e,$keys,$parents);
        });
        if(!empty($filters['sort_by'])&&$filters['sort_by']!=='row_no'){$sort=$filters['sort_by'];$direction=$filters['sort_dir']==='desc'?-1:1;$rows=$rows->sort(fn($a,$b)=>$direction*strnatcasecmp($a[$sort],$b[$sort]));}
        elseif(($filters['sort_by']??'')==='row_no'&&$filters['sort_dir']==='desc')$rows=$rows->reverse();
        $rows=$rows->values();$total=$rows->count();$perPage=$filters['perPage']??25;
        $records=$export?$rows:new LengthAwarePaginator($rows->forPage(max(1,$request->integer('page',1)),$perPage==='all'?max(1,$total):(int)$perPage)->values(),$total,$perPage==='all'?max(1,$total):(int)$perPage,null,['path'=>$request->url(),'query'=>$request->query()]);
        $selected=collect($keys)->map(fn($key)=>$columns[$key])->values();$term=$terms->firstWhere('id',(int)($filters['term_assignment_id']??0));
        $termLabel=$term?$term->academicYear->academic_year.' / '.$term->term->term_name:'Select Academic Year / Term';
        return compact('filters','columns','selected','campuses','terms','classes','groups','ready','records','total','perPage','termLabel');
    }
    public function index(Request $request){return response()->view('gep.custom-student-list',$this->payload($request))->header('Cache-Control','private, no-store');}
    public function download(Request $request)
    {
        $data=$this->payload($request,true);$headers=['No.',...$data['selected']->pluck('label')->all()];
        $rows=$data['records']->map(fn($row,$i)=>[$i+1,...array_values($row)])->all();
        $bytes=app(AttendanceRecordExport::class)->tableXlsx('GEP Customize Student List',$data['termLabel'],$headers,$rows,[7,...array_fill(0,$data['selected']->count(),25)],app(GepReportBranding::class)->logo());
        return response($bytes)->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="gep-custom-student-list.xlsx"')->header('Cache-Control','private, no-store');
    }
}
