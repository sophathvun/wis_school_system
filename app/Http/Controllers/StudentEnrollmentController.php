<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\Session;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Services\FamilyService;
use App\Services\StudentNumberAllocator;
use App\Models\Country;
use App\Models\Occupation;
use App\Models\StudentEnrollmentHistory;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\AcademicTrack;
use App\Models\EnrollmentWorkflowAction;
use App\Support\StudentEnrollmentPermissions;
use App\Support\PlacementTestPermissions;
use App\Models\PlacementTestAttempt;

class StudentEnrollmentController
{
    public function __construct(private readonly FamilyService $familyService) {}
    public function index(Request $request)
    {
        $this->authorizeAction('view');
        $placementEnrollmentPrefill = null;
        if ($request->filled('placement_attempt')) {
            $attempt = PlacementTestAttempt::with(['applicant.academicYear', 'applicant.campus', 'applicant.recommendedGrade', 'form.grade', 'verifiedBy'])
                ->whereKey($request->integer('placement_attempt'))->where('status', 'verified')->where('result', 'passed')->firstOrFail();
            abort_unless(PlacementTestPermissions::allows($request->user(), 'enroll', $attempt->applicant->campus_id), 403);
            abort_if($attempt->applicant->enrolled_student_id || StudentEnrollment::where('placement_attempt_id', $attempt->id)->exists(), 422, 'This placement-test applicant has already been enrolled.');
            $applicant = $attempt->applicant;
            $placementEnrollmentPrefill = [
                'attempt_id' => $attempt->id, 'application_code' => $applicant->application_code,
                'academic_year_id' => $applicant->academic_year_id, 'campus_id' => $applicant->campus_id,
                'grade_id' => $applicant->recommended_grade_id ?: $applicant->target_grade_id,
                'full_name_en' => $applicant->full_name_en, 'full_name_kh' => $applicant->full_name_kh,
                'gender' => $applicant->gender, 'date_of_birth' => $applicant->date_of_birth?->format('Y-m-d'),
                'phone' => $applicant->phone, 'email' => $applicant->email, 'previous_school' => $applicant->previous_school,
                'parent_name' => $applicant->parent_name, 'parent_phone' => $applicant->parent_phone,
                'tested_by' => $attempt->verifiedBy?->name ?: 'Placement Test System',
                'test_result' => sprintf('Placement Test · Form %s · Passed · %s/%s (%s%%)', $attempt->form->form_code, $attempt->score, $attempt->max_score, $attempt->percentage),
            ];
        }
        return view('student-enrollment', [
            'enrollmentPermissions' => StudentEnrollmentPermissions::current()->flags(),
            'activeListAcademicYear' => app(\App\Services\EnrollmentListSelection::class)->activeYear(),
            'listAcademicYears' => AcademicYear::orderByDesc('academic_year')
                ->get(['id', 'academic_year', 'period_type', 'parent_academic_year_id', 'lifecycle_status', 'start_date', 'end_date']),
            'placementEnrollmentPrefill' => $placementEnrollmentPrefill,
        ]);
    }

    public function listOptions(Request $request)
    {
        $this->authorizeAction('filter');
        return response()->json([
            'allAcademicYears' => AcademicYear::orderByDesc('academic_year')
                ->get(['id', 'academic_year', 'period_type', 'parent_academic_year_id', 'lifecycle_status', 'start_date', 'end_date']),
            ...$this->enrollmentDependentFilterOptions($request),
        ]);
    }

    public function quickOptions(Request $request)
    {
        // Summer School shares this family-number picker.
        $user = $request->user();
        if (!$user?->hasPermission('summer-school.view', $user->active_campus_id)) $this->authorizeFormAccess();
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 120);
        $families = Student::query()
            ->whereNotNull('family_number')
            ->where('family_number', '!=', '')
            ->when($term !== '', function ($query) use ($term) {
                $pattern = '%' . $term . '%';
                $query->where(function ($matching) use ($pattern) {
                    $matching->where('family_number', 'like', $pattern)
                        ->orWhereIn('family_number', Student::query()->select('family_number')
                            ->where(function ($student) use ($pattern) {
                                $student->where('student_id', 'like', $pattern)
                                    ->orWhere('full_name_en', 'like', $pattern)
                                    ->orWhere('full_name_kh', 'like', $pattern);
                            }));
                });
            })
            ->select('family_number')
            ->selectRaw('MIN(full_name_en) as full_name_en')
            ->groupBy('family_number')
            ->orderBy('family_number')
            ->limit(51)
            ->get();

