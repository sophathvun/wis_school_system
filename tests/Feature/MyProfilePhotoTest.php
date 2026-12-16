<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Schema,Storage};

beforeEach(function(){
    Schema::create('users',function(Blueprint $table){
        $table->id();$table->string('name');$table->string('username')->unique();$table->string('email')->unique();
        $table->string('password')->nullable();$table->string('login_identifier')->default('username');$table->string('photo_path')->nullable();
        $table->boolean('must_change_password')->default(false);$table->timestamps();
    });
    Storage::fake('public');
    $this->user=User::create(['name'=>'Profile User','username'=>'profile-user','email'=>'profile@example.com','login_identifier'=>'username']);
    $this->withoutMiddleware()->actingAs($this->user);
    $this->details=['name'=>'Profile User','username'=>'profile-user','email'=>'profile@example.com','login_identifier'=>'username'];
});

it('saves the current users cropped photo and replaces only their unused old photo',function(){
    Storage::disk('public')->put('users/old.webp','old photo');$this->user->update(['photo_path'=>'users/old.webp']);
    $this->from('/profile')->post(route('profile.update'),$this->details+['photo'=>UploadedFile::fake()->image('edited-photo.png',400,400)])
        ->assertRedirect('/profile')->assertSessionHasNoErrors()->assertSessionHas('success');
    $path=$this->user->fresh()->photo_path;
    expect($path)->toStartWith('users/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);Storage::disk('public')->assertMissing('users/old.webp');
    $size=getimagesize(Storage::disk('public')->path($path));
    expect($size['mime'])->toBe('image/webp')->and($size[0])->toBe(400)->and($size[1])->toBe(400)
        ->and(Storage::disk('public')->size($path))->toBeLessThanOrEqual(40960);
});

it('reports upload validation errors and retains the saved photo',function(){
    $this->user->update(['photo_path'=>'users/retained.webp']);Storage::disk('public')->put('users/retained.webp','retained');
    $request=\Illuminate\Http\Request::create('/profile','POST',$this->details,[],['photo'=>UploadedFile::fake()->create('bad.txt',1,'text/plain')]);
    $request->setUserResolver(fn()=>$this->user);
    try{app(\App\Http\Controllers\AuthController::class)->updateProfile($request);test()->fail('Expected an invalid photo to be rejected.');}
    catch(\Illuminate\Validation\ValidationException $error){expect($error->errors())->toHaveKey('photo');}
    expect($this->user->fresh()->photo_path)->toBe('users/retained.webp');Storage::disk('public')->assertExists('users/retained.webp');
});
