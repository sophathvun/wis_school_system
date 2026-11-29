import test from 'node:test';
import assert from 'node:assert/strict';
import {gepEnrollmentFilterChain,gepEnrollmentFilterChoices} from '../../resources/js/helpers/gepEnrollmentFilters.js';

const row=(year,term,campus,level,schoolClass,type,group)=>({academic_year_id:year,term_assignment_id:term,campus_id:campus,level_id:level,class_id:schoolClass,class_type_id:type,group_id:group});
const scopes=[row(1,1,1,1,1,1,1),row(1,1,1,1,1,2,2),row(1,1,1,1,2,1,3),row(1,1,1,2,2,2,4),row(1,1,2,3,3,3,5),row(1,2,3,4,4,4,6),row(2,3,4,5,5,5,7)];

test('GEP enrollment cascades year term campus level class type and group using the same enrollment',()=>{
    assert.deepEqual(gepEnrollmentFilterChain,['academic_year_id','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id']);
    const {choices}=gepEnrollmentFilterChoices(scopes,{academic_year_id:'1',term_assignment_id:'1',campus_id:'1',level_id:'1',class_id:'1',class_type_id:'2'});
    assert.deepEqual(choices.term_assignment_id,['1','2']);
    assert.deepEqual(choices.campus_id,['1','2']);
    assert.deepEqual(choices.level_id,['1','2']);
    assert.deepEqual(choices.class_id,['1','2']);
    assert.deepEqual(choices.class_type_id,['1','2']);
    assert.deepEqual(choices.group_id,['2']);
    assert.deepEqual(gepEnrollmentFilterChoices(scopes,{academic_year_id:'2'}).choices.campus_id,['4']);
});

test('stale descendants are cleared together and All parents include every matching option',()=>{
    const {values,choices}=gepEnrollmentFilterChoices(scopes,{academic_year_id:'1',term_assignment_id:'2',campus_id:'1',level_id:'1',class_id:'1',class_type_id:'2',group_id:'2'});
    for(const field of gepEnrollmentFilterChain.slice(2))assert.equal(values[field],'');
    assert.deepEqual(choices.campus_id,['3']);assert.deepEqual(choices.group_id,['6']);
    assert.deepEqual(gepEnrollmentFilterChoices(scopes,{}).choices.group_id,['1','2','3','4','5','6','7']);
    assert.deepEqual(gepEnrollmentFilterChoices([],{}).choices.group_id,[]);
});
