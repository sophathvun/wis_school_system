import test from 'node:test';
import assert from 'node:assert/strict';
import {formatCambodiaPhoneDisplay,normalizeCambodiaPhoneValue} from '../../resources/js/helpers/cambodiaPhone.js';
import {formatGepCambodiaPhone,gepPhoneValue} from '../../resources/js/helpers/gepEnrollmentPhone.js';

test('typing a local 85 number preserves every digit, including the partial 855 prefix',()=>{
    let visible='';
    for(const digit of '85589898'){
        visible=formatCambodiaPhoneDisplay(visible+digit);
    }
    assert.equal(visible,'85 589 898');
    assert.equal(normalizeCambodiaPhoneValue(visible),'+85585589898');
    assert.equal(formatCambodiaPhoneDisplay('855'),'85 5');
    assert.equal(formatCambodiaPhoneDisplay('855123456'),'85 512 3456');
});

test('pasting and reopening local or international numbers does not remove subscriber digits',()=>{
    for(const value of ['85 589 898','085589898','+85585589898','85585589898','0085585589898']){
        assert.equal(formatCambodiaPhoneDisplay(value),'85 589 898');
        assert.equal(normalizeCambodiaPhoneValue(value),'+85585589898');
    }
    assert.equal(formatCambodiaPhoneDisplay('+85512345678'),'12 345 678');
    assert.equal(normalizeCambodiaPhoneValue('012 345 678'),'+85512345678');
    for(const value of ['',' ','0','+855'])assert.equal(normalizeCambodiaPhoneValue(value),'');
});

test('GEP student and family phone fields use the same local-number distinction',()=>{
    assert.equal(formatGepCambodiaPhone('85 589 898'),'85 589 898');
    assert.equal(gepPhoneValue('85 589 898'),'+85585589898');
    assert.equal(gepPhoneValue('85585589898'),'+85585589898');
    assert.equal(gepPhoneValue('+66 812345678','66'),'+66812345678');
});
