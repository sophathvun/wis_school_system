/** The visible phone field contains the national number, separate from +855. */
export function cambodiaLocalDigits(value='') {
    const raw=String(value).trim();
    let digits=raw.replace(/\D/g,'');
    const explicitCountry=/^\+/.test(raw)&&digits.startsWith('855');
    const internationalPrefix=digits.startsWith('00855');
    // Legacy saved values may omit '+'. Only a complete international number
    // is unambiguous; local numbers (and typing "855") must retain those digits.
    const legacyCountry=digits.startsWith('855')&&digits.length>=11;
    if(internationalPrefix)digits=digits.slice(5);
    else if(explicitCountry||legacyCountry)digits=digits.slice(3);
    if(digits.startsWith('0'))digits=digits.slice(1);
    return digits;
}

export function formatCambodiaPhoneDisplay(value='') {
    const digits=cambodiaLocalDigits(value).slice(0,9);
    return [digits.slice(0,2),digits.slice(2,5),digits.slice(5)].filter(Boolean).join(' ');
}

export function normalizeCambodiaPhoneValue(value='') {
    const digits=cambodiaLocalDigits(value);
    return digits?`+855${digits}`:'';
}
