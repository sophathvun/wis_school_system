import test from 'node:test';
import assert from 'node:assert/strict';
import {schoolGrade,contestGradeRange} from '../../resources/js/helpers/wmiContestGradeRules.js';

test('every September–August boundary matches the supplied WMI 2027 DOB table',()=>{
    for(let grade=1;grade<=12;grade++)for(const dob of [`${2020-grade}-09-01`,`${2021-grade}-08-31`]){
        assert.equal(contestGradeRange(dob,String(grade),'2020-09-01').recommended,String(grade));
    }
    assert.equal(contestGradeRange('2020-09-01','K','2020-09-01').recommended,'K');
    assert.equal(contestGradeRange('2008-08-31','12','2020-09-01').recommended,null);
});

test('DOB grade is the minimum and a higher school grade extends the eligible range',()=>{
    assert.deepEqual(contestGradeRange('2017-10-15','5A','2020-09-01'),{recommended:'3',current:'5',allowed:['3','4','5']});
    assert.deepEqual(contestGradeRange('2015-10-15','Grade 3','2020-09-01'),{recommended:'5',current:'3',allowed:['5']});
    assert.deepEqual(contestGradeRange('2018-10-15','K3-A','2020-09-01').allowed,['2']);
    for(const current of ['6','7','8'])assert.deepEqual(contestGradeRange('2012-10-15',current,'2020-09-01').allowed,['8']);
    assert.deepEqual(contestGradeRange('2012-10-15','10','2020-09-01').allowed,['8','9','10']);
});

test('school grades map Kindergarten and nursery to K without treating K3 as Grade 3',()=>{
    for(const value of ['K','K1-E','K2','K3-A','K3B','K1A','K2C','K3B - Morning','KG','Kindergarten 1','Nursery','N-A'])assert.equal(schoolGrade(value),0,value);
    for(const value of ['Grade 12','12A','3','Grade 3','3B','0'])assert.equal(schoolGrade(value),Number(value.match(/\d+/)[0]),value);
    for(const value of ['','Grade 13','13A','unknown','3.5','Kitchen','K3Blue'])assert.equal(schoolGrade(value),null,value);
});

test('compact kindergarten classes retain the recommended K selection',()=>{
    assert.deepEqual(contestGradeRange('2021-06-03','K3B','2020-09-01'),{recommended:'K',current:'K',allowed:['K']});
});

test('invalid or missing dates do not produce a recommendation',()=>{
    for(const dob of ['','2017-02-30','2017-13-01','not-a-date'])assert.equal(contestGradeRange(dob,'3','2020-09-01'),null);
    assert.equal(contestGradeRange('2017-09-01','3','2020-10-01'),null);
    assert.equal(contestGradeRange('2017-09-01','','2020-09-01').current,null);
});
