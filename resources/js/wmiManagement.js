import {setupWmiScoreImport} from './helpers/wmiScoreImport.js';
import {setupWmiResults} from './helpers/wmiResults.js';
import {setupWmiConfirmationContact} from './helpers/wmiConfirmationContact.js';
import {setupWmiTopScorers} from './helpers/wmiTopScorers.js';
import {setupWmiAwards} from './helpers/wmiAwards.js';
import {setupWmiScoring} from './helpers/wmiScoring.js';
import {setupWmiNavigation} from './helpers/wmiNavigation.js';
import {setupWmiYears} from './helpers/wmiYears.js';
import {setupWmiExamCenters} from './helpers/wmiExamCenters.js';
import {setupWmiSchools} from './helpers/wmiSchools.js';
import {setupWmiRegistrations} from './helpers/wmiRegistrations.js';
import {setupWmiRegistrationEmails} from './helpers/wmiRegistrationEmails.js';
import {setupWmiRegistrationTools} from './helpers/wmiRegistrationTools.js';
import {setupWmiYearPicker} from './helpers/wmiYearPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {setupWmiTimePickers} from './helpers/wmiTimePicker.js';
import {setupWmiOnlineSchedule} from './helpers/wmiOnlineSchedule.js';
import {setupWmiReceiptViewer} from './helpers/wmiReceiptViewer.js';
import Swal from 'sweetalert2';
import {setupWmiCertificateTemplates} from './helpers/wmiCertificateTemplates.js';
import {setupWmiInvigilators} from './helpers/wmiInvigilators.js';
import {setupWmiExamCommittees} from './helpers/wmiExamCommittees.js';
import {setupWmiPolicyDocuments} from './helpers/wmiPolicyDocuments.js';
import {setupWmiAnswerSheets} from './helpers/wmiAnswerSheets.js';

document.querySelectorAll('[data-registration-report="by-register"]').forEach(link=>{
    link.addEventListener('click',async event=>{
        const filter=document.getElementById('wmiRegisteredByFilter');
        if(filter?.value){
            const url=new URL(link.href,window.location.href);
            url.searchParams.set('registered_by',filter.value);link.href=url.href;
            return;
        }
        event.preventDefault();
        await Swal.fire({icon:'warning',title:'Select Registered By',text:'Please select a staff member from the Registered By dropdown before opening Registration List (By Register).',confirmButtonText:'Select Registrar'});
        const trigger=document.getElementById('wmiRegisteredByFilterTrigger')||filter;
        trigger?.scrollIntoView({behavior:'smooth',block:'center'});
        trigger?.focus();
    });
});
const workspace=document.querySelector('[data-wmi-workspace]');
if(workspace)setupWmiNavigation(workspace,window.matchMedia('(min-width: 768px)'));
setupWmiAwards();
setupWmiCertificateTemplates();
setupWmiInvigilators();
setupWmiExamCommittees();
setupWmiPolicyDocuments();
setupWmiAnswerSheets();
setupWmiConfirmationContact();
setupWmiTopScorers();
setupWmiScoring();
setupWmiResults();
setupWmiScoreImport();
setupWmiYears();
setupWmiExamCenters();
setupWmiSchools();
setupWmiRegistrations();
setupWmiRegistrationEmails();
setupWmiRegistrationTools();
setupWmiOnlineSchedule();
setupWmiReceiptViewer();
document.querySelectorAll('.wmi-online-application-filters').forEach(form=>{
    let timer,composing=false;
    const apply=()=>{clearTimeout(timer);form.requestSubmit();};
    form.addEventListener('submit',()=>clearTimeout(timer));
    form.querySelectorAll('select').forEach(select=>{
        setupWmiYearPicker(select,select.id==='application-year'?'WMI Year':(select.id==='application-contact-status'?'Confirmation Contact':'Status'),select.id==='application-year'?'ti-calendar':'ti-filter');
        select.addEventListener('change',apply);
    });
    const search=form.querySelector('#application-search');
    const queue=()=>{clearTimeout(timer);if(!composing)timer=setTimeout(apply,500);};
    search.addEventListener('input',event=>{if(!event.isComposing)queue();});
    search.addEventListener('compositionstart',()=>{composing=true;clearTimeout(timer);});
    search.addEventListener('compositionend',()=>{composing=false;queue();});
    search.addEventListener('search',apply);
});
const scheduleYear=document.querySelector('[data-wmi-schedule-year]');
const scheduleFeedback=document.querySelector('[data-wmi-date-time-feedback="error"]')||document.querySelector('[data-wmi-date-time-feedback="success"]');
if(scheduleFeedback){
    const success=scheduleFeedback.dataset.wmiDateTimeFeedback==='success';
    scheduleFeedback.hidden=true;
    Swal.fire({icon:success?'success':'error',title:success?'Date/time settings saved':'Settings not saved',text:scheduleFeedback.dataset.message,confirmButtonText:'OK'});
}
if(scheduleYear){
    setupWmiYearPicker(scheduleYear,'WMI Year','ti-calendar');
    scheduleYear.addEventListener('change',()=>scheduleYear.form.requestSubmit());
    document.querySelectorAll('[data-wmi-date-time] [data-premium-date-picker]').forEach(picker=>initPremiumDatePicker(picker));
    setupWmiTimePickers(document.querySelector('[data-wmi-date-time]'));
    const scheduleForm=document.querySelector('[data-wmi-date-time]');
    scheduleForm?.addEventListener('submit',()=>{
        const submit=scheduleForm.querySelector('button[type="submit"]');
        if(submit)submit.disabled=true;
        Swal.fire({title:'Saving settings',text:'Please wait while the dates and exam time are saved.',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});
    });
    window.addEventListener('pageshow',event=>{
        if(event.persisted){
            const submit=scheduleForm?.querySelector('button[type="submit"]');
            if(submit)submit.disabled=false;
            Swal.close();
        }
    });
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
