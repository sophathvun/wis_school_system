<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EnrollmentWorkflowAction;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Session;
use App\Models\SkippingGradeSetting;
use App\Models\SkippingGradeCampusSetting;
use App\Models\StudentEnrollment;
use App\Models\StudentEnrollmentHistory;
use App\Models\StudentSkippingGrade;
use App\Models\User;
use App\Support\StudentSkippingGradePermissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentSkippingGradeService
{
    public function authorize(User $user, string $action, ?int $campus = null): void
    {
        abort_unless(StudentSkippingGradePermissions::allows($user,$action,$campus),403);
    }

    public function eligibleSourceEnrollments(bool $historical = false)
    {
        if ($historical) return StudentEnrollment::whereHas('academicYear',fn($q)=>$q->regular()->where('lifecycle_status','finished'))
            ->whereNotIn('enrollment_status',['pending','cancelled','promotion_cancelled']);
        return StudentEnrollment::where('tb_student_enrollment.status',1)->whereHas('student',fn($q)=>$q->where('status',1))
            ->whereHas('academicYear',fn($q)=>$q->regular()->whereIn('lifecycle_status',['pending','started','finished']))
            ->where(function ($q) {
                $q->where(fn($active)=>$active->where('enrollment_status','active')->whereHas('academicYear',fn($year)=>$year->operational()))
                    ->orWhere(fn($completed)=>$completed->where('enrollment_status','completed')->whereExists(function ($promotion) {
                        $promotion->selectRaw('1')->from('tb_student_enrollment_workflow as promotion')
                            ->leftJoin('tb_student_enrollment_workflow as promotion_parent','promotion_parent.id','=','promotion.parent_workflow_id')
                            ->join('tb_student_enrollment as promoted','promoted.id','=','promotion.target_enrollment_id')
                            ->join('tb_academic_year as promoted_year','promoted_year.id','=','promoted.academic_year_id')
                            ->whereRaw("(CASE WHEN promotion.action_type = 're_promotion' THEN promotion_parent.source_enrollment_id ELSE promotion.source_enrollment_id END) = tb_student_enrollment.id")
                            ->whereColumn('promotion.student_id','tb_student_enrollment.student_id')
                            ->whereColumn('promoted.student_id','tb_student_enrollment.student_id')
                            ->whereColumn('promoted.campus_id','tb_student_enrollment.campus_id')
                            ->whereColumn('promoted.academic_year_id','!=','tb_student_enrollment.academic_year_id')
                            ->whereIn('promotion.action_type',['promotion','class_promotion','selected_promotion','re_promotion'])->where('promotion.status','completed')
                            ->where('promoted.status',1)->whereIn('promoted.enrollment_status',['active','pending'])
                            ->where('promoted_year.period_type','regular')->whereIn('promoted_year.lifecycle_status',['pending','started'])
                            ->whereNull('promoted_year.deleted_at');
                        foreach (['campus_id','academic_year_id','grade_id','class_id'] as $field) {
                            $promotion->whereRaw("(CASE WHEN promotion.action_type = 're_promotion' THEN promotion_parent.from_{$field} ELSE promotion.from_{$field} END) = tb_student_enrollment.{$field}")
                                ->whereColumn('promotion.to_'.$field,'promoted.'.$field);
                        }
                        $fromSession="(CASE WHEN promotion.action_type = 're_promotion' THEN promotion_parent.from_session_id ELSE promotion.from_session_id END)";
                        $promotion->whereRaw("({$fromSession} = tb_student_enrollment.session_id OR ({$fromSession} IS NULL AND tb_student_enrollment.session_id IS NULL))")
                            ->whereRaw('(promotion.to_session_id = promoted.session_id OR (promotion.to_session_id IS NULL AND promoted.session_id IS NULL))');
                    }));
            });
    }

    public function deleteRequest(User $user, StudentSkippingGrade $record, string $reason): void
    {
        abort_unless($user->isSuperAdmin(),403);
        $reason=trim($reason);
        if($reason===''||mb_strlen($reason)>1000)$this->invalid('reason','Enter a deletion reason using up to 1,000 characters.');
        DB::transaction(function()use($user,$record,$reason){
            $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
            if(!StudentSkippingGradePermissions::canDelete($user,$record)){
                $this->invalid('request','This request cannot be deleted because it has been approved or is linked to an enrollment change.');
            }
            $record->forceFill(['deleted_by'=>$user->id,'deletion_reason'=>$reason,'updated_by'=>$user->id])->save();
            $record->delete();
            app(SkippingGradeNotifications::class)->deleted($record);
        });
    }

    public function saveDraft(User $user, array $data, ?StudentSkippingGrade $record = null): StudentSkippingGrade
    {
        if ($record) $this->authorizeEdit($user,$record);
        else $this->authorize($user,'create');
        $paths=[];
        try {
        return DB::transaction(function () use ($user,$data,$record,&$paths) {
            if ($record) {
                $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
                $this->authorizeEdit($user,$record);
                if ((int)$data['enrollment_id'] !== $record->enrollment_id) $this->invalid('enrollment_id','The student cannot be changed on an existing request.');
            }
            $enrollment=StudentEnrollment::with(['student','campus','academicYear','grade','schoolClass','session'])->whereKey($data['enrollment_id'])->lockForUpdate()->firstOrFail();
            $historical=$record ? $record->isHistorical() : (bool)($data['historical']??false);
            if (!$record) abort_unless(StudentSkippingGradePermissions::canCreateAtCampus($user,$enrollment->campus_id,$historical),403);
            $data['historical']=$historical;
            $this->activeSource($enrollment,(int)($data['target_academic_year_id']??$enrollment->academic_year_id),$historical);
            if ($record) $this->unchangedSource($record,$enrollment);
            if (StudentSkippingGrade::where('enrollment_id',$enrollment->id)->whereIn('status',$historical?['draft','pending','approved']:['draft','pending'])->when($record,fn($q)=>$q->where('id','!=',$record->id))->exists()) {
                $this->invalid('enrollment_id',$historical?'This enrollment already has a draft, submitted or approved grade skipping request.':'This student already has a draft or submitted grade skipping request.');
            }
            [$grade,$class,$year]=$this->target($enrollment,$data);
            if ($historical) $this->historicalDate($enrollment->academicYear,$year,$data['application_date'],'application_date');
            $targetSession=isset($data['target_session_id']) ? Session::find($data['target_session_id']) : null;
            $promotion=$historical?null:$this->targetPlacement($enrollment,$year,$grade);
            if (isset($data['average_score']) && $data['average_score'] > $data['average_scale']) $this->invalid('average_score','The average cannot exceed the selected score scale.');
            $snapshot=[
                'historical'=>$historical,
                'name_en'=>$enrollment->student->full_name_en,'name_kh'=>$enrollment->student->full_name_kh,
                'student_id'=>$enrollment->student->student_id,'date_of_birth'=>$enrollment->student->date_of_birth?->format('Y-m-d'),
                'gender'=>$enrollment->student->gender,'campus_en'=>$enrollment->campus->campus_name_en,'campus_kh'=>$enrollment->campus->campus_name_kh,
                'academic_year'=>$enrollment->academicYear->academic_year,
                'target_academic_year'=>$year->academic_year,
                'source_grade'=>$enrollment->grade->grade_short_name ?: $enrollment->grade->grade,
                'source_class'=>$enrollment->schoolClass->class_name,
                'source_session'=>$enrollment->session?->session_short_name ?: $enrollment->session?->session_name,
                'target_session'=>$targetSession?->session_short_name ?: $targetSession?->session_name,
                'target_grade'=>$grade->grade_short_name ?: $grade->grade,'target_class'=>$class->class_name,
            ];
            if ($promotion) $snapshot['existing_promotion']=$this->promotionContext($promotion);
            foreach (['requester','submitter','approval_flow_changes'] as $person) {
                if (isset($record?->student_snapshot[$person])) $snapshot[$person]=$record->student_snapshot[$person];
            }
            $values=collect($data)->only(['target_grade_id','target_class_id','target_session_id','application_date','parent_name','parent_phone','reason','criteria','average_score','average_scale','committee_names'])->all();
            $values['target_academic_year_id']=$year->id;
            $values['parent_name']=Str::upper($values['parent_name']);
            $values['committee_names']=SkippingGradeSetting::current()->requestCommitteeNames(
                $data['committee_names']??$record?->committee_names??SkippingGradeCampusSetting::namesFor($enrollment->campus_id));
            $values['criteria']['custom_options']=app(SkippingGradeTemplateService::class)->captureCheckboxOptions(
                SkippingGradeSetting::current()->request_template??[],$data['custom_options']??[]);
            $values+=['student_snapshot'=>$snapshot,'updated_by'=>$user->id];
            if (!$record) {
                $settings=SkippingGradeSetting::whereKey(SkippingGradeSetting::current()->id)->lockForUpdate()->firstOrFail();
                $values['approval_flow_mode']=$settings->approval_flow_mode ?? 'legacy';
                $values+=['enrollment_id'=>$enrollment->id,'student_id'=>$enrollment->student_id,'campus_id'=>$enrollment->campus_id,
                    'academic_year_id'=>$enrollment->academic_year_id,'source_grade_id'=>$enrollment->grade_id,'source_class_id'=>$enrollment->class_id,
                    'source_session_id'=>$enrollment->session_id,'created_by'=>$user->id,'status'=>'draft'];
                $record=StudentSkippingGrade::create($values);
            } else {
                $record->update($values);
            }
            $documentMarkers=isset($data['document_markers']) || array_key_exists('parent_signed_documents',$data)?($data['parent_signed_documents']??[]):null;
            if (!empty($data['documents']) || $documentMarkers!==null) $this->storeSupportingDocuments($user,$record,$data['documents']??[],$paths,$documentMarkers,$data['document_count']??null);
            return $record->fresh();
        });
        } catch (\Throwable $e) { Storage::disk('local')->delete($paths); throw $e; }
    }

    public function uploadSupportingDocuments(User $user, StudentSkippingGrade $record, array $files, ?array $parentSignedIndexes = null, ?int $expectedDocumentCount = null): void
    {
        $this->authorizeEdit($user,$record);
        $paths=[];
        try {
            DB::transaction(function () use ($user,$record,$files,$parentSignedIndexes,$expectedDocumentCount,&$paths) {
                $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
                $this->authorizeEdit($user,$record);
                $this->storeSupportingDocuments($user,$record,$files,$paths,$parentSignedIndexes,$expectedDocumentCount);
            });
        } catch (\Throwable $e) { Storage::disk('local')->delete($paths); throw $e; }
    }

    private function storeSupportingDocuments(User $user, StudentSkippingGrade $record, array $files, array &$paths, ?array $parentSignedIndexes = null, ?int $expectedDocumentCount = null): void
    {
        abort_unless($record->status==='draft',403,'Attachments can only be added to a draft.');
        $documents=$record->supporting_documents??[];
        if ($expectedDocumentCount!==null && $expectedDocumentCount!==count($documents)) $this->invalid('documents','The attached documents changed. Refresh the request before saving or submitting.');
        if (count($files)>10) $this->invalid('documents','Upload at most 10 files at a time.');
        if (count($documents)+count($files)>20) $this->invalid('documents','A request can have up to 20 supporting documents.');
        foreach ($files as $file) {
            try { $stored=app(SkippingGradeDocumentStorage::class)->storeUpload($record,$file); }
            catch (ValidationException $exception) { throw $exception; }
            catch (\Throwable $exception) { report($exception); $this->invalid('documents','Unable to save the document. Please try again.'); }
            $paths[]=$stored['path'];
            $documents[]=$stored+['uploaded_by'=>$user->id,'uploaded_at'=>now()->toIso8601String()];
        }
        if ($parentSignedIndexes!==null) {
            foreach ($parentSignedIndexes as $index) {
                if (filter_var($index,FILTER_VALIDATE_INT)===false || !array_key_exists((int)$index,$documents)) $this->invalid('parent_signed_documents','Choose an attached document to mark as a parent-signed request.');
            }
            $marked=array_fill_keys(array_map('intval',$parentSignedIndexes),true);
            foreach ($documents as $index=>&$document) $document['is_parent_signed']=isset($marked[$index]);
            unset($document);
        }
        $record->update(['supporting_documents'=>$documents,'updated_by'=>$user->id]);
    }

    public function authorizeEdit(User $user, StudentSkippingGrade $record): void
    {
        if ($record->usesSequentialFlow()) abort_unless(app(SkippingGradeWorkflow::class)->canView($user,$record),403);
        abort_unless(StudentSkippingGradePermissions::canEdit($user,$record),403,'This request cannot be edited with your current permissions or status.');
    }

    public function submit(User $user, StudentSkippingGrade $record, string $signedDate, ?UploadedFile $file = null, array $documents = [], ?array $parentSignedIndexes = null, ?int $expectedDocumentCount = null): StudentSkippingGrade
    {
        if ($record->usesSequentialFlow()) abort_unless(app(SkippingGradeWorkflow::class)->canView($user,$record),403);
        abort_unless(StudentSkippingGradePermissions::canSubmit($user,$record),403);
        if ($documents || $parentSignedIndexes!==null) $this->authorizeEdit($user,$record);
        $path=null;
        $workflowFiles=[];
        $documentPaths=[];
        try {
            return DB::transaction(function () use ($user,$record,$signedDate,$file,$documents,$parentSignedIndexes,$expectedDocumentCount,&$path,&$workflowFiles,&$documentPaths) {
                $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
                $this->requireStatus($record,'draft');
                if ($documents || $parentSignedIndexes!==null) {
                    $this->authorizeEdit($user,$record);
                    $this->storeSupportingDocuments($user,$record,$documents,$documentPaths,$parentSignedIndexes,$expectedDocumentCount);
                }
                $enrollment=StudentEnrollment::whereKey($record->enrollment_id)->lockForUpdate()->firstOrFail();
                $this->activeSource($enrollment,(int)$record->target_academic_year_id,$record->isHistorical()); $this->unchangedSource($record,$enrollment);
                [$grade,,$year]=$this->target($enrollment,$record->toArray()+['historical'=>$record->isHistorical()]);
                if (!$record->isHistorical()) $this->targetPlacement($enrollment,$year,$grade,$record);
                $workflow=app(SkippingGradeWorkflow::class);
                $workflow->capture($record,$workflowFiles);
                $snapshot=$record->student_snapshot;
                if ($record->creator) $snapshot['requester']=$workflow->snapshot($record->creator,'Requested By','campus',$record->campus_id);
                $centralSubmission=StudentSkippingGradePermissions::canSubmitHistorical($user,$record);
                $snapshot['submitter']=$workflow->snapshot($user,'Submitted By',$centralSubmission?'central':'campus',$centralSubmission?null:$record->campus_id);
                if ($file) {
                    $path=$file->store(app(SkippingGradeDocumentStorage::class)->directory($record),'local');
                    if (!$path) $this->invalid('signed_request','Unable to store the signed request. Please try again.');
                }
                $record->update(['status'=>'pending','parent_signed_at'=>$signedDate,'signed_request_path'=>$path,
                    'student_snapshot'=>$snapshot,
                    'committee_names'=>SkippingGradeSetting::current()->requestCommitteeNames($record->committee_names??[]),
                    'submitted_at'=>now(),'submitted_by'=>$user->id,'updated_by'=>$user->id]);
                app(SkippingGradeNotifications::class)->awaiting($record);
                return $record->fresh();
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('local')->delete($path);
            Storage::disk('local')->delete($workflowFiles);
            Storage::disk('local')->delete($documentPaths);
            throw $e;
        }
    }

    public function approve(User $user, StudentSkippingGrade $record, array $data): StudentSkippingGrade
    {
        if (!$record->usesSequentialFlow()) $this->authorize($user,'approve',$record->campus_id);
        $files=[];
        try {
            return DB::transaction(function () use ($user,$record,$data,&$files) {
                $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
                $this->requireStatus($record,'pending');
                $workflow=app(SkippingGradeWorkflow::class);
                $centralHistorical=StudentSkippingGradePermissions::canApproveHistorical($user,$record);
                $step=$record->usesSequentialFlow()&&!$centralHistorical?$workflow->decisionStep($user,$record,$data,true):null;
                if (!$record->parent_signed_at) $this->invalid('status','The parent-signed request has not been submitted.');
                if (empty($data['vp_signed'])) $this->invalid('vp_signed','Confirm that the VP has signed the final request.');
                $enrollment=StudentEnrollment::with(['student','academicYear','grade'])->whereKey($record->enrollment_id)->lockForUpdate()->firstOrFail();
                $this->activeSource($enrollment,(int)$record->target_academic_year_id,$record->isHistorical()); $this->unchangedSource($record,$enrollment);
                [$targetGrade,,$targetYear]=$this->target($enrollment,$record->toArray()+['historical'=>$record->isHistorical()]);
                if ($record->isHistorical()) $this->historicalDate($enrollment->academicYear,$targetYear,$data['effective_date'],'effective_date');
                $promotion=$record->isHistorical()?null:$this->targetPlacement($enrollment,$targetYear,$targetGrade,$record);
                $yearCode=trim((string)$enrollment->academicYear->ay_code);
                if ($yearCode==='') $this->invalid('settings','Set the AY Code for the current academic year in Academic Year settings before approving.');
                $settings=SkippingGradeSetting::whereKey(1)->lockForUpdate()->firstOrFail();
                $customOptions=app(SkippingGradeTemplateService::class)->captureCheckboxOptions($settings->approval_template??[],$data['custom_options']??[]);
                $signer=$record->usesSequentialFlow()&&!$centralHistorical?($record->workflow_signer_snapshot??[]):$settings->toArray();
                if (empty($signer['signer_name_kh'])) $this->invalid('settings','Save the VP name, digital signature, and stamp in Approval Settings first.');
                $snapshot=\Illuminate\Support\Arr::only($signer,['signer_name_kh','signer_name_en','signer_title_kh','signer_title_en']);
                foreach (['signature_path','stamp_path'] as $key) {
                    $source=$signer[$key]??null;
                    if (!$source || !Storage::disk('local')->exists($source)) $this->invalid('settings','Upload the VP digital signature and approval stamp in Approval Settings first.');
                    $copy='grade-skipping/approvals/'.$record->id.'/'.Str::uuid().'.'.pathinfo($source,PATHINFO_EXTENSION);
                    $files[]=$copy;
                    if (!Storage::disk('local')->copy($source,$copy)) $this->invalid('settings','Unable to prepare the approval signature and stamp. Please try again.');
                    $snapshot[$key]=$copy;
                }
                $snapshot['notes']=$data['approval_notes'] ?? '';
                if($centralHistorical){
                    $snapshot['central_historical_approval']=['user_id'=>$user->id,'user_name'=>$user->name,'approved_at'=>now()->toIso8601String(),
                        'original_flow'=>$record->approval_flow_mode,'original_steps'=>$record->approvalSteps()->with('reviewers')->get()->toArray()];
                    // Retain the saved review steps for audit without presenting them as completed reviews.
                    $record->approval_flow_mode='legacy';
                }
                $snapshot['age_decision']=$data['age_decision'] ?? 'standard';
                $snapshot['school_decision']=$data['school_decision'] ?? 'internal';
                $snapshot['obligations']=array_map(fn($value)=>(bool)$value,$data['obligations'] ?? []);
                $snapshot['custom_options']=$customOptions;
                $reference=$settings->number_prefix.$yearCode.'-'.str_pad((string)$record->id,3,'0',STR_PAD_LEFT);
                if (filled($data['reference_number']??null)) {
                    if (!$record->isHistorical()) $this->invalid('reference_number','An original approval number can only be entered for a historical request.');
                    $snapshot['generated_reference_number']=$reference;
                    $reference=$this->validatedApprovalNumber($data['reference_number'],$record);
                }
                if ($promotion) $snapshot['existing_promotion']=$this->promotionContext($promotion);
                if ($record->isHistorical()) {
                    $snapshot['historical']=true;
                    $snapshot['enrollment_unchanged']=true;
                    $targetEnrollment=null;
                } else {
                    $beforeEnrollment=$promotion?->targetEnrollment??$enrollment;
                    $studentSnapshot=$record->student_snapshot;
                    $remark='Skipped from '.$studentSnapshot['source_grade'].$studentSnapshot['source_class']
                        .' | Approval No: '.$reference;
                    $history=[
                        'enrollment_id'=>$beforeEnrollment->id,'student_id'=>$beforeEnrollment->student_id,'campus_id'=>$beforeEnrollment->campus_id,
                        'academic_year_id'=>$beforeEnrollment->academic_year_id,'grade_id'=>$beforeEnrollment->grade_id,'class_id'=>$beforeEnrollment->class_id,
                        'academic_track_id'=>$beforeEnrollment->academic_track_id,'session_id'=>$beforeEnrollment->session_id,
                        'enrollment_status'=>$beforeEnrollment->enrollment_status,'student_type'=>$beforeEnrollment->student_type,
                        'effective_on'=>$data['effective_date'],'reason'=>'Approved grade skipping: '.$reference,
                        'notes'=>filled($record->reason) ? $record->reason."\n".$remark : $remark,'changed_by'=>$user->id,
                    ];
                    $before=StudentEnrollmentHistory::create($history+['action_type'=>'grade_skipping_from']);
                    $existingNotes=($promotion || $targetYear->id == $enrollment->academic_year_id) ? $beforeEnrollment->notes : null;
                    $targetValues=[
                        'grade_id'=>$record->target_grade_id,'class_id'=>$record->target_class_id,'session_id'=>$record->target_session_id,'group_id'=>null,
                        'academic_track_id'=>$beforeEnrollment->grade->education_level_id == $targetGrade->education_level_id ? $beforeEnrollment->academic_track_id : null,
                        'notes'=>filled($existingNotes) ? $existingNotes."\n".$remark : $remark,
                    ];
                    if ($promotion) {
                        $targetEnrollment=$promotion->targetEnrollment;
                        $targetEnrollment->update($targetValues);
                    } elseif ($targetYear->id == $enrollment->academic_year_id) {
                        $enrollment->update($targetValues);
                        $targetEnrollment=$enrollment;
                    } else {
                        $targetEnrollment=StudentEnrollment::create($targetValues+[
                            'student_id'=>$enrollment->student_id,'campus_id'=>$enrollment->campus_id,'academic_year_id'=>$targetYear->id,
                            'status'=>true,'student_type'=>'old','enrollment_status'=>$targetYear->isCurrent()?'active':'pending','enrolled_on'=>$data['effective_date'],
                        ]);
                    }
                    StudentEnrollmentHistory::create(array_replace($history,[
                        'action_type'=>'grade_skipping','source_history_id'=>$before->id,'grade_id'=>$record->target_grade_id,
                        'enrollment_id'=>$targetEnrollment->id,'academic_year_id'=>$targetYear->id,'enrollment_status'=>$targetEnrollment->enrollment_status,'student_type'=>$targetEnrollment->student_type,
                        'class_id'=>$record->target_class_id,'session_id'=>$record->target_session_id,'academic_track_id'=>$targetEnrollment->academic_track_id,
                    ]));
                }
                $record->update([
                    'status'=>'approved','reference_number'=>$reference,'approval_snapshot'=>$snapshot,
                    'target_enrollment_id'=>$targetEnrollment?->id,
                    'approved_by'=>$user->id,'approved_at'=>now(),'updated_by'=>$user->id,
                    'approval_date'=>$data['approval_date'],'received_date'=>$data['received_date'],
                    'review_date'=>$data['review_date'],'effective_date'=>$data['effective_date'],
                ]);
                if ($step) $workflow->complete($step,$user,'approved',$data['approval_notes']??null);
                app(SkippingGradeNotifications::class)->completed($record);
                DB::afterCommit(function () use ($record,$user) {
                    try { \App\Jobs\ProcessSkippingDocumentArchive::dispatch('organize',$record->id,$user->id); }
                    catch (\Throwable $e) { report($e); } // Approval remains valid if the worker is unavailable.
                });
                return $record->fresh();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($files);
            throw $e;
        }
    }

    public function reject(User $user, StudentSkippingGrade $record, string $reason, array $expected = []): void
    {
        if (!$record->usesSequentialFlow()) $this->authorize($user,'reject',$record->campus_id);
        DB::transaction(function () use ($user,$record,$reason,$expected) {
            $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($record,'pending');
            if ($record->usesSequentialFlow()) {
                $workflow=app(SkippingGradeWorkflow::class);
                $step=$workflow->decisionStep($user,$record,$expected);
                $workflow->complete($step,$user,'rejected',$reason);
                $record->approvalSteps()->where('status','waiting')->update(['status'=>'cancelled','updated_at'=>now()]);
            }
            $record->update(['status'=>'rejected','rejection_reason'=>$reason,'rejected_by'=>$user->id,'rejected_at'=>now(),'updated_by'=>$user->id]);
            app(SkippingGradeNotifications::class)->completed($record);
        });
    }

    public function updateHistoricalApprovalNumber(User $user, StudentSkippingGrade $record, array $data): StudentSkippingGrade
    {
        $this->authorize($user,'approve',$record->campus_id);
        return DB::transaction(function () use ($user,$record,$data) {
            $record=StudentSkippingGrade::whereKey($record->id)->lockForUpdate()->firstOrFail();
            $this->authorize($user,'approve',$record->campus_id);
            if ($record->status!=='approved' || (!$record->isHistorical() && empty($record->student_snapshot['historical_import']))) {
                $this->invalid('reference_number','Only approved historical requests can have their original approval number corrected.');
            }
            // Serialize number changes with final approvals, which lock these settings too.
            SkippingGradeSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if (($data['previous_reference_number']??null)!==$record->reference_number) {
                $this->invalid('reference_number','The approval number changed. Refresh this page before correcting it.');
            }
            $number=$this->validatedApprovalNumber($data['reference_number']??'',$record);
            $reason=trim((string)($data['correction_reason']??''));
            if ($reason==='' || mb_strlen($reason)>1000) $this->invalid('correction_reason','Enter a correction reason of up to 1,000 characters.');
            $previousDates=$record->approvalDates();
            $dates=array_intersect_key($data,$previousDates);
            if ($dates) {
                if (json_decode($data['previous_approval_dates']??'',true)!==$previousDates) {
                    $this->invalid('approval_date','The approval dates changed. Refresh this page before correcting them.');
                }
                $dates=array_replace($previousDates,$dates);
                \Illuminate\Support\Facades\Validator::make($dates,[
                    'approval_date'=>['required','date_format:Y-m-d','before_or_equal:today'],
                    'received_date'=>['nullable','date_format:Y-m-d','before_or_equal:approval_date'],
                    'review_date'=>['nullable','date_format:Y-m-d','before_or_equal:approval_date'],
                    'effective_date'=>['nullable','date_format:Y-m-d','before_or_equal:today'],
                ])->validate();
                if (!empty($dates['received_date']) && !empty($dates['review_date']) && $dates['review_date']<$dates['received_date']) {
                    $this->invalid('review_date','The review date cannot be earlier than the received date.');
                }
            }
            if ($number===$record->reference_number && (!$dates || $dates===$previousDates)) return $record;
            $snapshot=$record->approval_snapshot??[];
            if ($number!==$record->reference_number) $snapshot['reference_number_changes'][]=[
                'previous'=>$record->reference_number,'number'=>$number,'reason'=>$reason,
                'user_id'=>$user->id,'user_name'=>$user->name,'changed_at'=>now()->toIso8601String(),
            ];
            if ($dates && $dates!==$previousDates) $snapshot['approval_date_changes'][]=[
                'previous'=>$previousDates,'dates'=>$dates,'reason'=>$reason,
                'user_id'=>$user->id,'user_name'=>$user->name,'changed_at'=>now()->toIso8601String(),
            ];
            $record->update(['reference_number'=>$number,'approval_snapshot'=>$snapshot,'updated_by'=>$user->id]+$dates);
            return $record->fresh();
        });
    }

    private function validatedApprovalNumber(string $number, StudentSkippingGrade $record): string
    {
        $number=trim($number);
        if ($number==='' || mb_strlen($number)>60 || preg_match('/[\x00-\x1F\x7F]/u',$number)) {
            $this->invalid('reference_number','Enter the original approval number using up to 60 characters on one line.');
        }
        if (StudentSkippingGrade::where('reference_number',$number)->whereKeyNot($record->id)->exists()) {
            $this->invalid('reference_number','This approval number is already used by another request.');
        }
        return $number;
    }

    private function requireStatus(StudentSkippingGrade $record, string $status): void
    {
        if(!empty($record->student_snapshot['historical_import']))$this->invalid('status','This is a historical request. Use a reviewed historical correction instead of submitting or deciding it again.');
        if ($record->status !== $status) $this->invalid('status','This request is '.$record->status.'. Refresh the form before continuing.');
    }

    private function activeSource(StudentEnrollment $enrollment, int $targetYearId, bool $historical = false): void
    {
        if ($historical) {
            if (!$enrollment->student || !$enrollment->grade || !$enrollment->schoolClass || !$enrollment->academicYear || $enrollment->academicYear->isSummer() || $enrollment->academicYear->lifecycle_status!=='finished'
                || in_array($enrollment->enrollment_status,['pending','cancelled','promotion_cancelled'],true)) $this->invalid('enrollment_id','Choose an existing enrollment in a finished regular academic year for historical entry.');
            $this->targetYear($enrollment,$targetYearId,true);
            return;
        }
        if (!$enrollment->status || !$enrollment->student?->status) $this->invalid('enrollment_id','This student is no longer active.');
        $year=$enrollment->academicYear;
        if (!$year || $year->isSummer()) $this->invalid('enrollment_id','Select a student in a regular academic year.');
        if ($enrollment->enrollment_status==='completed' && in_array($year->lifecycle_status,['pending','started','finished'],true)
            && $this->existingPromotions($enrollment,$targetYearId)->isNotEmpty()) return;
        if ($enrollment->enrollment_status==='completed') $this->invalid('enrollment_id','This completed enrollment has no matching valid promotion. Central Office must review the next-year placement.');
        if ($enrollment->enrollment_status!=='active' || !in_array($year->lifecycle_status,['pending','started'],true)) {
            $this->invalid('enrollment_id','Select an active enrollment or a completed enrollment with a valid promotion to the requested year.');
        }
    }

    public function existingPromotions(StudentEnrollment $source, ?int $yearId = null): \Illuminate\Support\Collection
    {
        if (!$source->status || $source->enrollment_status!=='completed') return collect();
        $years=$this->targetAcademicYears($source->academicYear)->pluck('id');
        return EnrollmentWorkflowAction::with(['parentWorkflow','targetEnrollment.grade','targetEnrollment.schoolClass','targetEnrollment.academicYear'])
            ->where(fn($q)=>$q->where('source_enrollment_id',$source->id)
                ->orWhere(fn($re)=>$re->where('action_type','re_promotion')->whereHas('parentWorkflow',fn($parent)=>$parent->where('source_enrollment_id',$source->id))))
            ->where('student_id',$source->student_id)
            ->whereIn('action_type',['promotion','class_promotion','selected_promotion','re_promotion'])->where('status','completed')
            ->whereIn('to_academic_year_id',$years)->when($yearId,fn($q)=>$q->where('to_academic_year_id',$yearId))
            ->latest('id')->get()->filter(function ($promotion) use ($source) {
                $target=$promotion->targetEnrollment;
                if (!$target || !$target->status || !$target->grade || !$target->schoolClass || !$target->academicYear
                    || !in_array($target->enrollment_status,['pending','active'],true)
                    || (int)$target->academic_year_id===(int)$source->academic_year_id
                    || (int)$target->student_id!==(int)$source->student_id
                    || (int)$target->campus_id!==(int)$source->campus_id) return false;
                $original=$promotion->action_type==='re_promotion'?$promotion->parentWorkflow:$promotion;
                if (!$original || (int)$original->source_enrollment_id!==(int)$source->id) return false;
                foreach (['campus_id','academic_year_id','grade_id','class_id','session_id'] as $field) {
                    if ((string)$original->{'from_'.$field}!==(string)$source->$field
                        || (string)$promotion->{'to_'.$field}!==(string)$target->$field) return false;
                }
                return true;
            })->unique('target_enrollment_id')->values();
    }

    public function promotionContext(EnrollmentWorkflowAction $promotion): array
    {
        $target=$promotion->targetEnrollment;
        $fields=['id','student_id','campus_id','academic_year_id','grade_id','class_id','session_id','group_id',
            'academic_track_id','status','enrollment_status','student_type','enrolled_on','ended_on'];
        return ['workflow_id'=>$promotion->id,'target'=>collect($fields)->mapWithKeys(fn($field)=>[$field=>(string)$target->getRawOriginal($field)])->all(),
            'grade'=>($target->grade->grade_short_name ?: $target->grade->grade).$target->schoolClass->class_name,
            'grade_order'=>(int)$target->grade->grade_order,'academic_year'=>$target->academicYear->academic_year];
    }

    private function unchangedSource(StudentSkippingGrade $record, StudentEnrollment $enrollment): void
    {
        foreach (['student_id'=>'student_id','campus_id'=>'campus_id','academic_year_id'=>'academic_year_id','source_grade_id'=>'grade_id','source_class_id'=>'class_id','source_session_id'=>'session_id'] as $from=>$to) {
            if ((string)$record->{$from} !== (string)$enrollment->{$to}) $this->invalid('enrollment_id','The student enrollment changed after this request was created. Create a new request using the current enrollment.');
        }
    }

    private function target(StudentEnrollment $enrollment, array $data): array
    {
        $year=$this->targetYear($enrollment,(int)($data['target_academic_year_id']??$enrollment->academic_year_id),(bool)($data['historical']??false));
        $historical=(bool)($data['historical']??false);
        $grade=Grade::when(!$historical,fn($q)=>$q->where('status',1))->find($data['target_grade_id']);
        $class=SchoolClass::when(!$historical,fn($q)=>$q->where('status',1))->find($data['target_class_id']);
        if (!$grade || (int)$grade->grade_order <= (int)$enrollment->grade->grade_order) $this->invalid('target_grade_id','The requested grade must be higher than the current grade.');
        if (!$class || ($class->grade_id && $class->grade_id != $grade->id) || ($class->academic_year_id && $class->academic_year_id != $year->id)) $this->invalid('target_class_id','Select a class available for the requested grade and requested academic year.');
        $session=$data['target_session_id'] ?? null;
        if ($session && !Session::when(!$historical,fn($q)=>$q->where('status',1))->whereKey($session)->exists()) $this->invalid('target_session_id','Select a valid group for this request.');
        if ($class->session_id && $class->session_id != $session) $this->invalid('target_session_id','The selected group does not match the requested class.');
        return [$grade,$class,$year];
    }

    public function targetAcademicYears(AcademicYear $source, bool $historical = false): \Illuminate\Support\Collection
    {
        $range=fn($name)=>preg_match('/^(\d{4})\s*[-\/]\s*(\d{4})$/',trim($name),$matches)?[(int)$matches[1],(int)$matches[2]]:null;
        $sourceRange=$range($source->academic_year);
        return AcademicYear::regular()->when($historical,fn($q)=>$q->where('lifecycle_status','finished'),fn($q)=>$q->operational())->orderBy('academic_year')->get()->filter(function ($year) use ($source,$sourceRange,$range) {
            if ($year->id == $source->id) return true;
            $targetRange=$range($year->academic_year);
            return $sourceRange && $sourceRange[1]===$sourceRange[0]+1 && $targetRange===[$sourceRange[0]+1,$sourceRange[1]+1];
        })->values();
    }

    private function historicalDate(AcademicYear $source, AcademicYear $target, string $date, string $field): void
    {
        $start=(int)substr($source->academic_year,0,4);
        $end=(int)substr($target->academic_year,-4);
        if ($date>now('Asia/Bangkok')->toDateString() || ($start>=1900 && $end>=$start && ((int)substr($date,0,4)<$start || (int)substr($date,0,4)>$end))) {
            $this->invalid($field,'Choose a past date within the source and requested academic years.');
        }
    }

    public function targetYear(StudentEnrollment $enrollment, int $id, bool $historical = false): AcademicYear
    {
        $year=$this->targetAcademicYears($enrollment->academicYear,$historical)->firstWhere('id',$id);
        if (!$year) $this->invalid('target_academic_year_id',$historical?'Select the source or following finished regular academic year.':'Select the current or next operational regular academic year.');
        return $year;
    }

    private function targetPlacement(StudentEnrollment $source, AcademicYear $year, Grade $grade, ?StudentSkippingGrade $record = null): ?EnrollmentWorkflowAction
    {
        $saved=$record?->student_snapshot['existing_promotion']??null;
        $promotion=null;
        if ($year->id!=$source->academic_year_id) {
            $existing=StudentEnrollment::where('student_id',$source->student_id)->where('academic_year_id',$year->id)->lockForUpdate()->first();
            if ($existing) {
                $promotion=$this->existingPromotions($source,$year->id)->first(fn($item)=>(int)$item->target_enrollment_id===(int)$existing->id);
                if (!$promotion) $this->invalid('target_academic_year_id','This student already has an enrollment in the requested academic year without a matching valid promotion. Central Office must review it.');
                if ((int)$grade->grade_order <= (int)$promotion->targetEnrollment->grade->grade_order) {
                    $this->invalid('target_grade_id','The requested grade must be higher than the grade the student was already promoted to.');
                }
            }
        }
        if ($record) {
            $current=$promotion?$this->promotionContext($promotion):null;
            if (($saved['workflow_id']??null)!==($current['workflow_id']??null) || ($saved['target']??null)!==($current['target']??null)) {
                $this->invalid('target_academic_year_id','The existing next-year placement changed after this request was saved. Review and update the request before submitting or approving.');
            }
        }
        return $promotion;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
