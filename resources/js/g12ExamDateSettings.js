import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';

const root=document.querySelector('[data-g12-exam-date-settings]');
if(root){
    const yearForm=root.querySelector('[data-exam-date-year-form]');
    setupStaffLocationSelect(yearForm,yearForm.elements.academic_year_id,{labelId:'examDateYearLabel',optionsId:'examDateYearOptions',locationLabel:'Academic Year'});
    yearForm.addEventListener('change',()=>yearForm.requestSubmit());
    const picker=initPremiumDatePicker(root.querySelector('[data-premium-date-picker]'));
    root.querySelector('[data-exam-date-save]').addEventListener('submit',()=>picker.sync());
}
