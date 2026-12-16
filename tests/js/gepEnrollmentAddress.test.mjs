import test from 'node:test';
import assert from 'node:assert/strict';
import {formatGepEnrollmentAddress} from '../../resources/js/helpers/gepEnrollmentAddress.js';

test('composes Phnom Penh home addresses using WIS English and Khmer labels',()=>{
    const result=formatGepEnrollmentAddress({
        country:{en:'Cambodia',kh:'កម្ពុជា'},province:{en:'Phnom Penh',kh:'រាជធានីភ្នំពេញ'},
        district:{en:'Khan Chamkar Mon',kh:'ខណ្ឌចំការមន'},commune:{en:'Sangkat Boeng Trabaek',kh:'សង្កាត់បឹងត្របែក'},village:{en:'Village 1',kh:'ភូមិ១'},
    },{house_no_en:'House No. 12',street_en:'Street 10',house_no_kh:'ផ្ទះលេខ១២',street_kh:'ផ្លូវ១០'});
    assert.equal(result.en,'#12, St. 10, Phum 1, SK. Boeng Trabaek, Khan Chamkar Mon, Phnom Penh, Cambodia');
    assert.equal(result.kh,'ផ្ទះលេខ១២ ផ្លូវ១០ ភូមិ១ សង្កាត់បឹងត្របែក ខណ្ឌចំការមន រាជធានីភ្នំពេញ កម្ពុជា');
});

test('uses province labels and refreshes partial addresses after child selections clear',()=>{
    const locations={country:{en:'Cambodia',kh:'កម្ពុជា'},province:{en:'Kandal',kh:'ខេត្តកណ្តាល'},district:{en:'Srok Kandal Stueng',kh:'ស្រុកកណ្តាលស្ទឹង'},commune:{en:'Khum Anlong Romiet',kh:'ឃុំអន្លង់រមៀត'}};
    assert.equal(formatGepEnrollmentAddress(locations).en,'Khum Anlong Romiet, Sruk Kandal Stueng, Kandal, Cambodia');
    assert.equal(formatGepEnrollmentAddress(locations).kh,'ឃុំអន្លង់រមៀត ស្រុកកណ្តាលស្ទឹង ខេត្តកណ្តាល កម្ពុជា');
    delete locations.district;delete locations.commune;
    assert.equal(formatGepEnrollmentAddress(locations).en,'Kandal, Cambodia');
    assert.deepEqual(formatGepEnrollmentAddress(),{en:'',kh:''});
});
