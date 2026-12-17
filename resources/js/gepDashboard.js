import {createSeatPicker} from './scholarshipSeatPicker.js';
import {setupStaffDirectoryPhotoViewer} from './helpers/staffDirectoryPhotoViewer';

setupStaffDirectoryPhotoViewer();
document.querySelectorAll('[data-gep-statistics-graph]').forEach(graph=>{
    const tabs=[...graph.querySelectorAll('[data-gep-statistics-tab]')];
    const activate=tab=>{
        tabs.forEach(button=>{const selected=button===tab;button.setAttribute('aria-selected',String(selected));button.tabIndex=selected?0:-1;});
        graph.querySelectorAll('[data-gep-statistics-panel]').forEach(panel=>{panel.hidden=panel.dataset.gepStatisticsPanel!==tab.dataset.gepStatisticsTab;});
    };
    tabs.forEach((tab,index)=>{
        tab.addEventListener('click',()=>activate(tab));
        tab.addEventListener('keydown',event=>{
            let next;
            if(event.key==='ArrowRight')next=tabs[(index+1)%tabs.length];
            if(event.key==='ArrowLeft')next=tabs[(index+tabs.length-1)%tabs.length];
            if(event.key==='Home')next=tabs[0];
            if(event.key==='End')next=tabs.at(-1);
            if(next){event.preventDefault();activate(next);next.focus();}
        });
    });
});
const form=document.querySelector('[data-gep-dashboard-filters]');
if(form){
    form.querySelectorAll('select').forEach(select=>createSeatPicker(select));
    form.addEventListener('change',event=>{
        if(!event.target.matches('select[name]'))return;
        if(event.target.name==='academic_year_id')form.elements.term_assignment_id.value='';
        form.requestSubmit();
    });
    form.addEventListener('submit',()=>{
        form.setAttribute('aria-busy','true');
    });
    window.addEventListener('pageshow',()=>form.removeAttribute('aria-busy'));
}
