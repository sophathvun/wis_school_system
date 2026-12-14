import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const source=readFileSync(new URL('../../resources/js/enrollmentWorkflows.js',import.meta.url),'utf8');
const logic=source.slice(source.indexOf('                const syncTargetTrack ='),source.indexOf('                const sourceYearId ='))+'\nsyncTargetTrack();';
function run(gradeId,selected=''){
    const select={value:selected,required:false,disabled:true,set innerHTML(value){this.html=value;this.value='';}};
    const wrapper={classList:{toggle(name,hidden){wrapper.hidden=hidden;}}};
    const fields={to_grade_id:{value:gradeId},to_academic_track_id:select,to_academic_track_field:wrapper};
    const options={grades:[{id:1,grade:'Grade 12'},{id:2,grade:'Grade 11'},{id:3,grade:'Other',grade_short_name:'G12'}],academicTracks:[{id:1,grade_id:1,name_en:'Science'},{id:2,grade_id:1,name_en:'Social Science'},{id:3,grade_id:2,name_en:'Wrong grade'}]};
    vm.runInNewContext(logic,{field:id=>fields[id],options,esc:String,refreshSearchableValue(){},renderSearchable(){}});
    return {select,wrapper};
}
test('Grade 12 requires a searchable target track with choices restricted to the target grade',()=>{
    const {select,wrapper}=run('1','2');
    assert.equal(wrapper.hidden,false);assert.equal(select.required,true);assert.equal(select.disabled,false);assert.equal(select.value,'2');
    assert.match(select.html,/Science/);assert.match(select.html,/Social Science/);assert.doesNotMatch(select.html,/Wrong grade/);
});
test('leaving Grade 12 hides disables and clears the target track',()=>{
    const {select,wrapper}=run('2','2');
    assert.equal(wrapper.hidden,true);assert.equal(select.required,false);assert.equal(select.disabled,true);assert.equal(select.value,'');
});
test('Grade 12 short names are recognized and a selection from another grade is cleared',()=>{
    const {select,wrapper}=run('3','2');
    assert.equal(wrapper.hidden,false);assert.equal(select.required,true);assert.equal(select.value,'');
});
