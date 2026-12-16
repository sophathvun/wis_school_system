import {setupWmiNavigation} from './helpers/wmiNavigation.js';
import {setupWmiYears} from './helpers/wmiYears.js';
import {setupWmiExamCenters} from './helpers/wmiExamCenters.js';
import {setupWmiSchools} from './helpers/wmiSchools.js';
import {setupWmiRegistrations} from './helpers/wmiRegistrations.js';
import {setupWmiRegistrationTools} from './helpers/wmiRegistrationTools.js';
import {setupWmiYearPicker} from './helpers/wmiYearPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {setupWmiTimePickers} from './helpers/wmiTimePicker.js';
import {setupWmiOnlineSchedule} from './helpers/wmiOnlineSchedule.js';
const workspace=document.querySelector('[data-wmi-workspace]');
if(workspace)setupWmiNavigation(workspace,window.matchMedia('(min-width: 768px)'));
setupWmiYears();
setupWmiExamCenters();
setupWmiSchools();
setupWmiRegistrations();
setupWmiRegistrationTools();
setupWmiOnlineSchedule();
document.querySelectorAll('.wmi-online-application-filters select').forEach(select=>{
    setupWmiYearPicker(select,select.id==='application-year'?'WMI Year':'Status',select.id==='application-year'?'ti-calendar':'ti-filter');
});
const scheduleYear=document.querySelector('[data-wmi-schedule-year]');
if(scheduleYear){
    setupWmiYearPicker(scheduleYear,'WMI Year','ti-calendar');
    scheduleYear.addEventListener('change',()=>scheduleYear.form.requestSubmit());
    document.querySelectorAll('[data-wmi-date-time] [data-premium-date-picker]').forEach(picker=>initPremiumDatePicker(picker));
    setupWmiTimePickers(document.querySelector('[data-wmi-date-time]'));
}
// Synchronize programmatically filled edit forms as well as typing and resets.
document.querySelectorAll('.wmi-year-modal').forEach(form=>{
    const sync=()=>form.querySelectorAll('.wmi-modal-field').forEach(field=>{
        const control=field.querySelector('input,textarea,select');
        field.classList.toggle('wmi-has-value',Boolean(control?.value?.trim()));
    });
    form.addEventListener('input',sync);
    form.addEventListener('change',sync);
    form.addEventListener('reset',()=>queueMicrotask(sync));
    form.closest('.modal').addEventListener('show.bs.modal',sync);
    sync();
});
