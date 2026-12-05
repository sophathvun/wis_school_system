import {createSeatPicker} from './scholarshipSeatPicker.js';
import {renderPagination} from './helpers/pagination.js';
import {initReportMonthPicker} from './helpers/reportMonthPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import '../css/components/gep-attendance-list-filters.css';

const root=document.querySelector('[data-gep-student-list]');
if(root){
    const form=root.querySelector('[data-student-list-filters]');
    initReportMonthPicker(form.querySelector('input[name="month"]'));
    const reportDate=form.querySelector('[data-premium-date-picker]');
    if(reportDate)initPremiumDatePicker(reportDate);
    const filterCard=root.querySelector('.gep-student-filter-card');
    const filterToggle=root.querySelector('[data-student-filter-toggle]');
    const mobile=matchMedia('(max-width:600px)');
    const setFiltersExpanded=expanded=>{
        filterCard.dataset.expanded=String(expanded);
        filterToggle.setAttribute('aria-expanded',String(expanded));
        filterToggle.setAttribute('aria-label',expanded?'Collapse filters':'Expand filters');
        filterToggle.querySelector('i').className=expanded?'ti ti-chevron-up':'ti ti-chevron-down';
    };
    setFiltersExpanded(!mobile.matches);
    filterToggle.addEventListener('click',()=>setFiltersExpanded(filterCard.dataset.expanded!=='true'));
    mobile.addEventListener('change',()=>setFiltersExpanded(!mobile.matches));
    const labels=()=>root.querySelectorAll('.scholarship-field').forEach(field=>field.classList.toggle('has-value',Boolean(field.querySelector('select,input[name]')?.value)));
    root.querySelectorAll('.scholarship-field select').forEach(select=>{
        select.dataset.placeholder=select.multiple?(select.name==='level_ids[]'?'All levels':'All classes'):'';createSeatPicker(select);
        const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
        if(search){search.removeAttribute('placeholder');const wrap=document.createElement('div'),label=document.createElement('label');wrap.className='transfer-floating-field';search.id=select.id+'-search';label.htmlFor=search.id;label.textContent=select.name==='student_id'?'Search ID or name':'Search';search.before(wrap);wrap.append(label,search);}
    });
    labels();
    let filterSubmitTimer;
    form.addEventListener('change',event=>{
        // Only committed, valid filter values should refresh the report; the editable date display has no submitted name.
        if(!event.target.name || !form.checkValidity())return;
        clearTimeout(filterSubmitTimer);
        if(event.target.multiple&&[...event.target.selectedOptions].some(option=>option.value==='')){
            [...event.target.options].forEach(option=>option.selected=false);
        }
        const values=new URLSearchParams(new FormData(form));
        const chain=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','student_id'],index=chain.indexOf(event.target.name.replace('_ids[]','_id'));
        if(index>=0)chain.slice(index+1).forEach(key=>{values.delete(key);values.delete(key.replace('_id','_ids[]'));});
        const url=new URL(location.href);url.search=values.toString();filterSubmitTimer=setTimeout(()=>location.assign(url),event.target.multiple?1000:0);
    });
    const pagination=root.querySelector('[data-pagination-for="gep-student-list"]');
    if(pagination)renderPagination(JSON.parse(pagination.textContent),'gep-student-list-pagination','gep-student-list-per-page',(page,size)=>{const url=new URL(location.href);url.searchParams.set('page',page);url.searchParams.set('perPage',size);location.assign(url);},['all',15,25,50,75,100]);
}
