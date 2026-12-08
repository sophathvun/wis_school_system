<?php

it('requires academic tracks for actual Grade 12 instead of grades sorted at position 12',function(){
    $controller=app(\App\Http\Controllers\StudentEnrollmentController::class);
    $method=new ReflectionMethod($controller,'isGrade12');
    foreach([
        [['grade'=>'Grade 8','grade_short_name'=>'G8','grade_order'=>12],false],
        [['grade'=>'Grade 1','grade_order'=>12],false],
        [['grade_order'=>12],false],
        [['grade'=>'Grade 12','grade_short_name'=>'G12','grade_order'=>16],true],
        [['grade'=>'12','grade_order'=>1],true],
        [['grade_short_name'=>'G12'],true],
        [['grade'=>'Grade 112'],false],
    ] as [$attributes,$expected])expect($method->invoke($controller,new \App\Models\Grade($attributes)))->toBe($expected);
    expect($method->invoke($controller,null))->toBeFalse();
});