        return response()->json([
            'families' => $families->take(50)->values(),
            'hasMore' => $families->count() > 50,
        ]);
    }

    public function options()
    {
        $this->authorizeFormAccess();
        return response()->json([
            'academicYears' => AcademicYear::whereIn('lifecycle_status', ['started', 'pending'])
                ->latest('id')
                ->get(['id', 'academic_year', 'period_type', 'parent_academic_year_id', 'lifecycle_status', 'start_date', 'end_date']),
            // All-year list filters are supplied by /list-options.
            'grades' => Grade::where('status', 1)->orderByRaw('CAST(grade_order AS UNSIGNED)')->get(['id', 'grade', 'grade_short_name', 'grade_order']),
            'classes' => SchoolClass::where('status', 1)->orderByRaw('CAST(class_order AS UNSIGNED)')->get(['id', 'class_name', 'grade_id']),
            'enrollmentGradeClasses' => StudentEnrollment::query()
                ->join('tb_grade', 'tb_grade.id', '=', 'tb_student_enrollment.grade_id')
                ->join('tb_class', 'tb_class.id', '=', 'tb_student_enrollment.class_id')
                ->select('tb_student_enrollment.grade_id', 'tb_student_enrollment.class_id', 'tb_grade.grade', 'tb_grade.grade_order', 'tb_class.class_name', 'tb_class.class_order')
                ->distinct()
                ->orderByRaw('CAST(tb_grade.grade_order AS UNSIGNED)')
                ->orderByRaw('CAST(tb_class.class_order AS UNSIGNED)')
                ->orderBy('tb_class.class_name')
                ->get(),
            'academicTracks' => AcademicTrack::where('status', 1)->orderBy('stream_type')->orderBy('language')->get(['id', 'grade_id', 'name_en', 'name_kh', 'code', 'stream_type', 'language']),
            'campuses' => SchoolInfo::orderBy('campus_name_en')->get(['id', 'campus_name_en', 'campus_name_kh', 'status']),
            'campusClosures' => \Illuminate\Support\Facades\Schema::hasTable(\App\Support\CampusAcademicYear::TABLE)
                ? DB::table(\App\Support\CampusAcademicYear::TABLE)->where('is_operating', false)->get(['campus_id', 'academic_year_id']) : [],
            'sessions' => Session::where('status', 1)->orderByRaw('CAST(session_order AS UNSIGNED)')->get(['id', 'session_name', 'session_short_name']),
            'enrollmentStudents' => Student::whereHas('enrollments')
                ->orderByRaw("COALESCE(NULLIF(full_name_en, ''), full_name_kh) asc")
                ->get(['id', 'student_id', 'full_name_en', 'full_name_kh']),
            // The list filter rows are loaded by /list-options separately;
            // avoid duplicating this potentially very large payload here.
            'countries' => Country::where('status', 1)->orderBy('country_name_en')->get(['id', 'country_name_en', 'country_name_kh', 'nationality_name_en', 'nationality_name_kh', 'flag_path']),
            'occupations' => Occupation::where('status', 1)->orderBy('occupation_name_en')->get(['id', 'occupation_name_en', 'occupation_name_kh']),
        ]);
    }

    public function fetchData(Request $request)
    {
        $this->authorizeAction('view');
        if (collect(['search', 'academic_year_id', 'campus_id', 'grade_class', 'group_id', 'student_id', 'enrollment_status', 'repetition_status'])
            ->contains(fn ($key) => $request->filled($key))) $this->authorizeAction('filter');
        $search = trim((string) $request->query('search', ''));
        $sortBy = (string) $request->query('sortBy', 'student_name');
        $sortDir = $request->query('sortDir', 'asc') === 'desc' ? 'desc' : 'asc';
        $gradeClass = (string) $request->query('grade_class', '');
        [$filterGradeId, $filterClassId] = array_pad(explode(':', $gradeClass, 2), 2, null);
        $query = StudentEnrollment::query()
            ->select('tb_student_enrollment.*')
            ->addSelect([
                'was_transferred_from_other_campus' => EnrollmentWorkflowAction::query()
                    ->selectRaw('1')
                    ->whereColumn('target_enrollment_id', 'tb_student_enrollment.id')
                    ->whereIn('action_type', ['transfer', 'class_transfer', 'selected_transfer'])
                    ->whereColumn('from_campus_id', '!=', 'to_campus_id')
                    ->limit(1),
                'transfer_from_campus_name' => EnrollmentWorkflowAction::query()
                    ->join('tb_school_info as transfer_from_campus', 'transfer_from_campus.id', '=', 'tb_student_enrollment_workflow.from_campus_id')
                    ->select('transfer_from_campus.campus_name_en')
                    ->whereColumn('target_enrollment_id', 'tb_student_enrollment.id')
                    ->whereIn('action_type', ['transfer', 'class_transfer', 'selected_transfer'])
                    ->whereColumn('from_campus_id', '!=', 'to_campus_id')
                    ->latest('tb_student_enrollment_workflow.id')
                    ->limit(1),
            ])
            ->leftJoin('tb_student', 'tb_student.id', '=', 'tb_student_enrollment.student_id')
            ->leftJoin('tb_academic_year', 'tb_academic_year.id', '=', 'tb_student_enrollment.academic_year_id')
            ->leftJoin('tb_school_info', 'tb_school_info.id', '=', 'tb_student_enrollment.campus_id')
            ->leftJoin('tb_grade', 'tb_grade.id', '=', 'tb_student_enrollment.grade_id')
            ->leftJoin('tb_class', 'tb_class.id', '=', 'tb_student_enrollment.class_id')
            ->leftJoin('tb_academic_track', 'tb_academic_track.id', '=', 'tb_student_enrollment.academic_track_id')
            ->leftJoin('tb_session', 'tb_session.id', '=', 'tb_student_enrollment.session_id')
            // Edit only needs the student's stored location IDs. Loading every
            // location relationship for every enrollment makes the list and
            // Edit action unnecessarily slow; family members remain eager-loaded.
            ->with([
                // Family contacts are loaded only when the profile or edit
                // form is opened. Loading every member for every table row
                // makes the initial list request unnecessarily expensive.
                'student.families',
                'campus',
                'academicYear' => fn ($year) => $year->withTrashed(),
                'grade',
                'schoolClass',
                'academicTrack',
                'schoolGroup',
                'session',
            ])
            ->tap(fn ($q) => app(\App\Services\EnrollmentListSelection::class)->apply($q, $request))
            ->when($request->filled('campus_id'), fn ($q) => $q->where('tb_student_enrollment.campus_id', $request->integer('campus_id')))
            ->when($filterGradeId && $filterClassId, fn ($q) => $q->where('tb_student_enrollment.grade_id', (int) $filterGradeId)->where('tb_student_enrollment.class_id', (int) $filterClassId))
            ->when($request->filled('group_id'), fn ($q) => $q->where('tb_student_enrollment.session_id', $request->integer('group_id')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('tb_student_enrollment.student_id', $request->integer('student_id')))
            ->when($request->filled('enrollment_status'), fn ($q) => $q->where('tb_student_enrollment.enrollment_status', $request->string('enrollment_status')->toString()))
            ->when($search !== '', function ($q) use ($search) {
                $term = $search;
                $q->where(function ($query) use ($term) {
                    // These tables are already joined; avoid correlated relationship lookups.
                    $query->where('tb_student.student_no', 'like', "%{$term}%")
                        ->orWhere('tb_student.student_id', 'like', "%{$term}%")
                        ->orWhere('tb_student.family_number', 'like', "%{$term}%")
                        ->orWhere('tb_student.full_name_en', 'like', "%{$term}%")
                        ->orWhere('tb_student.full_name_kh', 'like', "%{$term}%")
                        ->orWhere(function ($campus) use ($term) {
                            $campus->whereNull('tb_school_info.deleted_at')->where(function ($names) use ($term) {
                                $names->where('tb_school_info.campus_name_en', 'like', "%{$term}%")
                                    ->orWhere('tb_school_info.campus_name_kh', 'like', "%{$term}%");
                            });
                        });
                });
            });

        $repetition = app(\App\Services\StudentGradeRepetition::class);
        $repetition->applyFilter($query, $request->query('repetition_status'));
        match ($sortBy) {
            'student_id' => $query->orderBy('tb_student.student_id', $sortDir),
            'student_name' => $query->orderByRaw("LOWER(NULLIF(tb_student.full_name_en, '')) {$sortDir}")
                ->orderBy('tb_student.student_id', $sortDir),
            'student_type' => $query->orderBy('tb_student_enrollment.student_type', $sortDir),
            'academic_year' => $query->orderBy('tb_academic_year.academic_year', $sortDir),
            'campus' => $query->orderBy('tb_school_info.campus_name_en', $sortDir),
            'grade' => $query->orderByRaw("CAST(tb_grade.grade_order AS UNSIGNED) {$sortDir}")->orderByRaw("CAST(tb_class.class_order AS UNSIGNED) {$sortDir}")->orderBy('tb_class.class_name', $sortDir),
            'academic_track' => $query->orderBy('tb_academic_track.name_en', $sortDir),
            'group' => $query->orderByRaw("CAST(tb_session.session_order AS UNSIGNED) {$sortDir}")->orderBy('tb_session.session_short_name', $sortDir),
            'status' => $query->orderBy('tb_student_enrollment.enrollment_status', $sortDir),
            default => $query->orderByDesc('tb_student_enrollment.id'),
        };

        $perPage = (int) $request->query('perPage', 10);
        if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 10;
        $page = $query->paginate($perPage);
        // Repetition history is display data. Compute it only for the visible page,
        // after the count, sorting and pagination have selected the enrollment IDs.
        if ($page->isNotEmpty()) {
            $annotations = StudentEnrollment::query()->select('tb_student_enrollment.id')->whereKey($page->getCollection()->modelKeys());
            $repetition->annotate($annotations);
            $annotations = $annotations->get()->keyBy('id');
            $page->getCollection()->each(function ($record) use ($annotations) {
                foreach ($annotations->get($record->id)?->getAttributes() ?? [] as $key => $value) {
                    if ($key !== 'id') $record->setAttribute($key, $value);
                }
            });
        }
        $access = StudentEnrollmentPermissions::current();
        $access->loadStudents($page->getCollection()->pluck('student_id')->all());
        $page->getCollection()->each(function ($record) use ($access) {
            $record->setAttribute('can_edit', $access->canMutate($record, 'update'));
            $record->setAttribute('can_delete', $access->canMutate($record, 'delete'));
        });
        return response()->json($page);
    }

    public function filterOptions(Request $request)
    {
        $this->authorizeAction('filter');
        return response()->json($this->enrollmentDependentFilterOptions($request));
    }

    public function stats(Request $request)
    {
        $this->authorizeAction('view');
        return response()->json($this->enrollmentListStats($request));
    }

    public function reviewRepetition(Request $request, int $enrollment)
    {
        $this->authorizeAction('update');
        $enrollment = StudentEnrollment::findOrFail($enrollment);
        abort_unless(StudentEnrollmentPermissions::current()->canMutate($enrollment, 'update'), 403,
            'You do not have permission to edit this student.');
        $data = $request->validate([
            'decision' => 'required|in:confirmed,not_repeating,automatic',
            'notes' => 'nullable|string|max:2000',
            'version' => 'required|integer|min:0',
        ]);
        app(\App\Services\StudentGradeRepetition::class)->review($enrollment, $data, (int) $request->user()->id);
        return response()->json(['message' => 'Repeat-grade review saved.']);
    }

    public function studentAcademicYears(Student $student)
    {
        $this->authorizeAction('history');
        return response()->json([
            'student' => $student->only(['id', 'student_id', 'full_name_en', 'full_name_kh']),
            'enrollments' => StudentEnrollment::query()
                ->select('tb_student_enrollment.*')
                ->leftJoin('tb_academic_year', 'tb_academic_year.id', '=', 'tb_student_enrollment.academic_year_id')
                ->with([
                    'academicYear' => fn ($year) => $year->withTrashed(),
                    'campus',
                    'grade',
                    'schoolClass',
                    'academicTrack',
                    'session',
                ])
                ->where('tb_student_enrollment.student_id', $student->id)
                ->orderByDesc('tb_academic_year.academic_year')
                ->orderByDesc('tb_student_enrollment.id')
                ->get(),
        ]);
    }

    public function unenrolledProfile(Request $request)
    {
        $this->authorizeAction('create');
        $data=$request->validate(['student_id'=>['required','string','max:30']]);
        $student=Student::where('student_id',trim($data['student_id']))
            ->whereDoesntHave('enrollments')->with('families.members')->firstOrFail();
        return response()->json(['student'=>$student]);
    }

    public function familyDetails(Request $request)
    {
        $this->authorizeFormAccess();
        $familyNumber = trim((string) $request->query('family_number'));
        abort_if($familyNumber === '', 422, 'Family number is required.');

        $family = Family::with(['members' => fn ($query) => $query
            ->with(['occupationRecord', 'nationalityCountry', 'nationality'])
            ->whereIn('relationship_type', ['mother', 'father', 'guardian'])])
            ->where('family_number', $familyNumber)
            ->first();

        return response()->json([
            'family_number' => $familyNumber,
            'members' => $family?->members->map(fn ($member) => $this->familyMemberDetails($member))->values() ?? collect(),
        ]);
    }

    public function profile(Student $student)
    {
        $this->authorizeAction('profile');
        // Fetch detailed names only for the selected student, keeping the list fast.
        $student->load(['birthVillage', 'birthCommune', 'birthDistrict', 'birthProvince', 'nationalityCountry',
            'families.members.occupationRecord', 'families.members.nationalityCountry', 'families.members.nationality']);
        $families = $student->families;
        if (filled($student->family_number) && !$families->contains(fn ($family) => $family->members->isNotEmpty())) {
            $family = Family::with(['members.occupationRecord', 'members.nationalityCountry', 'members.nationality'])
                ->where('family_number', $student->family_number)->first();
            if ($family) $families = collect([$family]);
        }
        $data = $student->toArray();
        $data['families'] = $families->map(fn ($family) => [
            'id' => $family->id,
            'family_number' => $family->family_number,
            'members' => $family->members->map(fn ($member) => $this->familyMemberDetails($member))->values(),
        ])->values();

        return response()->json(['student' => $data]);
    }

    private function familyMemberDetails(FamilyMember $member): array
    {
        // Resolve stored IDs and retain text from older records when no lookup exists.
        $occupation = $member->occupationRecord;
        return [
            'relationship_type' => $member->relationship_type,
            'full_name_en' => $member->full_name_en,
            'full_name_kh' => $member->full_name_kh,
            'phone' => $member->phone,
            'workplace' => $member->workplace,
            'occupation_id' => $member->occupation_id,
            'nationality_country_id' => $member->nationality_country_id,
            'occupation' => $member->getRawOriginal('occupation'),
            'occupation_en' => $occupation?->occupation_name_en ?: ($member->occupation_en ?: $member->getRawOriginal('occupation')),
            'occupation_kh' => $occupation?->occupation_name_kh ?: ($member->occupation_kh ?: $member->getRawOriginal('occupation')),
            'nationality_en' => $member->nationalityCountry?->nationality_name_en ?: ($member->nationality?->nationality_name_en ?: $member->nationality_en),
            'nationality_kh' => $member->nationalityCountry?->nationality_name_kh ?: ($member->nationality?->nationality_name_kh ?: $member->nationality_kh),
        ];
    }

    public function siblings(Student $student)
    {
        $this->authorizeAction('profile');
        if (!filled($student->family_number)) {
            return response()->json(['siblings' => []]);
        }

        $siblings = Student::query()
            ->where('family_number', $student->family_number)
            ->where('id', '!=', $student->id)
            ->with(['enrollments' => function ($query) {
                $query->with(['academicYear', 'campus', 'grade', 'schoolClass', 'session'])
                    ->orderByDesc('academic_year_id')
                    ->orderByDesc('id');
            }])
            ->orderBy('full_name_en')
            ->get(['id', 'student_no', 'student_id', 'photo_path', 'full_name_en', 'full_name_kh', 'status'])
            ->map(function (Student $sibling) {
                $currentEnrollment = $sibling->enrollments->first(fn ($enrollment) => $enrollment->enrollment_status === 'active')
                    ?? $sibling->enrollments->first();

                return [
                    'id' => $sibling->id,
                    'student_no' => $sibling->student_no,
                    'student_id' => $sibling->student_id,
                    'photo_path' => $sibling->photo_path,
                    'photo_url' => $sibling->photo_url,
                    'full_name_en' => $sibling->full_name_en,
                    'full_name_kh' => $sibling->full_name_kh,
                    'status' => $sibling->status,
                    'current_enrollment' => $currentEnrollment,
                ];
            })
            ->values();

        return response()->json(['siblings' => $siblings]);
    }

    public function history(StudentEnrollment $enrollment)
    {
        $this->authorizeAction('history');
        return response()->json([
            'student' => $enrollment->student()->first(['id', 'student_no', 'student_id', 'full_name_en', 'full_name_kh']),
            'history' => $enrollment->history()->with(['campus', 'academicYear', 'grade', 'schoolClass', 'academicTrack', 'session', 'changedBy:id,name'])->orderByDesc('updated_at')->orderByDesc('id')->get(),
        ]);
    }

    public function save(Request $request)
    {
        $id = $request->input('enrollment_id');
        $existingEnrollment = $id ? StudentEnrollment::findOrFail($id) : null;
        if ($existingEnrollment) {
            abort_unless(StudentEnrollmentPermissions::current()->canMutate($existingEnrollment, 'update'), 403,
                'You do not have permission to edit this student in this campus.');
        } else {
            $this->authorizeAction('create');
        }
        if ($existingEnrollment) app(\App\Services\EnrollmentEditGuard::class)->preserve($request, $existingEnrollment);
        $studentId = trim((string) $request->input('student_id', ''));
        $studentRecordId = $request->input('student_record_id');
        if ($studentId !== '') {
            $duplicateStudent = Student::query()
                ->where('student_id', $studentId)
                ->when($studentRecordId, fn ($query) => $query->where('id', '!=', $studentRecordId))
                ->exists();
            if ($duplicateStudent) {
                $message = "Student ID {$studentId} already exists. Please enter a different Student ID.";
                return response()->json([
                    'message' => $message,
                    'errors' => [
                        'student_id' => [$message],
                    ],
                ], 422);
            }
        }
        // Older form assets submit a default nationality and sometimes only a
        // phone dial code even when the optional guardian section is untouched.
        if (preg_match('/^\+?855$/', preg_replace('/[\s()-]/', '', (string) $request->input('guardian_phone', '')))) {
            $request->merge(['guardian_phone' => null]);
        }
        $guardianFields = ['guardian_name_en', 'guardian_name_kh', 'guardian_occupation_id',
            'guardian_occupation_en', 'guardian_occupation_kh', 'guardian_workplace', 'guardian_phone'];
        if (!collect($guardianFields)->contains(fn ($field) => $request->filled($field))) {
            $request->merge(['guardian_nationality_country_id' => null]);
        }
        $validated = $request->validate([
            'student_id' => ['required', 'string', 'max:30', Rule::unique('tb_student', 'student_id')->ignore($request->input('student_record_id'))],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:width=600,height=800', 'max:2048'],
            'family_number' => ['nullable', 'string', 'max:30'],
            'existing_family_number' => ['nullable', 'string', 'max:30'],
            'full_name_en' => ['required', 'string', 'max:160'],
            'full_name_kh' => ['nullable', 'string', 'max:160'],
            'gender' => ['nullable', 'string', 'max:20'],
            'gender_kh' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date'],
            'nationality_country_id' => ['nullable', 'exists:tb_country,id'],
            'home_phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'birth_country_id' => ['nullable', 'exists:tb_country,id'],
            'birth_province_id' => ['nullable', 'exists:tb_province,id'],
            'birth_district_id' => ['nullable', 'exists:tb_district,id'],
            'birth_commune_id' => ['nullable', 'exists:tb_commune,id'],
            'birth_village_id' => ['nullable', 'exists:tb_village,id'],
            'address_country_id' => ['nullable', 'exists:tb_country,id'],
            'address_province_id' => ['nullable', 'exists:tb_province,id'],
            'address_district_id' => ['nullable', 'exists:tb_district,id'],
            'address_commune_id' => ['nullable', 'exists:tb_commune,id'],
            'address_village_id' => ['nullable', 'exists:tb_village,id'],
            'address_house_no_en' => ['nullable', 'string', 'max:100'],
            'address_house_no_kh' => ['nullable', 'string', 'max:100'],
            'address_street_en' => ['nullable', 'string', 'max:150'],
            'address_street_kh' => ['nullable', 'string', 'max:150'],
            'current_address_en' => ['nullable', 'string', 'max:2000'],
            'current_address_kh' => ['nullable', 'string', 'max:2000'],
            'previous_school' => ['nullable', 'string', 'max:200'],
            'experienced_english' => ['nullable', 'string', 'max:5000'],
            'test_result' => ['nullable', 'string', 'max:5000'],
            'tested_by' => ['nullable', 'string', 'max:150'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'campus_id' => ['required', 'exists:tb_school_info,id'],
            'academic_year_id' => ['required', Rule::exists('tb_academic_year', 'id')->where(function ($query) use ($existingEnrollment) {
                $query->where(function ($years) use ($existingEnrollment) {
                    $years->whereIn('lifecycle_status', ['started', 'pending']);
                    if ($existingEnrollment) $years->orWhere('id', $existingEnrollment->academic_year_id);
                });
            })],
            'grade_id' => ['required', 'exists:tb_grade,id'],
            'class_id' => ['required', 'exists:tb_class,id'],
            'academic_track_id' => ['nullable', 'exists:tb_academic_track,id'],
            'session_id' => ['required', 'exists:tb_session,id'],
            'status' => ['required', 'boolean'],
            'enrollment_status' => ['nullable', Rule::in(['active', 'pending', 'completed', 'withdrawn', 'transferred', 'graduated', 'cancelled', 'promotion_cancelled'])],
            'enrolled_on' => ['nullable', 'date'],
            'ended_on' => ['nullable', 'date', 'after_or_equal:enrolled_on'],
            'exit_reason' => ['nullable', 'string', 'max:255'],
            'enrollment_notes' => ['nullable', 'string', 'max:5000'],
            'placement_attempt_id' => ['nullable', 'integer', 'exists:tb_placement_test_attempt,id'],
            'mother_name_en' => ['required', 'string', 'max:160'],
            'mother_name_kh' => ['nullable', 'string', 'max:160'],
            'mother_occupation_en' => ['nullable', 'string', 'max:120'],
            'mother_occupation_kh' => ['nullable', 'string', 'max:120'],
            'mother_workplace' => ['nullable', 'string', 'max:160'],
            'mother_nationality_country_id' => ['nullable', 'exists:tb_country,id'],
            'mother_occupation_id' => ['nullable', 'exists:tb_occupation,id'],
            'mother_phone' => ['required', 'string', 'max:50'],
            'father_name_en' => ['required', 'string', 'max:160'],
            'father_name_kh' => ['nullable', 'string', 'max:160'],
            'father_occupation_en' => ['nullable', 'string', 'max:120'],
            'father_occupation_kh' => ['nullable', 'string', 'max:120'],
            'father_workplace' => ['nullable', 'string', 'max:160'],
            'father_nationality_country_id' => ['nullable', 'exists:tb_country,id'],
            'father_occupation_id' => ['nullable', 'exists:tb_occupation,id'],
            'father_phone' => ['required', 'string', 'max:50'],
            'guardian_name_en' => ['nullable', 'string', 'max:160', 'required_with:guardian_name_kh,guardian_occupation_id,guardian_occupation_en,guardian_occupation_kh,guardian_nationality_country_id,guardian_workplace,guardian_phone'],
            'guardian_name_kh' => ['nullable', 'string', 'max:160'],
            'guardian_occupation_en' => ['nullable', 'string', 'max:120'],
            'guardian_occupation_kh' => ['nullable', 'string', 'max:120'],
            'guardian_workplace' => ['nullable', 'string', 'max:160'],
            'guardian_nationality_country_id' => ['nullable', 'exists:tb_country,id'],
            'guardian_occupation_id' => ['nullable', 'exists:tb_occupation,id'],
            'guardian_phone' => ['nullable', 'string', 'max:50'],
        ], [
            'student_id.required' => 'Student ID is required.',
            'student_id.unique' => 'This Student ID already exists. Please enter a different Student ID.',
            'guardian_name_en.required_with' => 'Please enter the guardian’s English name when providing guardian details, or leave the Guardian section blank.',
        ]);

        if (!$existingEnrollment || (int) $existingEnrollment->campus_id !== (int) $validated['campus_id'] || (int) $existingEnrollment->academic_year_id !== (int) $validated['academic_year_id']) {
            \App\Support\CampusAcademicYear::assertOperating((int) $validated['campus_id'], (int) $validated['academic_year_id']);
        }
        $placementAttempt = null;
        if (!$existingEnrollment && !empty($validated['placement_attempt_id'])) {
            $placementAttempt = PlacementTestAttempt::with(['applicant', 'form', 'verifiedBy'])
                ->whereKey($validated['placement_attempt_id'])->where('status', 'verified')->where('result', 'passed')->firstOrFail();
            abort_unless(PlacementTestPermissions::allows($request->user(), 'enroll', $placementAttempt->applicant->campus_id), 403);
            if ($placementAttempt->applicant->enrolled_student_id || StudentEnrollment::where('placement_attempt_id', $placementAttempt->id)->exists()) {
                throw ValidationException::withMessages(['placement_attempt_id' => 'This placement-test applicant has already been enrolled.']);
            }
            if ((int) $placementAttempt->applicant->campus_id !== (int) $validated['campus_id'] || (int) $placementAttempt->applicant->academic_year_id !== (int) $validated['academic_year_id']) {
                throw ValidationException::withMessages(['placement_attempt_id' => 'The enrollment campus and academic year must match the verified placement test.']);
            }
            $validated['test_result'] = sprintf('Placement Test · Form %s · Passed · %s/%s (%s%%)', $placementAttempt->form->form_code, $placementAttempt->score, $placementAttempt->max_score, $placementAttempt->percentage);
            $validated['tested_by'] = $placementAttempt->verifiedBy?->name ?: 'Placement Test System';
        }

        $grade = Grade::find($validated['grade_id']);
        $isGrade12 = $this->isGrade12($grade);
        if (!$existingEnrollment && $isGrade12 && empty($validated['academic_track_id'])) {
            throw ValidationException::withMessages(['academic_track_id' => 'Academic Track is required for Grade 12 students.']);
        }
        if (!$existingEnrollment && $isGrade12 && !empty($validated['academic_track_id'])) {
            $track = AcademicTrack::find($validated['academic_track_id']);
            if (!$track || ((int) $track->status !== 1) || ($track->grade_id && (int) $track->grade_id !== (int) $validated['grade_id'])) {
                throw ValidationException::withMessages(['academic_track_id' => 'Please select a valid active Academic Track for the selected Grade 12 class.']);
            }
        }
        if (!$existingEnrollment && !$isGrade12) {
            $validated['academic_track_id'] = null;
        }

        $newPhotoPath = null;
        try {
            $enrollment = DB::transaction(function () use ($validated, $id, $request, &$newPhotoPath, $placementAttempt) {
                $student = $request->input('student_record_id')
                    ? Student::query()->lockForUpdate()->findOrFail($request->input('student_record_id'))
                    : new Student();
                if ($student->exists) {
                    $validated['student_no'] = $student->student_no;
                } else {
                    $validated['student_no'] = app(StudentNumberAllocator::class)->allocate();
                }
                $validated['family_number'] = $validated['existing_family_number']
                    ?: ($validated['family_number'] ?: ('F' . $validated['student_id']));

                $duplicate = StudentEnrollment::where('academic_year_id', $validated['academic_year_id'])
                    ->whereHas('student', fn ($q) => $q->where('student_no', $validated['student_no']))
                    ->when($id, fn ($q) => $q->where('id', '!=', $id))
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'student_no' => "Unable to save Student Enrollment. Student '{$validated['student_no']}' is already enrolled for this academic year.",
                    ]);
                }

                // Adding an enrollment at another campus must not bypass the
                // restrictions on editing an existing student's shared profile.
                $mayUpdateStudent = !$student->exists || ($id
                    ? StudentEnrollmentPermissions::current()->canMutate(StudentEnrollment::findOrFail($id), 'update')
                    : StudentEnrollmentPermissions::current()->canEditStudent((int) $student->id));
                if ($mayUpdateStudent) {
                    $student->fill(\App\Support\StudentBirthplaceResolver::clearTextForSelectionChanges($student, $validated));
                    $student->fill(\App\Support\StudentAddressResolver::clearTextForSelectionChanges($student, $validated));

                    $student->fill(collect($validated)->only(['student_no', 'student_id', 'family_number', 'full_name_en', 'full_name_kh', 'gender', 'gender_kh', 'date_of_birth', 'nationality_country_id', 'home_phone', 'email', 'birth_country_id', 'birth_province_id', 'birth_district_id', 'birth_commune_id', 'birth_village_id', 'address_country_id', 'address_province_id', 'address_district_id', 'address_commune_id', 'address_village_id', 'address_house_no_en', 'address_house_no_kh', 'address_street_en', 'address_street_kh', 'current_address_en', 'current_address_kh', 'previous_school', 'experienced_english', 'test_result', 'tested_by', 'remarks'])->all());
                    if ($request->hasFile('photo')) {
                        $oldPhotoPath = $student->photo_path;
                        $photo = $request->file('photo');
                        $photoName = $this->studentPhotoFilename($student, 'webp');
                        $newPhotoPath = 'student_photos/'.$photoName;
                        $photoBytes = app(\App\Services\StudentPhotoProcessor::class)->webp($photo);
                        if (!Storage::disk('public')->put($newPhotoPath, $photoBytes)) {
                            throw ValidationException::withMessages(['photo' => 'Unable to store the new student photo. Please try again.']);
                        }
                        $student->photo_path = $newPhotoPath;
                        // Keep the original file until the entire enrollment update commits.
                        DB::afterCommit(function () use ($oldPhotoPath) {
                            if (!$oldPhotoPath) {
                                return;
                            }
                            try {
                                if (Student::where('photo_path', $oldPhotoPath)->exists()) {
                                    return;
                                }
                                if (!Storage::disk('public')->delete($oldPhotoPath)) {
                                    report(new \RuntimeException('Unable to delete replaced student photo: ' . $oldPhotoPath));
                                }
                            } catch (\Throwable $exception) {
                                report($exception);
                            }
                        });
                    }
                    if (!$id) $student->status = $validated['status'];
                    $student->save();
                    $student->ensureIdCardQrCode();

                    $family = $this->familyService->syncStudentFamily($student, $validated['family_number']);
                    $this->familyService->syncEnrollmentMember($family, 'mother', [
                        'full_name_en' => $validated['mother_name_en'] ?? null,
                        'full_name_kh' => $validated['mother_name_kh'] ?? null,
                        'occupation_en' => $validated['mother_occupation_en'] ?? null,
                        'occupation_kh' => $validated['mother_occupation_kh'] ?? null,
                        'workplace' => $validated['mother_workplace'] ?? null,
                        'nationality_country_id' => $validated['mother_nationality_country_id'] ?? null,
                        'occupation_id' => $validated['mother_occupation_id'] ?? null,
                        'phone' => $validated['mother_phone'] ?? null,
                    ], $student);
                    $this->familyService->syncEnrollmentMember($family, 'father', [
                        'full_name_en' => $validated['father_name_en'] ?? null,
                        'full_name_kh' => $validated['father_name_kh'] ?? null,
                        'occupation_en' => $validated['father_occupation_en'] ?? null,
                        'occupation_kh' => $validated['father_occupation_kh'] ?? null,
                        'workplace' => $validated['father_workplace'] ?? null,
                        'nationality_country_id' => $validated['father_nationality_country_id'] ?? null,
                        'occupation_id' => $validated['father_occupation_id'] ?? null,
                        'phone' => $validated['father_phone'] ?? null,
                    ], $student);
                    $this->familyService->syncEnrollmentMember($family, 'guardian', [
                        'full_name_en' => $validated['guardian_name_en'] ?? null,
                        'full_name_kh' => $validated['guardian_name_kh'] ?? null,
                        'occupation_en' => $validated['guardian_occupation_en'] ?? null,
                        'occupation_kh' => $validated['guardian_occupation_kh'] ?? null,
                        'workplace' => $validated['guardian_workplace'] ?? null,
                        'nationality_country_id' => $validated['guardian_nationality_country_id'] ?? null,
                        'occupation_id' => $validated['guardian_occupation_id'] ?? null,
                        'phone' => $validated['guardian_phone'] ?? null,
                    ], $student);
                }

                $enrollment = $id ? StudentEnrollment::lockForUpdate()->findOrFail($id) : new StudentEnrollment();
                $wasExisting = $enrollment->exists;
                if ($wasExisting) app(\App\Services\EnrollmentEditGuard::class)->preserve($request, $enrollment);
                $oldAssignment = $wasExisting ? $enrollment->only(['campus_id', 'academic_year_id', 'grade_id', 'class_id', 'academic_track_id', 'session_id']) : [];
                if ($wasExisting) {
                    $newAssignment = collect($validated)->only(['campus_id', 'academic_year_id', 'grade_id', 'class_id', 'academic_track_id', 'session_id'])
                        ->map(fn ($value) => $value === null || $value === '' ? null : (int) $value)
                        ->all();
                    $oldAssignment = collect($oldAssignment)
                        ->map(fn ($value) => $value === null || $value === '' ? null : (int) $value)
                        ->all();
                    if ($oldAssignment !== $newAssignment) {
                        throw ValidationException::withMessages([
                            'enrollment_id' => 'Enrollment assignment cannot be changed here. Use Transfer Student to change the campus, grade, class, academic year, track, or group.',
                        ]);
                    }
                }
                if (!$wasExisting) {
                    $enrollment->fill(collect($validated)->only(['campus_id', 'academic_year_id', 'grade_id', 'class_id', 'academic_track_id', 'session_id', 'placement_attempt_id', 'status'])->all());
                    $enrollment->group_id = null;
                    $enrollment->student_id = $student->id;
                    $academicYear = AcademicYear::findOrFail($validated['academic_year_id']);
                    $existingStatus = $wasExisting ? $enrollment->enrollment_status : null;
                    $requestedStatus = $validated['enrollment_status'] ?? null;
                    $terminalStatuses = ['withdrawn', 'transferred', 'graduated', 'cancelled'];
                    $enrollment->enrollment_status = in_array($requestedStatus, $terminalStatuses, true)
                        ? $requestedStatus
                        : (in_array($existingStatus, $terminalStatuses, true) && !$requestedStatus
                            ? $existingStatus
                            : match ($academicYear->lifecycle_status) {
                                'started' => 'active',
                                'pending' => 'pending',
                                'finished' => 'completed',
                                default => $requestedStatus ?: ($existingStatus ?: 'pending'),
                            });
                    $enrollment->student_type = StudentEnrollment::where('student_id', $student->id)
                        ->when($id, fn ($query) => $query->where('id', '!=', $id))
                        ->where('academic_year_id', '!=', $validated['academic_year_id'])
                        ->exists() ? 'old' : 'new';
                    $enrollment->enrolled_on = $validated['enrolled_on'] ?? ($enrollment->enrolled_on ?: now()->toDateString());
                    $enrollment->ended_on = $validated['ended_on'] ?? null;
                    $enrollment->exit_reason = $validated['exit_reason'] ?? null;
                    if (array_key_exists('enrollment_notes', $validated)) {
                        $enrollment->notes = $validated['enrollment_notes'];
                    }
                    $enrollment->save();
                    if ($placementAttempt) {
                        $placementAttempt->applicant->update(['enrolled_student_id' => $student->id, 'status' => 'enrolled']);
                        app(\App\Services\PlacementTests::class)->event($request->user(), 'student-enrolled', $placementAttempt->applicant, $placementAttempt, ['student_id' => $student->id, 'enrollment_id' => $enrollment->id]);
                    }
                }

                $newAssignment = $enrollment->only(['campus_id', 'academic_year_id', 'grade_id', 'class_id', 'academic_track_id', 'session_id']);
                $action = !$wasExisting ? 'enrolled' : ($oldAssignment !== $newAssignment ? 'assignment_changed' : 'updated');
                StudentEnrollmentHistory::create([
                    'enrollment_id' => $enrollment->id,
                    'student_id' => $student->id,
                    'action_type' => $action,
                    ...$newAssignment,
                    'enrollment_status' => $enrollment->enrollment_status,
                    'student_type' => $enrollment->student_type,
                    'effective_on' => $enrollment->ended_on ?: $enrollment->enrolled_on,
                    'reason' => $enrollment->exit_reason,
                    'notes' => $enrollment->notes,
                    'changed_by' => auth()->id(),
                ]);

                return $enrollment->load(['student', 'campus', 'academicYear', 'grade', 'schoolClass', 'academicTrack', 'schoolGroup', 'session']);
            });
        } catch (\Throwable $exception) {
            if ($newPhotoPath) {
                try {
                    Storage::disk('public')->delete($newPhotoPath);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
            throw $exception;
        }

        if (!$id && $request->hasSession()) $request->session()->put('enrollment_document_creation.'.$enrollment->student_id, [
            'user_id' => $request->user()?->id, 'expires_at' => now()->addMinutes(10)->timestamp,
        ]);
        return response()->json(['status' => 'success', 'message' => $id ? 'Student enrollment updated successfully.' : 'Student enrollment created successfully.', 'data' => $enrollment], $id ? 200 : 201);
    }

    private function studentPhotoFilename(Student $student, string $extension): string
    {
        $name = trim((string) ($student->full_name_en ?: $student->full_name_kh ?: 'Student'));
        $name = preg_replace('/[^\pL\pN]+/u', '_', $name) ?: 'Student';
        $name = trim($name, '_');
        $studentId = preg_replace('/[^\pL\pN]+/u', '_', trim((string) $student->student_id)) ?: $student->id;

        // A new URL on every upload prevents browsers and CDNs reusing cached photos.
        return $name . '_' . trim($studentId, '_') . '_' . Str::uuid() . '.' . strtolower($extension);
    }

    private function filteredEnrollmentStatsQuery(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $gradeClass = (string) $request->query('grade_class', '');
        [$filterGradeId, $filterClassId] = array_pad(explode(':', $gradeClass, 2), 2, null);

        return StudentEnrollment::query()
            ->tap(fn ($q) => app(\App\Services\StudentGradeRepetition::class)->applyFilter($q, $request->query('repetition_status')))
            ->leftJoin('tb_student', 'tb_student.id', '=', 'tb_student_enrollment.student_id')
            ->leftJoin('tb_school_info', 'tb_school_info.id', '=', 'tb_student_enrollment.campus_id')
            ->tap(fn ($q) => app(\App\Services\EnrollmentListSelection::class)->apply($q, $request))
            ->when($request->filled('campus_id'), fn ($q) => $q->where('tb_student_enrollment.campus_id', $request->integer('campus_id')))
            ->when($filterGradeId && $filterClassId, fn ($q) => $q->where('tb_student_enrollment.grade_id', (int) $filterGradeId)->where('tb_student_enrollment.class_id', (int) $filterClassId))
            ->when($request->filled('group_id'), fn ($q) => $q->where('tb_student_enrollment.session_id', $request->integer('group_id')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('tb_student_enrollment.student_id', $request->integer('student_id')))
            ->when($request->filled('enrollment_status'), fn ($q) => $q->where('tb_student_enrollment.enrollment_status', $request->string('enrollment_status')->toString()))
            ->when($search !== '', function ($q) use ($search) {
                $term = $search;
                $q->where(function ($query) use ($term) {
                    $query->where('tb_student.student_no', 'like', "%{$term}%")
                        ->orWhere('tb_student.student_id', 'like', "%{$term}%")
                        ->orWhere('tb_student.family_number', 'like', "%{$term}%")
                        ->orWhere('tb_student.full_name_en', 'like', "%{$term}%")
                        ->orWhere('tb_student.full_name_kh', 'like', "%{$term}%")
                        ->orWhere('tb_school_info.campus_name_en', 'like', "%{$term}%")
                        ->orWhere('tb_school_info.campus_name_kh', 'like', "%{$term}%");
                });
            });
    }

    private function enrollmentListStats(Request $request): array
    {
        $selectedYear = $request->filled('academic_year_id')
            ? AcademicYear::find($request->integer('academic_year_id'))
            : null;
        $completedYear = in_array($selectedYear?->lifecycle_status, ['finished', 'archived'], true);
        // Historical outcomes belong to the selected year, regardless of the student's current status.
        $cardStatus = $completedYear
            ? "tb_student_enrollment.enrollment_status IN ('completed', 'finished', 'graduated')"
            : "tb_student_enrollment.enrollment_status = 'active'";
        $row = $this->filteredEnrollmentStatsQuery($request)
            ->selectRaw("
                COUNT(DISTINCT tb_student_enrollment.student_id) as total_students,
                COUNT(DISTINCT CASE WHEN LOWER(tb_student.gender) IN ('male', 'm') THEN tb_student_enrollment.student_id END) as total_male,
                COUNT(DISTINCT CASE WHEN LOWER(tb_student.gender) IN ('female', 'f') THEN tb_student_enrollment.student_id END) as total_female,
                COUNT(DISTINCT CASE WHEN {$cardStatus} THEN tb_student_enrollment.student_id END) as active_students,
                COUNT(DISTINCT CASE WHEN {$cardStatus} AND LOWER(tb_student.gender) IN ('male', 'm') THEN tb_student_enrollment.student_id END) as active_male,
                COUNT(DISTINCT CASE WHEN {$cardStatus} AND LOWER(tb_student.gender) IN ('female', 'f') THEN tb_student_enrollment.student_id END) as active_female,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.enrollment_status = 'withdrawn' THEN tb_student_enrollment.student_id END) as withdrawn_students,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.enrollment_status = 'withdrawn' AND LOWER(tb_student.gender) IN ('male', 'm') THEN tb_student_enrollment.student_id END) as withdrawn_male,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.enrollment_status = 'withdrawn' AND LOWER(tb_student.gender) IN ('female', 'f') THEN tb_student_enrollment.student_id END) as withdrawn_female,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.student_type = 'new' THEN tb_student_enrollment.student_id END) as new_students,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.student_type = 'new' AND LOWER(tb_student.gender) IN ('male', 'm') THEN tb_student_enrollment.student_id END) as new_male,
                COUNT(DISTINCT CASE WHEN tb_student_enrollment.student_type = 'new' AND LOWER(tb_student.gender) IN ('female', 'f') THEN tb_student_enrollment.student_id END) as new_female
            ")
            ->first();

        $repetitionStats = ['repeating' => ['count'=>0,'male'=>0,'female'=>0], 'possible' => ['count'=>0,'male'=>0,'female'=>0]];
        $statusSql = app(\App\Services\StudentGradeRepetition::class)->statusSql();
        // Classify once in one grouped query instead of running the history
        // lookup separately for each repeating/possible card and gender count.
        $counts = $this->filteredEnrollmentStatsQuery($request)
            ->selectRaw("($statusSql) as repetition_status, LOWER(tb_student.gender) as gender, COUNT(DISTINCT tb_student_enrollment.student_id) as count")
            ->groupBy('repetition_status')->groupByRaw('LOWER(tb_student.gender)')->get();
        foreach ($counts as $count) {
            $key = ['confirmed'=>'repeating','possible'=>'possible'][$count->repetition_status] ?? null;
            if (!$key) continue;
            $repetitionStats[$key]['count'] += (int) $count->count;
            $gender = in_array($count->gender, ['male','m'], true) ? 'male' : (in_array($count->gender, ['female','f'], true) ? 'female' : null);
            if ($gender) $repetitionStats[$key][$gender] += (int) $count->count;
        }
        return [
            ...$repetitionStats,
            'total' => [
                'count' => (int) ($row->total_students ?? 0),
                'male' => (int) ($row->total_male ?? 0),
                'female' => (int) ($row->total_female ?? 0),
            ],
            'active' => [
                'label' => $completedYear ? 'Completed the Year' : 'Active Students',
                'count' => (int) ($row->active_students ?? 0),
                'male' => (int) ($row->active_male ?? 0),
                'female' => (int) ($row->active_female ?? 0),
            ],
            'withdrawn' => [
                'count' => (int) ($row->withdrawn_students ?? 0),
                'male' => (int) ($row->withdrawn_male ?? 0),
                'female' => (int) ($row->withdrawn_female ?? 0),
            ],
            'new' => [
                'count' => (int) ($row->new_students ?? 0),
                'male' => (int) ($row->new_male ?? 0),
                'female' => (int) ($row->new_female ?? 0),
            ],
        ];
    }

    private function enrollmentDependentFilterOptions(Request $request): array
    {
        $yearId = $request->integer('academic_year_id') ?: null;
        $campusId = $request->integer('campus_id') ?: null;
        $gradeClass = (string) $request->query('grade_class', '');
        [$gradeId, $classId] = array_pad(explode(':', $gradeClass, 2), 2, null);
        $groupId = $request->integer('group_id') ?: null;
        $studentId = $request->integer('student_id') ?: null;

        $base = fn () => app(\App\Services\EnrollmentListSelection::class)->apply(StudentEnrollment::query(), $request);
        $applyYear = fn ($query) => $query->when($yearId, fn ($q) => $q->where('tb_student_enrollment.academic_year_id', $yearId));
        $applyCampus = fn ($query) => $applyYear($query)->when($campusId, fn ($q) => $q->where('tb_student_enrollment.campus_id', $campusId));
        $applyGrade = fn ($query) => $applyCampus($query)->when($gradeId && $classId, fn ($q) => $q->where('tb_student_enrollment.grade_id', (int) $gradeId)->where('tb_student_enrollment.class_id', (int) $classId));
        $applyGroup = fn ($query) => $applyGrade($query)->when($groupId, fn ($q) => $q->where('tb_student_enrollment.session_id', $groupId));
        $applyStudent = fn ($query) => $applyGroup($query)->when($studentId, fn ($q) => $q->where('tb_student_enrollment.student_id', $studentId));
        $gradePlacements=$applyCampus($base())->select('tb_student_enrollment.grade_id','tb_student_enrollment.class_id')->distinct()->toBase();

        return [
            'campuses' => $applyYear($base())
                ->join('tb_school_info', 'tb_school_info.id', '=', 'tb_student_enrollment.campus_id')
                ->selectRaw('tb_student_enrollment.campus_id, MAX(tb_school_info.campus_name_en) as campus_name_en')
                ->groupBy('tb_student_enrollment.campus_id')
                ->orderBy('tb_school_info.campus_name_en')
                ->get(),
            'grades' => DB::query()->fromSub($gradePlacements,'placements')
                ->join('tb_grade', 'tb_grade.id', '=', 'placements.grade_id')
                ->join('tb_class', 'tb_class.id', '=', 'placements.class_id')
                ->select('placements.grade_id','placements.class_id','tb_grade.grade','tb_grade.grade_order','tb_class.class_name','tb_class.class_order')
                ->orderByRaw('CAST(tb_grade.grade_order AS UNSIGNED)')
                ->orderByRaw('CAST(tb_class.class_order AS UNSIGNED)')
                ->orderBy('tb_class.class_name')
                ->get(),
            'groups' => $applyGrade($base())
                ->join('tb_session', 'tb_session.id', '=', 'tb_student_enrollment.session_id')
                ->selectRaw('tb_student_enrollment.session_id as group_id, MAX(tb_session.session_short_name) as session_short_name, MAX(tb_session.session_order) as session_order')
                ->whereNotNull('tb_student_enrollment.session_id')
                ->groupBy('tb_student_enrollment.session_id')
                ->orderByRaw('CAST(tb_session.session_order AS UNSIGNED)')
                ->orderBy('tb_session.session_short_name')
                ->get(),
            'students' => $applyGroup(app(\App\Services\EnrollmentListSelection::class)->apply(StudentEnrollment::query(), $request, true))
                ->join('tb_student', 'tb_student.id', '=', 'tb_student_enrollment.student_id')
                ->selectRaw('tb_student_enrollment.student_id as student_record_id, MAX(tb_student.student_id) as student_code, MAX(tb_student.full_name_en) as full_name_en, MAX(tb_student.full_name_kh) as full_name_kh')
                ->groupBy('tb_student_enrollment.student_id')
                ->orderByRaw("LOWER(COALESCE(NULLIF(tb_student.full_name_en, ''), tb_student.full_name_kh, tb_student.student_id))")
                ->limit(1000)
                ->get(),
            'statuses' => $applyStudent($base())
                ->select('tb_student_enrollment.enrollment_status')
                ->whereNotNull('tb_student_enrollment.enrollment_status')
                ->distinct()
                ->orderBy('tb_student_enrollment.enrollment_status')
                ->get(),
        ];
    }

    private function isGrade12(?Grade $grade): bool
    {
        if (!$grade) {
            return false;
        }

        $values = [
            (string) $grade->grade,
            (string) $grade->grade_short_name,
        ];

        foreach ($values as $value) {
            if (preg_match('/(^|[^0-9])12([^0-9]|$)/', $value)) {
                return true;
            }
        }

        return false;
    }

    public function delete($id)
    {
        $enrollment = StudentEnrollment::find($id);
        if (!$enrollment) {
            return response()->json(['status' => 'error', 'message' => 'Student enrollment not found.'], 404);
        }

        abort_unless(StudentEnrollmentPermissions::current()->canMutate($enrollment, 'delete'), 403,
            'You do not have permission to delete this student enrollment in this campus.');
        $enrollment->delete();
        return response()->json(['status' => 'success', 'message' => 'Student enrollment deleted successfully.']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(StudentEnrollmentPermissions::current()->allows($action), 403);
    }

    private function authorizeFormAccess(): void
    {
        abort_unless(StudentEnrollmentPermissions::current()->canUseForm(), 403);
    }
}
