<?php
namespace App\Services;

use App\Models\{WmiOnlineApplication,WmiOnlineSetting,WmiRegistration,WmiYear,WmiExamCenter,WmiSchool,Student,StudentEnrollment,SchoolInfo,User};
use App\Support\WmiPermissions;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};
use Illuminate\Http\UploadedFile;

class WmiOnlineRegistration
{
    public const STATUSES=['pending_review'=>'Pending payment review','payment_verified'=>'Payment verified / IR review','needs_correction'=>'Needs correction','rejected'=>'Rejected','confirmed'=>'Confirmed'];

    public function information(array $input,int $year): array
    {
        foreach(['phone_number','telegram_number'] as $field){
            $raw=preg_replace('/[\s().-]+/','',(string)($input[$field]??''));
            $raw=preg_replace('/^(?:\+?855|00855)/','0',$raw);
            $value=\App\Support\PhoneNumber::formatCambodian($raw);
            $input[$field]=$value===''?null:$value;
        }
        $data=Validator::make($input,[
            'student_source'=>['required','in:western,other'],'student_code'=>['nullable','string','max:80','required_if:student_source,western','regex:/^[0-9]+$/'],
            'student_name'=>['required','string','max:150'],'student_name_kh'=>['nullable','string','max:150'],
            'date_of_birth'=>['required','date_format:Y-m-d','before:today'],'gender'=>['required','in:M,F'],
            'current_grade'=>['required','string','max:30'],'grade_contest'=>['required',Rule::in(\App\Http\Controllers\WmiRegistrationController::GRADES)],
            'campus_id'=>['nullable','integer','required_if:student_source,western',Rule::exists('tb_school_info','id')->where('status',1)],
            'school_name'=>['nullable','string','max:150','required_if:student_source,other'],'school_type'=>['nullable','in:Private,Public','required_if:student_source,other'],
            'school_name_other'=>['nullable','string','max:150','required_if:school_name,__other__'],
            'wmi_exam_center_id'=>['required','integer',Rule::exists('wmi_exam_centers','id')->where('wmi_year_id',$year)],
            'phone_number'=>['required','string','max:40','regex:/^0[1-9][0-9] [0-9]{3} [0-9]{3,4}$/'],'telegram_number'=>['nullable','string','max:40','regex:/^0[1-9][0-9] [0-9]{3} [0-9]{3,4}$/'],
            'email_address'=>['nullable','email','max:150','regex:/^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/'],
        ])->validate();
        $data['student_name']=trim($data['student_name']);$data['enrollment_id']=null;
        if($data['student_source']==='western'){
            // Recheck the identity on submission; never trust the browser auto-filled fields.
            $student=Student::where('student_id',trim($data['student_code']))->whereDate('date_of_birth',$data['date_of_birth'])->first();
            $enrollment=$student?\App\Support\WmiStudentPlacement::latest(StudentEnrollment::where('student_id',$student->id)->where('campus_id',$data['campus_id'])
                ->whereNotIn('enrollment_status',['cancelled','promotion_cancelled']))->first():null;
            if(!$enrollment)throw ValidationException::withMessages(['student_code'=>'Please check the Western Student ID, date of birth and campus. Contact the WMI team if they do not match.']);
            $canonical=\App\Http\Controllers\WmiRegistrationController::enrollmentData($enrollment);
            foreach(['student_name','student_name_kh','date_of_birth','gender','current_grade'] as $field){
                if(filled($canonical[$field]??null))$data[$field]=$canonical[$field];
            }
            $data['enrollment_id']=$enrollment->id;$data['student_code']=$student->student_id;
            $data['school_name']='WESTERN INTERNATIONAL SCHOOL';$data['school_type']='Private';
            $data['campus_study']=SchoolInfo::findOrFail($data['campus_id'])->campus_name_en;
        }else{
            if($data['school_name']==='__other__'){
                $name=preg_replace('/\s+/u',' ',trim($data['school_name_other']??''));
                if(!preg_match("/^[A-Za-z0-9 .,\x{2019}'&()\/#:+\x{2013}\x{2014}-]+$/u",$name)||!preg_match('/[A-Za-z]/',$name))
                    throw ValidationException::withMessages(['school_name_other'=>'Enter the school name in English letters.']);
                $name=strtoupper($name);
                $school=WmiSchool::whereRaw('UPPER(TRIM(name_en)) = ?',[$name])->first();
                if($school&&$school->school_type!==$data['school_type'])throw ValidationException::withMessages(['school_type'=>'This school is already assigned under a different School Type. Please select the matching type.']);
                $data['school_name']=$name;
                $data['school_name_other']=$name;$data['school_other']=true;
            }else{
                $school=WmiSchool::where('name_en',trim($data['school_name']))->where('school_type',$data['school_type'])->first();
                if(!$school)throw ValidationException::withMessages(['school_name'=>'Select a school from the assigned schools matching the selected School Type.']);
                $data['school_name']=$school->name_en;$data['school_type']=$school->school_type;
                unset($data['school_name_other']);
            }
            $data['student_code']=null;$data['campus_id']=null;$data['campus_study']='OTHER';
        }
        app(WmiContestEligibility::class)->validate(WmiYear::findOrFail($year),$data);
        return $data;
    }

