<?php

namespace App\Http\Controllers;

use App\Models\{GepTermAssignment, SchoolInfo};
use App\Support\{GepReportPermissions, GepReportBranding, GepStudentListExport};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GepStudentListReportController extends GepAttendanceController
{
    protected string $reportSection = 'student-list';
    protected bool $allPreviewRows = false;
    protected function additionalRules(): array { return []; }
    public function payload(Request $request, bool $export = false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(), $this->reportSection), 403);
        $filters = $request->validate(array_fill_keys(['term_assignment_id', ...self::FIELDS, 'student_id'], ['nullable', 'integer', 'min:1']) + [
            'enrollment_status' => ['nullable', Rule::in(['active','pending','completed','graduated'])],
            'perPage' => ['nullable', Rule::in(['all',15,25,50,75,100])],
            'class_ids' => ['nullable','array'],
            'class_ids.*' => ['required','integer','min:1','distinct'],
            'level_ids' => ['nullable','array'],
            'level_ids.*' => ['required','integer','min:1','distinct'],
        ] + $this->additionalRules());
        $campuses = SchoolInfo::where('status', 1)->orderBy('campus_name_en')->get(['id','campus_name_en'])
            ->filter(fn($campus) => GepReportPermissions::allows($request->user(), $this->reportSection, (int)$campus->id))->values();
        abort_unless($campuses->isNotEmpty(), 403);
        if (!empty($filters['campus_id'])) abort_unless($campuses->contains('id', (int)$filters['campus_id']), 403);
        $terms = GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t) => [$t->academicYear->academic_year, $t->sort_order])->values();
        $filters['term_assignment_id'] ??= $terms->firstWhere('lifecycle_status', 'started')?->id ?? $terms->first()?->id;
        $term = $terms->firstWhere('id', (int)($filters['term_assignment_id'] ?? 0));
        if (!empty($filters['term_assignment_id'])) abort_unless($term, 422, 'Choose an available GEP term.');
        $query = $this->enrollmentQuery($filters, $campuses->pluck('id'));
        $query->where('enrollment_status', '!=', 'withdrawn');
        $requested = $filters;
        $options = $this->options(clone $query, $filters, $campuses);
        if (!empty($filters['level_ids'])) {
            $selectedLevels=collect($filters['level_ids'])->map(fn($id)=>(int)$id);
            abort_unless($selectedLevels->diff($options['level_id']->pluck('id'))->isEmpty(),422,'Choose levels available in the selected campus.');
            $query->whereIn('level_id',$selectedLevels);
        }
        if (!empty($filters['class_ids'])) {
            $selectedClasses = collect($filters['class_ids'])->map(fn($id)=>(int)$id);
            abort_unless($selectedClasses->diff($options['class_id']->pluck('id'))->isEmpty(),422,'Choose classes available in the selected campus and level.');
            $query->whereIn('class_id',$selectedClasses);
        }
        if ($export) abort_if(empty($filters['campus_id']), 422, 'Select a campus before exporting.');
        if (empty($filters['campus_id'])) $query->whereRaw('1 = 0');
        if ($export) foreach ([...self::FIELDS, 'student_id'] as $key) {
            abort_if(!empty($requested[$key]) && ($filters[$key] ?? null) != $requested[$key], 422, 'The report filters changed. Refresh before exporting.');
        }
        foreach (self::FIELDS as $field) if (!empty($filters[$field])) $query->where($field, $filters[$field]);
        if (!empty($filters['student_id'])) $query->where('gep_student_id', $filters['student_id']);
        if (!empty($filters['enrollment_status'])) $query->where('enrollment_status', $filters['enrollment_status']);
        // One row per enrollment in the selected term; SQL ordering and pagination avoid loading the full roster for previews.
        $query->orderBy('gep_student_id')->orderBy('id');
        $total = (clone $query)->count();
        $profiles = (clone $query)->join('tb_gep_student as report_student','report_student.id','=','tb_gep_enrollment.gep_student_id');
        $genderColumn = $query->getQuery()->getGrammar()->wrap('report_student.profile->gender');
        $genders = (clone $profiles)->selectRaw("LOWER(TRIM(COALESCE($genderColumn, ''))) as report_gender, COUNT(*) as aggregate")
            ->reorder()->groupBy('report_gender')->get()->mapWithKeys(fn($row) => [$row->report_gender => (int)$row->aggregate]);
        $male = ($genders['m'] ?? 0) + ($genders['male'] ?? 0);
        $female = ($genders['f'] ?? 0) + ($genders['female'] ?? 0);
        $newGenders = (clone $profiles)->where('tb_gep_enrollment.student_type', 'new')
            ->selectRaw("LOWER(TRIM(COALESCE($genderColumn, ''))) as report_gender, COUNT(*) as aggregate")
            ->reorder()->groupBy('report_gender')->get()->mapWithKeys(fn($row) => [$row->report_gender => (int)$row->aggregate]);
        $newMale = ($newGenders['m'] ?? 0) + ($newGenders['male'] ?? 0);
        $newFemale = ($newGenders['f'] ?? 0) + ($newGenders['female'] ?? 0);
        $newTotal = $newGenders->sum();
        $perPage = $filters['perPage'] ?? 15;
        $records = ($export || $this->allPreviewRows) ? $query->get() : $query->paginate($perPage === 'all' ? max(1, $total) : (int)$perPage)->withQueryString();
        $contactList = $this->reportSection === 'student-contact-list';
        $reportLabel = $contactList ? 'Student Contact List' : 'Student List';
        $downloadRoute = 'gep.reports.'.$this->reportSection.'.download';
        if ($contactList) {
            $items = $export ? $records : $records->getCollection();
            $families = \App\Models\GepFamily::whereIn('family_number', $items->map(fn($e)=>$e->gepStudent->profile['family_number']??'')->filter()->unique())->get()->keyBy('family_number');
            foreach ($items as $item) {
                $profile = $item->gepStudent->profile??[];
                $family = $families->get($profile['family_number']??'');
                $parents = $family ? ($family->parent_information??[]) : $item->gepStudent->familyInformation();
                $item->setAttribute('contact_phones', ['home'=>$profile['home_phone']??'', 'mother'=>$parents['mother']['phone']??'', 'father'=>$parents['father']['phone']??'']);
            }
        }
        $termLabel = $term ? $term->academicYear->academic_year.' / '.$term->term->term_name : 'Select an academic year / term';
        $scopeLabel = collect(self::FIELDS)->map(function($key) use ($filters,$options) {
            $name = ['campus_id'=>'campus_name_en','level_id'=>'level_name','class_id'=>'class_name','class_type_id'=>'type_name','group_id'=>'session_name'][$key];
            return !empty($filters[$key]) ? $options[$key]->firstWhere('id',(int)$filters[$key])?->$name : null;
        })->filter()->implode(' / ');
        $sections = array_filter(GepReportPermissions::SECTIONS, fn($key) => GepReportPermissions::allows($request->user(), $key), ARRAY_FILTER_USE_KEY);
        return compact('filters','campuses','terms','term','options','records','total','male','female','newTotal','newMale','newFemale','perPage','termLabel','scopeLabel','sections','contactList','reportLabel','downloadRoute');
    }

    public function index(Request $request)
    {
        return response()->view('gep.student-list-report', $this->payload($request))->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $format)
    {
        abort_unless(in_array($format, ['print','xlsx','pdf'], true), 404);
        $data = $this->payload($request, true);
        abort_unless($data['term'], 422, 'Select a term before exporting.');
        $data['logo'] = app(GepReportBranding::class)->logo();
        if ($format === 'print') return response()->view('gep.student-list-print', $data)->header('Cache-Control', 'private, no-store');
        $export = app(GepStudentListExport::class);
        $bytes = $format === 'pdf' ? $export->pdf($data) : $export->xlsx($data);
        return response($bytes, 200, ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="gep-'.$this->reportSection.'.'.$format.'"', 'Cache-Control' => 'private, no-store']);
    }
}
