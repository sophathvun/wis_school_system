<?php
namespace App\Services;

use App\Models\{User,UserNotification,WmiExamCommittee};
use Illuminate\Support\Facades\{DB,Schema,Log};

class WmiCommitteeNotifications
{
    public function accounts()
    {
        return Schema::hasTable('users') ? User::where('status',1)->orderBy('name')->get(['id','name','username','staff_id','staff_profile_id']) : collect();
    }

    /** Resolve only explicit account links; names and phone numbers are never identities. */
    public function linkAssignments(array $document,array $content): array
    {
        $accounts=$this->accounts();$byId=$accounts->keyBy('id');$byStaff=$accounts->whereNotNull('staff_profile_id')->keyBy('staff_profile_id');
        foreach($document['groups'] as &$group)foreach($group['members'] as &$member){
            $userId=isset($member['slot'])?($content['invigilator_users'][$member['person_id']]??null):($member['user_id']??null);
            $user=$userId?$byId->get($userId):(!isset($member['slot'])?$byStaff->get($member['staff_id']??0):null);
            $member['user_id']=$user?->id;
        }
        unset($group,$member);return $document;
    }

    public function assignments(array $document,int $userId): array
    {
        $assignments=[];
        foreach($document['groups'] as $key=>$group)foreach($group['members'] as $member)if((int)($member['user_id']??0)===$userId){
            $assignments[]=['group'=>$key,'label'=>$group['label'],'duty'=>$group['duty'],...$member];
        }
        return $assignments;
    }

    public function staffCard(array $assignments): array
    {
        $member=$assignments[0]??[];$user=null;$person=null;
        if(!empty($member['user_id'])&&Schema::hasTable('users'))$user=User::find($member['user_id']);
        $staffId=$member['staff_id']??$user?->staff_profile_id;
        if($staffId&&Schema::hasTable('hrm_staff'))$person=\App\Models\Staff::with(['position','primaryCampus'])->find($staffId);
        $photo=$person?->photo_path?:$user?->photo_path;
        return [
            'name_kh'=>$person?->name_kh??'',
            'name_en'=>$person?->name_en?:($member['name']??$user?->name??'No committee members saved'),
            'position'=>$person?->position?->name?:($member['position']??''),
            'campus'=>$person?->primaryCampus?->campus_name_en?:($member['campus']??''),
            'photo'=>$photo?\Illuminate\Support\Facades\Storage::disk('public')->url($photo):null,
        ];
    }

    public function approved(WmiExamCommittee $committee): void
    {
        $document=$committee->snapshot;
        $ids=collect($document['groups'])->flatMap(fn($group)=>array_column($group['members'],'user_id'))->filter()->unique();
        foreach($ids as $userId){
            $roles=collect($this->assignments($document,(int)$userId))->pluck('label')->unique()->implode(', ');
            $notification=UserNotification::firstOrCreate(['user_id'=>$userId,'type'=>'wmi-committee-'.$committee->id.'-approved-'.$committee->version],[
                'title'=>'WMI Exam Committee Assignment Approved',
                'message'=>e('WMI '.$document['year'].' · '.$document['center'].' · Revision '.$committee->revision.'. Your assignment: '.$roles.'. View your assignment for rooms, examination schedule and committee meetings.'),
                'action_url'=>route('wmi-management.committees.my-assignment',$committee,false),
            ]);
            if($notification->wasRecentlyCreated)DB::afterCommit(function()use($notification){
                try{app(WebPushService::class)->sendToUsers([$notification->user_id],[
                    'title'=>$notification->title,'body'=>'Your WMI exam committee assignment has been approved.','url'=>route('notifications.open',$notification),'tag'=>'school-notification-'.$notification->id,
                ]);}catch(\Throwable $error){Log::warning('WMI committee push failed',['notification_id'=>$notification->id,'error'=>$error->getMessage()]);}
            });
        }
    }
}
