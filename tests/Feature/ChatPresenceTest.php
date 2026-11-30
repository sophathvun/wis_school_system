<?php

use App\Http\Controllers\ChatController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};

it('writes chat presence at most once per minute while keeping heartbeat responses successful',function(){
    Schema::create('users',function(Blueprint $table){$table->id();$table->string('name');$table->timestamp('last_seen_at')->nullable();$table->timestamps();});
    $user=User::create(['name'=>'Staff']);$request=Request::create('/communication/chat/heartbeat','POST');$request->setUserResolver(fn()=>$user);
    $controller=app(ChatController::class);$this->travelTo(now()->startOfSecond());
    DB::enableQueryLog();DB::flushQueryLog();
    expect($controller->heartbeat($request)->getData(true))->toBe(['ok'=>true]);
    $updates=fn()=>collect(DB::getQueryLog())->filter(fn($q)=>str_starts_with(strtolower($q['query']),'update'))->count();
    expect($updates())->toBe(1);$seen=$user->last_seen_at->copy();DB::flushQueryLog();
    for($i=0;$i<12;$i++)$controller->heartbeat($request);
    expect($updates())->toBe(0)->and($user->last_seen_at->equalTo($seen))->toBeTrue();
    $this->travel(61)->seconds();$controller->heartbeat($request);expect($updates())->toBe(1);
    // Presence middleware may have already refreshed the user during this request.
    DB::flushQueryLog();$user->forceFill(['last_seen_at'=>now()]);$controller->heartbeat($request);expect($updates())->toBe(0);
    DB::disableQueryLog();$this->travelBack();
});
