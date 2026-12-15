<?php

use App\Services\WmiExamCenterMap;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

it('compresses detailed maps to real WebP files below 40000 bytes',function(string $format){
    Storage::fake('public');
    $image=imagecreatetruecolor(1200,800);
    // Detailed deterministic texture exercises compression and resizing, rather than a blank image.
    for($y=0;$y<800;$y+=2)for($x=0;$x<1200;$x+=2){
        $color=(($x*73856093)^($y*19349663))&0xffffff;
        imagefilledrectangle($image,$x,$y,$x+1,$y+1,$color);
    }
    ob_start();
    try{match($format){'png'=>imagepng($image),'jpg'=>imagejpeg($image,null,95),'webp'=>imagewebp($image,null,95)};$bytes=ob_get_contents();}
    finally{ob_end_clean();imagedestroy($image);}
    expect(strlen($bytes))->toBeGreaterThan(40_000);
    $file=UploadedFile::fake()->createWithContent('map.'.$format,$bytes);
    $path=app(WmiExamCenterMap::class)->store($file);
    $saved=Storage::disk('public')->get($path);$size=getimagesizefromstring($saved);
    expect($path)->toEndWith('.webp')->and(strlen($saved))->toBeLessThan(40_000)
        ->and($size['mime'])->toBe('image/webp')
        ->and($size[0]/$size[1])->toBeBetween(1.49,1.51);
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
})->with(['png','jpg','webp']);

it('does not store unreadable images',function(){
    Storage::fake('public');
    try{app(WmiExamCenterMap::class)->store(UploadedFile::fake()->createWithContent('map.png','invalid image'));$this->fail('Expected map validation.');}
    catch(ValidationException $error){expect($error->errors())->toHaveKey('map_image');}
    expect(Storage::disk('public')->allFiles())->toBe([]);
});
