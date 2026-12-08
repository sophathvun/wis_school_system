import test from 'node:test';
import assert from 'node:assert/strict';
import {gradeIs12} from '../../resources/js/helpers/enrollment-grade.js';

test('Grade 8 at display order 12 does not require an academic track',()=>{
    assert.equal(gradeIs12({grade:'Grade 8',grade_short_name:'G8',grade_order:12}),false);
    assert.equal(gradeIs12({grade:'Grade 1',grade_order:12}),false);
    assert.equal(gradeIs12({grade_order:12}),false);
    assert.equal(gradeIs12(null),false);
});
test('Grade 12 uses its grade label or short name regardless of display order',()=>{
    for(const grade of [{grade:'Grade 12',grade_order:16},{grade:'12'},{grade_short_name:'G12'},{grade_short_name:'Grade 12'}])assert.equal(gradeIs12(grade),true);
    assert.equal(gradeIs12({grade:'Grade 112'}),false);
});
