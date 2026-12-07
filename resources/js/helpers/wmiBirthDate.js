import {initPremiumDatePicker} from '../premiumDatePicker.js';
import {showError} from './sweet-alert2.js';

export function setupWmiBirthDate(form) {
    const root=form.querySelector('[data-wmi-birth-date]');
    const picker=root.querySelector('[data-premium-date-picker]');
    const input=picker.querySelector('[data-premium-date-input]');
    const value=picker.querySelector('[data-premium-date-value]');
    const toggle=picker.querySelector('[data-premium-date-toggle]');
    const calendar=initPremiumDatePicker(picker);
    let syncing=false;
    value.addEventListener('change',()=>{
        if(syncing||form.elements.student_source.value!=='other'||!value.value||value.value<=root.dataset.ageCutoff)return;
        if(picker.classList.contains('is-open'))toggle.click();
        syncing=true;calendar.setValue('');syncing=false;
        showError('Student must be at least 3 years old','Please select a date of birth for a student aged 3 or older. Students younger than 3 cannot be registered.');
    });
    return {sync(western){
        syncing=true;calendar.setValue(value.value);syncing=false;
        input.readOnly=western;
        // Read-only WIS dates come from the selected enrollment.
        input.disabled=western;toggle.disabled=western;
        root.querySelector('[data-birth-date-hint]').hidden=western;
    }};
}
