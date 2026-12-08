<?php
namespace App\Http\Controllers;

use App\Models\GepEnrollment;
use App\Support\GepWithdrawalPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepWithdrawalDetailsController
{
    public static function version(GepEnrollment $row): string
    {
        return hash('sha256',json_encode($row->getAttributes()));
    }

    public function save(Request $request,string $source,int $record)
    {
        abort_unless(in_array($source,['history','enrollment'],true),404);
        $data=$request->validate(['version'=>['required','string','size:64'],
            'withdrawn_on'=>['required','date_format:Y-m-d','before_or_equal:today'],
            'reason'=>['required','string','max:500'],'notes'=>['nullable','string','max:2000']]);
        if(trim($data['reason'])==='')throw ValidationException::withMessages(['reason'=>'Enter the withdrawal reason.']);
        DB::transaction(function()use($request,$source,$record,$data){
            $event=$source==='history'?DB::table('tb_gep_enrollment_history')->where('id',$record)->where('action','withdrawn')->first():null;
            if($source==='history')abort_unless($event,404);
            // Lock enrollment before history, matching the withdrawal approval flow.
            $row=GepEnrollment::withTrashed()->whereKey($event?->enrollment_id??$record)->lockForUpdate()->firstOrFail();
            if($event)$event=DB::table('tb_gep_enrollment_history')->where('id',$event->id)->lockForUpdate()->first();
            $before=$event?(json_decode($event->after_values,true)??[]):$row->getAttributes();
            abort_unless(Access::allows($request->user(),'edit',(int)($before['campus_id']??0)),403);
            abort_unless(($before['enrollment_status']??'')==='withdrawn',422,'Only completed withdrawals can be corrected.');
            if(!$event)abort_unless(!DB::table('tb_gep_enrollment_history')->where('enrollment_id',$row->id)->where('action','withdrawn')->exists(),409,'A withdrawal history record now exists. Refresh and edit that record.');
            abort_unless(hash_equals($event?hash('sha256',$event->after_values):self::version($row),$data['version']),409,'This withdrawal changed. Refresh before editing again.');
            // Historical/imported enrollment dates may be inaccurate. Authorized
            // corrections must accept the actual withdrawal date without changing
            // the enrollment date. New withdrawal requests keep their date checks.
            $after=[...$before,'withdrawn_on'=>$data['withdrawn_on'],'withdrawal_reason'=>trim($data['reason']),'withdrawal_notes'=>trim($data['notes']??'')?:null];
            $updateCurrent=!$row->deleted_at&&$row->enrollment_status==='withdrawn';
            foreach(['gep_student_id','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id'] as $field)
                $updateCurrent=$updateCurrent&&(int)$row->$field===(int)($before[$field]??0);
            $updateCurrent=$updateCurrent&&($row->withdrawn_on?->toDateString()===(!empty($before['withdrawn_on'])?substr($before['withdrawn_on'],0,10):null));
            if($event){
                $latest=DB::table('tb_gep_enrollment_history')->where('enrollment_id',$row->id)->whereIn('action',['withdrawn','reentered','transferred','promoted'])->max('id');
                $updateCurrent=$updateCurrent&&(int)$latest===(int)$event->id;
                DB::table('tb_gep_enrollment_history')->where('id',$event->id)->update(['after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
                $eventId=$event->id;
            }else{
                $row->load(['campus','termAssignment.academicYear','termAssignment.term','level','schoolClass','classType','group']);
                $after['display']=['campus'=>$row->campus?->campus_name_en,'term'=>$row->termAssignment?->academicYear?->academic_year.' / '.$row->termAssignment?->term?->term_name,
                    'level'=>$row->level?->level_name,'class'=>$row->schoolClass?->class_name,'class_type'=>$row->classType?->type_name,'group'=>$row->group?->session_name];
                $eventId=DB::table('tb_gep_enrollment_history')->insertGetId(['enrollment_id'=>$row->id,'action'=>'withdrawn','before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
            if($updateCurrent){
                abort_unless(Access::allows($request->user(),'edit',(int)$row->campus_id),403);
                $row->update(['withdrawn_on'=>$data['withdrawn_on'],'withdrawal_reason'=>$after['withdrawal_reason'],'withdrawal_notes'=>$after['withdrawal_notes'],'updated_by'=>$request->user()->id]);
            }
            DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$row->id,'action'=>'withdrawal_details_corrected',
                'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>json_encode([...$after,'withdrawal_event_id'=>$eventId,'current_enrollment_updated'=>$updateCurrent],JSON_THROW_ON_ERROR),
                'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Withdrawal details updated. Statistics will use the corrected withdrawal date.']);
    }
}
