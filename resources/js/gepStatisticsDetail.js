import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initReportMonthPicker} from './helpers/reportMonthPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';

const form=document.querySelector('[data-gep-statistics-filters]');
initReportMonthPicker(form?.querySelector('input[name="month"]'));
form?.querySelectorAll('[data-premium-date-picker]').forEach(initPremiumDatePicker);
form?.querySelectorAll('select').forEach(select=>{
    select.dataset.placeholder=select.name==='campus_id'?'All campuses':'Select a term';
    createSeatPicker(select);
    const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
    search.setAttribute('aria-label',select.name==='campus_id'?'Search campuses':'Search academic years and terms');
});

let submitting=false;
form?.addEventListener('change',event=>{
    if(event.target.name==='term_assignment_id')form.elements.campus_id.value='';
    if(!submitting&&event.target.matches('select[name],input[name="month"],input[name="report_date"]')&&form.checkValidity()){
        submitting=true;form.requestSubmit();
    }
});
