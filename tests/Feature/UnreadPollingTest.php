<?php

use App\Http\Controllers\{ChatController, NotificationController};
use App\Models\User;
use App\Services\SkippingGradeNotifications;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {$t->id();$t->string('name');$t->timestamp('last_seen_at')->nullable();$t->timestamps();});
    DB::table('users')->insert([['id'=>1,'name'=>'Reader','last_seen_at'=>now()],['id'=>2,'name'=>'Sender','last_seen_at'=>now()]]);
    (require database_path('migrations/2026_08_04_000026_create_chat_tables.php'))->up();
    Schema::create('user_notifications', function (Blueprint $t) {
        $t->id();$t->integer('user_id');$t->string('title');$t->text('message');$t->timestamp('read_at')->nullable();$t->timestamps();
    });
    $user=User::findOrFail(1);$this->request=Request::create('/notifications/unread');$this->request->setUserResolver(fn()=>$user);
    $this->mock(SkippingGradeNotifications::class,fn($mock)=>$mock->shouldReceive('pendingCount')->andReturn(0));
    $this->queries=function(callable $action){
        DB::enableQueryLog();DB::flushQueryLog();
        try {$data=$action()->getData(true);$count=count(DB::getQueryLog());return [$data,$count];}
        finally {DB::disableQueryLog();}
    };
});

it('uses one chat query when there are no unread messages',function(){
    [$data,$count]=($this->queries)(fn()=>app(ChatController::class)->unread($this->request));
    expect($data)->toBe(['unread'=>0,'latest_conversation_id'=>null])->and($count)->toBe(1);
});

it('counts only incoming unread messages in the readers conversations and finds the latest conversation',function(){
    foreach([1,2,3] as $id)DB::table('chat_conversations')->insert(['id'=>$id,'created_by'=>2]);
    foreach([1,2] as $id)DB::table('chat_conversation_users')->insert(['conversation_id'=>$id,'user_id'=>1,'last_read_at'=>now()->subHour()]);
    $message=fn($conversation,$sender,$date,$deleted=null)=>DB::table('chat_messages')->insertGetId([
        'conversation_id'=>$conversation,'user_id'=>$sender,'message'=>'Hello','created_at'=>$date,'deleted_at'=>$deleted]);
    $message(1,2,now()->subHours(2)); // Already read.
    $message(1,2,now());$message(2,2,now());
    $message(1,1,now()); // Own message.
    $message(3,2,now()); // Not a member.
    $message(1,2,now(),now()); // Deleted.
    [$data,$count]=($this->queries)(fn()=>app(ChatController::class)->unread($this->request));
    expect($data)->toBe(['unread'=>2,'latest_conversation_id'=>2])->and($count)->toBe(2);
});

it('reuses the notification list for the latest read notification without another query',function(){
    foreach(range(1,7) as $id)DB::table('user_notifications')->insert(['id'=>$id,'user_id'=>1,'title'=>'Notice','message'=>'Text','read_at'=>now(),'created_at'=>now()]);
    DB::table('user_notifications')->insert(['id'=>8,'user_id'=>2,'title'=>'Private','message'=>'Private','created_at'=>now()]);
    [$data,$count]=($this->queries)(fn()=>app(NotificationController::class)->unread($this->request));
    expect($count)->toBe(2)->and($data['unread'])->toBe(0)->and($data['latest']['id'])->toBe(7)
        ->and(array_column($data['items'],'id'))->toBe([7,6,5,4,3]);
});

it('preserves the newest overall notification when older unread items remain',function(){
    DB::table('user_notifications')->insert([
        ['id'=>1,'user_id'=>1,'title'=>'Unread','message'=>'Text','read_at'=>null,'created_at'=>now()],
        ['id'=>2,'user_id'=>1,'title'=>'Read','message'=>'Text','read_at'=>now(),'created_at'=>now()],
    ]);
    [$data,$count]=($this->queries)(fn()=>app(NotificationController::class)->unread($this->request));
    expect($data['unread'])->toBe(1)->and($data['latest']['id'])->toBe(2)->and($data['items'][0]['id'])->toBe(1)->and($count)->toBe(3);
});