    public function identity(array $data): string
    {
        return hash('sha256',$data['student_source']==='western'?'wis:'.$data['student_code']:
            'other:'.Str::lower(preg_replace('/\s+/u',' ',trim($data['student_name']))).'|'.$data['date_of_birth'].'|'.Str::lower(trim($data['school_name'])));
    }

    public function submit(WmiOnlineSetting $setting,array $information,UploadedFile $receipt,string $paymentReference,string $token,?WmiOnlineApplication $existing=null,array $referenceDocuments=[]): WmiOnlineApplication
    {
        $paths=[];
        try{
            $path=$receipt->store('wmi-online-receipts','local');$paths[]=$path;
            $documents=[];
            if($information['student_source']==='other')foreach($referenceDocuments as $document){
                $pdf=$document->getMimeType()==='application/pdf';
                $bytes=$pdf?$document->getContent():WmiReferenceImage::webp($document->getContent());
                $extension=$pdf?'pdf':'webp';
                $documentPath='wmi-online-reference-documents/'.Str::uuid().'.'.$extension;$paths[]=$documentPath;
                if(!Storage::disk('local')->put($documentPath,$bytes))throw new \RuntimeException('Unable to save reference document.');
                $documents[]=['path'=>$documentPath,'name'=>pathinfo($document->getClientOriginalName(),PATHINFO_FILENAME).'.'.$extension,'size'=>strlen($bytes)];
            }
            return DB::transaction(function()use($setting,$information,$receipt,$paymentReference,$token,$existing,$path,$documents){
                WmiYear::whereKey($setting->wmi_year_id)->lockForUpdate()->firstOrFail();
                $setting=WmiOnlineSetting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
                if(!$existing)abort_unless($setting->isOpen(),403,'Online registration is closed.');
                $record=$existing?WmiOnlineApplication::whereKey($existing->id)->lockForUpdate()->firstOrFail():null;
                if($record&&$record->status!=='needs_correction')throw ValidationException::withMessages(['application'=>'This application is not open for correction.']);
                if($information['student_source']==='other')$information['reference_documents']=$documents?:($record?->information['reference_documents']??[]);
                $identity=$this->identity($information);
                if(WmiOnlineApplication::where('wmi_year_id',$setting->wmi_year_id)->where('identity_hash',$identity)->when($record,fn($q)=>$q->where('id','!=',$record->id))->exists())
                    throw ValidationException::withMessages(['application'=>'An application already exists for these details. Please use your private application link or contact the WMI team.']);
                if($information['student_source']==='western'&&WmiRegistration::where('wmi_year_id',$setting->wmi_year_id)->where('student_code',$information['student_code'])->exists())
                    throw ValidationException::withMessages(['application'=>'A registration already exists. Please contact the WMI team.']);
                $values=['information'=>$information,'identity_hash'=>$identity,'receipt_path'=>$path,'receipt_name'=>$receipt->getClientOriginalName(),
                    'payment_reference'=>$paymentReference,'status'=>'pending_review','payment_verified_by'=>null,'payment_verified_at'=>null,'review_note'=>null];
                $previous=$record?->information;
                if($record)$record->update($values);
                else $record=WmiOnlineApplication::create($values+['wmi_year_id'=>$setting->wmi_year_id,'reference'=>'WMI-ON-'.Str::upper((string)Str::uuid()),'token_hash'=>hash('sha256',$token)]);
                $record->events()->create(['action'=>$existing?'resubmitted':'submitted','details'=>['before'=>$previous,'after'=>$information,'receipt_path'=>$path,'payment_reference'=>$paymentReference,'consent_accepted_at'=>now()->toIso8601String()]]);
                return $record;
            });
        }catch(\Throwable $error){Storage::disk('local')->delete($paths);throw $error;}
    }

