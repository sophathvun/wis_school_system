import {createSeatPicker} from './scholarshipSeatPicker.js';
const form=document.querySelector('[data-gep-photo-filters]');
form?.querySelectorAll('select').forEach(select=>{
    select.dataset.placeholder=select.options[0]?.textContent??'';
    createSeatPicker(select);
});
form?.addEventListener('change',event=>{
    const fields=['term_assignment_id','campus_id','level_class','student_id'];
    const index=fields.indexOf(event.target.name);
    if(index<0)return;
    fields.slice(index+1).forEach(name=>form.elements[name].value='');
    form.requestSubmit();
});
