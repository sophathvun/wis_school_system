import {setupWmiYearPicker} from './wmiYearPicker.js';
import {initPremiumDatePicker} from '../premiumDatePicker.js';

export function setupWmiRegistrationFilters(root) {
    const filterYear=root.querySelector('[name=wmi_year_id]');
    const syncFilterLabels=()=>root.querySelectorAll('.wmi-filter-field').forEach(field=>{
        field.classList.toggle('wmi-has-value',root.hasAttribute('data-wmi-scoring')||Boolean(field.querySelector('input,select')?.value?.trim()));
    });
    const filters=root.querySelector('[data-registration-filters]');
    const registeredDatePicker=filters.querySelector('[data-premium-date-picker]');
    if(registeredDatePicker)initPremiumDatePicker(registeredDatePicker);
    registeredDatePicker?.querySelector('[data-premium-date-input]').addEventListener('change',event=>{
        if(!event.target.value.trim())filters.requestSubmit();
    });
    filters.addEventListener('input',syncFilterLabels);filters.addEventListener('change',syncFilterLabels);syncFilterLabels();
    root.querySelectorAll('[data-registration-filter]').forEach(select=>{
        setupWmiYearPicker(select,select.dataset.registrationFilter);
        select.addEventListener('change',()=>{
            if(filters.hasAttribute('data-candidate-filters')){
                const resets={wmi_year_id:['wmi_exam_center_id','room_no','seat_no','candidate_id','campus_study'],wmi_exam_center_id:['room_no','seat_no','candidate_id','campus_study'],room_no:['seat_no','candidate_id','campus_study'],seat_no:['candidate_id','campus_study'],campus_study:['candidate_id']};
                (resets[select.name]||[]).forEach(name=>{filters.elements[name].value='';});
            }
            select.form.requestSubmit();
        });
    });
    root.querySelector('[data-registration-date]')?.addEventListener('change',event=>event.target.form.requestSubmit());
    const filterPanel=root.querySelector('[data-wmi-filter-panel]'),filterToggle=filterPanel.querySelector('[data-wmi-filter-toggle]');
    const media=window.matchMedia('(min-width: 768px)');let filtersExpanded=media.matches;
    const applyFilterState=()=>{
        filterPanel.classList.toggle('is-expanded',filtersExpanded);
        filterPanel.querySelector('#wmiDataFilters').hidden=!filtersExpanded;
        filterToggle.setAttribute('aria-expanded',String(filtersExpanded));
        filterToggle.setAttribute('aria-label',filtersExpanded?'Collapse filters':'Expand filters');
        filterToggle.querySelector('i').className=`ti ti-chevron-${filtersExpanded?'up':'down'}`;
    };
    filterToggle.addEventListener('click',()=>{filtersExpanded=!filtersExpanded;applyFilterState();});
    media.addEventListener('change',()=>{filtersExpanded=media.matches;applyFilterState();});applyFilterState();
    let filterTimer;
    root.querySelector('[data-registration-search]')?.addEventListener('input',()=>{clearTimeout(filterTimer);filterTimer=setTimeout(()=>filterYear.form.requestSubmit(),650);});
    return filterYear;
}