    public function review(WmiOnlineApplication $application,User $user,string $action,string $stage,?string $note): WmiOnlineApplication
    {
        $permission=$action==='confirm'||$stage==='ir'?'confirm':'payment';
        abort_unless(WmiPermissions::allows($user,'wmi-management.preliminary-round.online-applications.'.$permission),403);
        return DB::transaction(function()use($application,$user,$action,$stage,$note){
            WmiYear::whereKey($application->wmi_year_id)->lockForUpdate()->firstOrFail();
            $record=WmiOnlineApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if($action==='confirm'&&$record->status==='confirmed')return $record;
            $expected=$stage==='ir'?'payment_verified':'pending_review';
            if($record->status!==$expected)throw ValidationException::withMessages(['action'=>'This application has changed. Refresh and review its current status.']);
            $before=$record->status;
            if($action==='verify'){
                if($stage!=='accountant')throw ValidationException::withMessages(['action'=>'Only the payment review stage can verify payment.']);
                $record->fill(['status'=>'payment_verified','payment_verified_by'=>$user->id,'payment_verified_at'=>now(),'review_note'=>$note]);
            }elseif(in_array($action,['correction','reject'],true)){
                if(blank($note))throw ValidationException::withMessages(['note'=>'Enter the reason or requested correction for the applicant.']);
                $record->fill(['status'=>$action==='correction'?'needs_correction':'rejected','review_note'=>$note]);
            }elseif($action==='confirm'){
                if($stage!=='ir'||!$record->payment_verified_by)throw ValidationException::withMessages(['action'=>'Payment must be verified before IR confirmation.']);
                $data=$record->information;
                $center=WmiExamCenter::whereKey($data['wmi_exam_center_id'])->where('wmi_year_id',$record->wmi_year_id)->firstOrFail();
                if($data['student_source']==='western'){
                    $enrollment=StudentEnrollment::whereKey($data['enrollment_id'])->firstOrFail();
                    if($enrollment->student?->student_id!==$data['student_code'])throw ValidationException::withMessages(['action'=>'The Western student identity changed. Request a correction.']);
                    if(WmiRegistration::where('wmi_year_id',$record->wmi_year_id)->where(fn($q)=>$q->where('student_code',$data['student_code'])->orWhere('enrollment_id',$data['enrollment_id']))->exists())
                        throw ValidationException::withMessages(['action'=>'This student is already registered for this WMI year. No duplicate was created.']);
                }else{
                    if(WmiRegistration::where('wmi_year_id',$record->wmi_year_id)->whereRaw('LOWER(TRIM(student_name)) = ?',[Str::lower(trim($data['student_name']))])->whereDate('date_of_birth',$data['date_of_birth'])->exists())
                        throw ValidationException::withMessages(['action'=>'A matching candidate already exists. Review it before confirming.']);
                }
                $key=Str::lower(preg_replace('/\s+/u',' ',trim($data['school_name'])));
                $school=WmiSchool::whereRaw('LOWER(TRIM(name_en)) = ?',[$key])->first()
                    ?? WmiSchool::firstOrCreate(['name_key'=>$key],['name_en'=>$data['school_name'],'school_type'=>$data['school_type']]);
                $registration=WmiRegistration::create(collect($data)->only(['student_source','student_code','student_name','student_name_kh','date_of_birth','gender','current_grade','grade_contest','campus_study','phone_number','telegram_number','email_address','enrollment_id'])->all()+[
                    'wmi_year_id'=>$record->wmi_year_id,'wmi_exam_center_id'=>$center->id,'wmi_school_id'=>$school->id,'reference'=>'WMI-'.Str::upper((string)Str::uuid()),
                    'campus_registered'=>'Online','registrar_campus_id'=>null,'registered_by'=>null,'registration_channel'=>'online',
                    'reference_documents'=>$data['student_source']==='other'?($data['reference_documents']??null):null,
                ]);
                $record->fill(['status'=>'confirmed','wmi_registration_id'=>$registration->id,'confirmed_by'=>$user->id,'confirmed_at'=>now(),'review_note'=>$note]);
            }else throw ValidationException::withMessages(['action'=>'Unknown review action.']);
            $record->save();$record->events()->create(['action'=>$action,'user_id'=>$user->id,'note'=>$note,'details'=>['from'=>$before,'to'=>$record->status,'registration_id'=>$record->wmi_registration_id]]);
            return $record;
        });
    }
}
