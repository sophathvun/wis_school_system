import {createSeatPicker} from './scholarshipSeatPicker.js';
import {renderPagination} from './helpers/pagination.js';

const root=document.querySelector('[data-gep-student-list]');
if(root){
    const form=root.querySelector('[data-student-list-filters]');
    const labels=()=>root.querySelectorAll('.scholarship-field').forEach(field=>field.classList.toggle('has-value',Boolean(field.querySelector('select')?.value)));
    root.querySelectorAll('.scholarship-field select').forEach(select=>{
        select.dataset.placeholder='';createSeatPicker(select);
        const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
        if(search){search.removeAttribute('placeholder');const wrap=document.createElement('div'),label=document.createElement('label');wrap.className='transfer-floating-field';search.id=select.id+'-search';label.htmlFor=search.id;label.textContent=select.name==='student_id'?'Search ID or name':'Search';search.before(wrap);wrap.append(label,search);}
    });
    labels();
    form.addEventListener('change',event=>{
        const values=new URLSearchParams(new FormData(form));
        const chain=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','student_id'],index=chain.indexOf(event.target.name);
        if(index>=0)chain.slice(index+1).forEach(key=>values.delete(key));
        const url=new URL(location.href);url.search=values.toString();location.assign(url);
    });
    const pagination=root.querySelector('[data-pagination-for="gep-student-list"]');
    renderPagination(JSON.parse(pagination.textContent),'gep-student-list-pagination','gep-student-list-per-page',(page,size)=>{const url=new URL(location.href);url.searchParams.set('page',page);url.searchParams.set('perPage',size);location.assign(url);},['all',15,25,50,75,100]);
    const nav=root.querySelector('.gep-report-navigation'),toggle=nav.querySelector('button'),phone=matchMedia('(max-width:991.98px)'),key='gepStudentReportsTabsCollapsed';
    try{root.classList.toggle('gep-report-tabs-collapsed',localStorage.getItem(key)==='1');}catch{}
    const sync=()=>{const collapsed=phone.matches?!nav.classList.contains('is-open'):root.classList.contains('gep-report-tabs-collapsed');toggle.setAttribute('aria-expanded',String(!collapsed));toggle.setAttribute('aria-label',collapsed?'Expand report types':'Collapse report types');toggle.querySelector('i').className=collapsed?'ti ti-layout-sidebar-left-expand':'ti ti-layout-sidebar-left-collapse';};
    toggle.addEventListener('click',event=>{event.stopPropagation();if(phone.matches)nav.classList.toggle('is-open');else{root.classList.toggle('gep-report-tabs-collapsed');try{localStorage.setItem(key,root.classList.contains('gep-report-tabs-collapsed')?'1':'0');}catch{}}sync();});
    document.addEventListener('click',event=>{if(phone.matches&&!nav.contains(event.target)){nav.classList.remove('is-open');sync();}});phone.addEventListener('change',sync);sync();
}
