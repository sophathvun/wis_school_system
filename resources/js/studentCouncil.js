import {Modal} from 'bootstrap';
import Swal from 'sweetalert2';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';

const root=document.querySelector('[data-student-council]');
if(root){
    if(root.dataset.success)Swal.fire({toast:true,position:'top-end',icon:'success',title:root.dataset.success,showConfirmButton:false,timer:3000,timerProgressBar:true});
    const button=root.querySelector('[data-council-toggle]');
    const media=window.matchMedia('(max-width: 767.98px)');
    const apply=collapsed=>{
        root.classList.toggle('is-collapsed',collapsed);
        button.setAttribute('aria-expanded',String(!collapsed));
        button.setAttribute('aria-label',`${collapsed?'Expand':'Collapse'} Student Council navigation`);
        const icon=button.querySelector('[data-council-chevron]');icon.className=`ti ti-layout-sidebar-left-${collapsed?'expand':'collapse'}`;
        const nav=root.querySelector('#council-navigation');nav.hidden=media.matches&&collapsed;
    };
    apply(media.matches);
    button.addEventListener('click',()=>apply(!root.classList.contains('is-collapsed')));
    media.addEventListener('change',()=>apply(media.matches));

    const selects=new Map();
    document.querySelectorAll('[data-council-select]').forEach(select=>{
        const required=select.required;select.required=false;
        const api=setupStaffLocationSelect(select.form,select,{labelId:select.id+'-label',optionsId:select.id+'-options',popover:true,locationLabel:select.closest('.staff-form-field').querySelector('label').textContent});
        selects.set(select,api);api.toggle.setAttribute('aria-required',String(required));
        if(required)select.dataset.councilRequired='true';
    });
    root.querySelectorAll('[data-council-photo]').forEach(photo=>{
        const fallback=()=>{photo.hidden=true;photo.nextElementSibling.hidden=false;};photo.addEventListener('error',fallback,{once:true});if(photo.complete&&!photo.naturalWidth)fallback();
    });
    const filters=root.querySelector('[data-council-filters]');
    filters?.addEventListener('change',event=>{
        if(event.target.name==='academic_year_id'){filters.elements.campus_id.value='';filters.elements.leadership_position.value='';filters.elements.student_id.value='';}
        if(event.target.name==='campus_id')filters.elements.student_id.value='';
        filters.requestSubmit();
    });
    document.querySelectorAll('[data-council-delete]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm('Delete this Student Council membership?'))event.preventDefault();}));
    const positionModal=root.querySelector('[data-council-position-modal]');
    if(positionModal){
        const form=positionModal.querySelector('form'),field=name=>form.elements.namedItem(name),active=form.querySelector('input[type=checkbox][name=is_active]');
        const openPosition=(data=null)=>{
            form.reset();const editing=Boolean(data?.url);form.action=data?.url||positionModal.dataset.storeUrl;
            field('_method').value=editing?'PUT':'POST';field('_position_id').value=data?._position_id||data?.url?.split('/').pop()||'';field('version').value=data?.version||'';
            for(const name of ['name_en','name_kh','sort_order'])if(data?.[name]!=null)field(name).value=data[name];
            active.checked=data?['1',1,true].includes(data.is_active):true;
            positionModal.querySelector('h2').textContent=editing?'Edit Position':'Add New Position';Modal.getOrCreateInstance(positionModal).show();
        };
        root.querySelector('[data-council-position-add]')?.addEventListener('click',()=>openPosition());
        root.querySelectorAll('[data-council-position-edit]').forEach(button=>button.addEventListener('click',()=>openPosition(JSON.parse(button.dataset.councilPositionEdit))));
        const old=JSON.parse(positionModal.dataset.old||'null');if(old){const data={...old};if(old._method==='PUT'&&/^\d+$/.test(String(old._position_id)))data.url=positionModal.dataset.storeUrl+'/'+old._position_id;openPosition(data);}
    }
    root.querySelectorAll('[data-council-position-status]').forEach(form=>form.querySelector('input[type=checkbox]').addEventListener('change',event=>{event.target.disabled=true;form.requestSubmit();}));
    root.querySelectorAll('[data-council-position-delete]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm('Delete this leadership position? Existing member records will be kept.'))event.preventDefault();}));
    const modal=root.querySelector('[data-council-member-form]');
    if(modal){
        const form=modal.querySelector('form'),message=form.querySelector('[data-council-search-message]');
        const search=form.querySelector('#member-enrollment').nextElementSibling.querySelector('.location-combobox-search');
        const field=name=>form.elements.namedItem(name);let request,timer,editing=false;
        const dates=new Map([...form.querySelectorAll('[data-council-date]')].map(picker=>[picker.dataset.councilDate,{picker,today:picker.querySelector('[data-premium-date-today]'),api:initPremiumDatePicker(picker)}]));
        const updateServiceRange=()=>{
            const to=dates.get('service_to');to.picker.dataset.premiumDateMin=field('service_from').value;
            const today=new Date(),iso=`${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;
            to.today.disabled=Boolean(field('service_from').value&&field('service_from').value>iso);
            to.picker.dispatchEvent(new Event('premium-date-range-change'));
        };
        const studentDetails=new Map(),card=form.querySelector('[data-council-student-card]'),photo=card.querySelector('[data-council-card-photo]'),fallback=card.querySelector('[data-council-card-fallback]');
        const representation=form.querySelector('[data-council-representation]');
        const renderRepresentation=()=>{
            const student=studentDetails.get(field('enrollment_id').value),position=field('leadership_position').value.trim().replace(/\s+/g,' ').toLowerCase();
            const isRepresentative=position==='campus representative',isMonitor=position==='class monitor';
            representation.hidden=!isRepresentative&&!isMonitor;
            if(isMonitor){representation.textContent=student?.placement?`Class Monitor [${student.placement}]`:'Select a student to confirm their class.';return;}
            representation.textContent=student?.campus_name?`Campus Representative [${student.campus_name}]\nដំណាងសាខា (${student.campus_name_kh||student.campus_name})`:'Select a student to confirm their campus.';
        };
        field('leadership_position').addEventListener('change',renderRepresentation);
        const renderStudent=()=>{
            const student=studentDetails.get(field('enrollment_id').value);card.hidden=!student;
            renderRepresentation();
            photo.hidden=true;photo.removeAttribute('src');fallback.hidden=false;
            if(!student)return;
            for(const [key,value] of Object.entries({id:student.student_id,kh:student.name_kh,en:student.name_en,year:student.academic_year,placement:student.placement}))card.querySelector(`[data-council-card-${key}]`).textContent=value||'Not recorded';
            if(student.photo_url){photo.src=student.photo_url;photo.hidden=false;fallback.hidden=true;}
        };
        photo.addEventListener('error',()=>{photo.hidden=true;fallback.hidden=false;});
        field('enrollment_id').addEventListener('change',renderStudent);
        const sync=select=>selects.get(select)?.sync();
        const available=()=>{
            const ids=JSON.parse(editing?modal.dataset.updateCampuses:modal.dataset.createCampuses).map(String);
            [...field('campus_id').options].forEach(option=>{option.disabled=Boolean(option.value)&&!ids.includes(option.value);});sync(field('campus_id'));
        };
        const load=async()=>{
            clearTimeout(timer);request?.abort();
            const year=field('academic_year_id').value,campus=field('campus_id').value;
            if(!year||!campus){message.textContent='Select an academic year and campus first.';return;}
            request=new AbortController();const signal=request.signal;
            const url=new URL(modal.dataset.studentsUrl,location.origin);url.searchParams.set('academic_year_id',year);url.searchParams.set('campus_id',campus);url.searchParams.set('q',search.value.trim());
            if(field('enrollment_id').value)url.searchParams.set('selected_id',field('enrollment_id').value);
            message.textContent='Searching students…';
            try{
                const response=await fetch(url,{headers:{Accept:'application/json'},signal}),rows=await response.json();if(!response.ok)throw Error(rows.message||'Unable to load students.');if(signal.aborted)return;
                const current=field('enrollment_id').selectedOptions[0],selected=field('enrollment_id').value;
                rows.forEach(row=>studentDetails.set(String(row.id),row));
                field('enrollment_id').replaceChildren(new Option('Select a student',''),...rows.map(row=>new Option(row.label,String(row.id))));
                if(selected&&current&&![...field('enrollment_id').options].some(option=>option.value===selected))field('enrollment_id').append(new Option(current.textContent,selected));
                field('enrollment_id').value=selected;sync(field('enrollment_id'));renderStudent();message.textContent=rows.length?'Search by Student ID, Khmer or English name in the Student Name dropdown.':'No matching students.';
            }catch(error){if(error.name!=='AbortError')message.textContent=error.message;}
        };
        const resetStudent=()=>{request?.abort();clearTimeout(timer);studentDetails.clear();field('enrollment_id').replaceChildren(new Option('Select a student',''));sync(field('enrollment_id'));renderStudent();search.value='';load();};
        for(const name of ['academic_year_id','campus_id'])field(name).addEventListener('change',resetStudent);
        search.addEventListener('input',()=>{request?.abort();clearTimeout(timer);timer=setTimeout(load,350);});
        selects.get(field('enrollment_id')).toggle.addEventListener('click',()=>{if(!field('enrollment_id').nextElementSibling.querySelector('.location-combobox-menu').classList.contains('d-none'))load();});
        const open=(data=null)=>{
            request?.abort();clearTimeout(timer);studentDetails.clear();form.reset();search.value='';editing=Boolean(data?.url);
            form.action=data?.url||modal.dataset.storeUrl;field('_method').value=editing?'PUT':'POST';field('version').value=data?.version||'';
            field('_member_id').value=data?._member_id||data?.url?.split('/').pop()||'';
            modal.querySelector('[data-council-form-title]').textContent=editing?'Edit Council Member':'Add New Member';

            form.querySelector('[data-council-save]').disabled=!editing&&!JSON.parse(modal.dataset.createCampuses).length;
            available();
            field('leadership_position').querySelectorAll('[data-legacy-position]').forEach(option=>option.remove());
            if(data?.leadership_position&&![...field('leadership_position').options].some(option=>option.value===data.leadership_position)){const option=new Option(data.leadership_position,data.leadership_position);option.dataset.legacyPosition='true';field('leadership_position').append(option);}
            for(const name of ['academic_year_id','campus_id','leadership_position','status'])if(data?.[name]!=null)field(name).value=data[name];
            dates.get('service_to').picker.dataset.premiumDateMin='';
            dates.get('service_from').api.setValue(data?.service_from||'');dates.get('service_to').api.setValue(data?.service_to||'');updateServiceRange();
            if(!data){field('academic_year_id').value=filters?.elements.academic_year_id.value||'';const campus=filters?.elements.campus_id.value||'';if([...field('campus_id').options].some(option=>option.value===campus&&!option.disabled))field('campus_id').value=campus;}
            field('enrollment_id').replaceChildren(new Option('Select a student',''));
            if(data?.enrollment_id)field('enrollment_id').append(new Option(data.label||'Previously selected student',String(data.enrollment_id),true,true));
            renderStudent();
            form.querySelectorAll('[data-council-select]').forEach(sync);
            Modal.getOrCreateInstance(modal).show();load();
        };
        root.querySelector('[data-council-add]')?.addEventListener('click',()=>open());
        root.querySelectorAll('[data-council-edit]').forEach(button=>button.addEventListener('click',()=>open(JSON.parse(button.dataset.councilEdit))));
        modal.addEventListener('hidden.bs.modal',()=>{request?.abort();clearTimeout(timer);});
        field('service_from').addEventListener('change',updateServiceRange);
        dates.get('service_from').picker.querySelector('[data-premium-date-input]').addEventListener('input',updateServiceRange);
        form.addEventListener('submit',event=>{
            const missing=[...form.querySelectorAll('[data-council-required]')].find(select=>!select.value);
            if(missing){event.preventDefault();selects.get(missing).toggle.focus();message.textContent='Complete all required selections before saving.';}
        });
        
        const old=JSON.parse(modal.dataset.old||'null');if(old){const data={...old};if(old._method==='PUT'&&/^\d+$/.test(String(old._member_id)))data.url=modal.dataset.storeUrl+'/'+old._member_id;open(data);}
    }
}
