import {setupWmiRegistrationFilters} from './wmiRegistrationFilters.js';

export function setupWmiResults(){
    const root=document.querySelector('[data-wmi-results]');if(!root)return;
    const filters=root.querySelector('[data-registration-filters]');
    filters.addEventListener('change',event=>{
        const fields=['wmi_year_id','wmi_exam_center_id','grade_contest','campus_study','room_no','seat_no','candidate_id'];
        const index=fields.indexOf(event.target.name);
        if(index>=0)fields.slice(index+1).forEach(name=>filters.elements[name].value='');
    },true);
    setupWmiRegistrationFilters(root);
    root.querySelectorAll('.wmi-filter-field').forEach(field=>field.classList.add('wmi-has-value'));
}
