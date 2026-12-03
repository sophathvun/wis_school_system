import {createSeatPicker} from './scholarshipSeatPicker.js';
import {renderPagination} from './helpers/pagination.js';

const form=document.querySelector('[data-gep-withdrawal-filters]');
if(form){
    form.querySelectorAll('select').forEach(select=>{
        select.dataset.placeholder=select.options[0]?.textContent??'All';
        createSeatPicker(select);
    });
    form.addEventListener('change',event=>{
        const chain=['term_assignment_id','campus_id','level_id','class_id','group_id'];
        const index=chain.indexOf(event.target.name);
        if(index>=0)chain.slice(index+1).forEach(key=>{form.elements[key].value='';});
        form.requestSubmit();
    });
    const data=document.querySelector('[data-pagination-for="gep-withdrawal-report"]');
    if(data)renderPagination(JSON.parse(data.textContent),'gep-withdrawal-report-pagination','gep-withdrawal-report-per-page',(page,size)=>{
        const url=new URL(location.href);url.searchParams.set('page',page);url.searchParams.set('perPage',size);location.assign(url);
    },[25,50,75,100,'all']);
}
