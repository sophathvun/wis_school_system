import {cambodiaLocalDigits,formatCambodiaPhoneDisplay} from './cambodiaPhone.js';

export const formatGepCambodiaPhone=formatCambodiaPhoneDisplay;

export function gepPhoneValue(value='',dialCode='855') {
    const raw=String(value).trim(),digits=raw.replace(/\D/g,'');
    if(!digits)return '';
    if(raw.startsWith('+'))return `+${digits}`;
    let local=digits;
    if(dialCode==='855'){
        local=cambodiaLocalDigits(value);
    }
    return local?`+${dialCode}${local}`:'';
}
