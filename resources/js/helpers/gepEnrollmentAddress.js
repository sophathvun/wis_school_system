import {cleanKhmerLocationName} from './student-profile.js';

// Keep the address wording consistent with WIS Student Enrollment.
export function formatGepEnrollmentAddress(locations={},details={}) {
    const phnomPenh=/phnom\s*penh/i.test(locations.province?.en||'')||/ភ្នំពេញ|រាជធានី/.test(locations.province?.kh||'');
    const cleanEn=(value,prefixes)=>{
        let text=String(value||'').trim();
        for(const prefix of prefixes)text=text.replace(new RegExp(`^${prefix}\\.?\\s*`,'i'),'').trim();
        return text;
    };
    const house=cleanEn(details.house_no_en,['House No','House','No','#']);
    const street=cleanEn(details.street_en,['Street','St']);
    const en=[house?`#${house}`:'',street?`St. ${street}`:''];
    const kh=[details.house_no_kh,details.street_kh];
    const enLabels={village:'Phum',commune:phnomPenh?'SK.':'Khum',district:phnomPenh?'Khan':'Sruk'};
    const khLabels={village:'ភូមិ',commune:phnomPenh?'សង្កាត់':'ឃុំ',district:phnomPenh?'ខណ្ឌ':'ស្រុក',province:phnomPenh?'រាជធានី':'ខេត្ត'};
    for(const type of ['village','commune','district','province','country']){
        const location=locations[type]||{};
        const english=enLabels[type]?cleanEn(location.en,['Phum','Village','Khum','Commune','SK','Sangkat','Sruk','Srok','District','Khan']):String(location.en||'').trim();
        const khmer=khLabels[type]?cleanKhmerLocationName(location.kh,type):String(location.kh||'').trim();
        if(english)en.push(enLabels[type]?`${enLabels[type]} ${english}`:english);
        if(khmer)kh.push(khLabels[type]?`${khLabels[type]}${khmer}`:khmer);
    }
    return {en:en.filter(Boolean).join(', '),kh:kh.filter(Boolean).join(' ')};
}
