import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initReportMonthPicker} from './helpers/reportMonthPicker.js';

const form=document.querySelector('[data-gep-statistics-filters]');
initReportMonthPicker(form?.querySelector('input[name="month"]'));
form?.querySelectorAll('select').forEach(select=>{
    select.dataset.placeholder=select.name==='campus_id'?'All campuses':'Select a term';
    createSeatPicker(select);
    const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
    search.setAttribute('aria-label',select.name==='campus_id'?'Search campuses':'Search academic years and terms');
});

form?.addEventListener('change',event=>{
    if(event.target.name==='term_assignment_id')form.elements.campus_id.value='';
    if(event.target.matches('select[name],input[name="month"]')&&form.checkValidity())form.requestSubmit();
});
