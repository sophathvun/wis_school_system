import {showConfirm,showError,showSuccess} from './sweet-alert2.js';
import {setupWmiYearPicker} from './wmiYearPicker.js';
import {setupWmiRegistrationFilters} from './wmiRegistrationFilters.js';
import {setupWmiBirthDate} from './wmiBirthDate.js';
import {setupWmiContestEligibility} from './wmiContestEligibility.js';

export function setupWmiRegistrations() {
    const root=document.querySelector('[data-wmi-registrations]');if(!root)return;
    const element=document.getElementById('wmiRegistrationModal'),form=element.querySelector('form'),modal=bootstrap.Modal.getOrCreateInstance(element);
    const error=form.querySelector('[data-registration-error]'),save=form.querySelector('[data-registration-save]');
    const token=document.querySelector('meta[name="csrf-token"]')?.content;
    const fields=['wmi_year_id','wmi_exam_center_id','student_source','enrollment_id','wmi_school_id','student_name','student_name_kh','date_of_birth','gender','current_grade','grade_contest','campus_study','phone_number','telegram_number','email_address','remark'];
    const birthDate=setupWmiBirthDate(form);
    const pickers=new Map();
    document.querySelectorAll('.wmi-registration-modal [data-registration-picker]').forEach(select=>pickers.set(select,setupWmiYearPicker(select,select.dataset.registrationPicker)));
    const studentSelect=document.getElementById('wmiRegStudent');
    const studentPicker=setupWmiYearPicker(studentSelect,'Student Name','ti-user');
    studentPicker.searchInput.maxLength=100;
    pickers.set(studentSelect,studentPicker);
    const sync=()=>{
        pickers.forEach(picker=>picker.sync());
        document.querySelectorAll('.wmi-registration-modal .wmi-modal-field').forEach(field=>{field.classList.toggle('wmi-has-value',Boolean(field.querySelector('input,select,textarea')?.value));});
    };
    const phone=form.elements.phone_number,telegram=form.elements.telegram_number,samePhone=document.getElementById('wmiRegTelegramSame');
    const syncTelegram=()=>{if(samePhone.checked)telegram.value=phone.value;telegram.readOnly=samePhone.checked;sync();};
    samePhone.addEventListener('change',syncTelegram);
    phone.addEventListener('input',syncTelegram);phone.addEventListener('change',syncTelegram);
    const syncSchoolType=()=>{document.getElementById('wmiRegSchoolType').value=form.elements.wmi_school_id.selectedOptions[0]?.dataset.schoolType||'';sync();};
    form.elements.wmi_school_id.addEventListener('change',syncSchoolType);
    document.querySelectorAll('.wmi-registration-modal').forEach(modal=>{modal.addEventListener('input',sync);modal.addEventListener('change',sync);modal.addEventListener('shown.bs.modal',sync);});
    const request=async(url,method,payload)=>{
        const multipart=payload instanceof FormData;
        const response=await fetch(url,{method,headers:{Accept:'application/json','X-CSRF-TOKEN':token,...(multipart?{}:{'Content-Type':'application/json'})},body:multipart?payload:JSON.stringify(payload)});
        const data=await response.json().catch(()=>({message:'Request failed. Refresh the page and try again.'}));
        if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message);return data;
    };
    const filterYear=setupWmiRegistrationFilters(root);
    let editing=null,busy=false,searchController=null,searchTimer=null,searchVersion=0;
    const studentSearch=studentPicker.searchInput,academicYear=document.getElementById('wmiRegAcademicYear');
    const studentRecords=new Map();
    const lookupCampus=document.getElementById('wmiRegLookupCampus'),lookupGrade=document.getElementById('wmiRegLookupGrade');
    const resetSearch=()=>{
        clearTimeout(searchTimer);searchController?.abort();searchVersion++;studentSearch.value='';studentRecords.clear();
        const placeholder=new Option(academicYear.value?'Select Student':'Select Academic Year first','');placeholder.disabled=true;
        studentSelect.replaceChildren(placeholder);
        studentSelect.disabled=!academicYear.value;studentPicker.sync();studentPicker.refresh();
    };
    const source=()=>form.elements.student_source.value;
    const sourceState=()=>{
        const western=source()==='western';
        form.querySelector('[data-western-fields]').hidden=!western;
        form.querySelectorAll('[data-other-fields]').forEach(field=>{field.hidden=western;});
        form.querySelectorAll('[data-western-only]').forEach(field=>{field.hidden=!western;});
        form.querySelectorAll('[data-snapshot]').forEach(input=>{input.readOnly=western||input.name==='campus_study';});
        form.elements.gender.disabled=western;form.elements.wmi_school_id.disabled=western;form.elements.wmi_school_id.required=!western;
        form.elements.student_name.required=!western;form.elements.current_grade.required=!western;form.elements.gender.required=!western;
        birthDate.sync(western);
        if(!western)form.elements.campus_study.value='Other';syncSchoolType();syncTelegram();sync();
    };
    const examAt=document.getElementById('wmiRegExamAt'),centerSelect=form.elements.wmi_exam_center_id;
    const centerDisplay=document.getElementById('wmiRegCenterDisplay');
    const syncExamCenter=()=>{
        const matches=Array.from(centerSelect.options).filter(option=>option.value&&option.dataset.year===form.elements.wmi_year_id.value&&option.dataset.location===examAt.value);
        for(const option of centerSelect.options)option.disabled=!!option.value&&!matches.includes(option);
        if(matches.length===1)centerSelect.value=matches[0].value;
        else if(!matches.some(option=>option.value===centerSelect.value))centerSelect.value='';
        const multiple=matches.length>1;
        form.querySelector('[data-exam-center-choice]').hidden=!multiple;
        form.querySelector('[data-exam-center-display]').hidden=multiple;
        centerDisplay.value=matches.length===1?matches[0].textContent:'';
        sync();
    };
    const yearChanged=()=>{
        const year=form.elements.wmi_year_id.value;
        const available=Array.from(centerSelect.options).filter(option=>option.value&&option.dataset.year===year);
        const locations=[...new Set(available.map(option=>option.dataset.location).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
        const saved=available.find(option=>option.value===centerSelect.value);
        examAt.replaceChildren(new Option(year?'Select Location':'Select WMI Year first',''),...locations.map(location=>new Option(location,location)));
        examAt.disabled=!year;examAt.value=saved?.dataset.location||'';
        syncExamCenter();
    };
    examAt.addEventListener('change',syncExamCenter);
    form.elements.wmi_year_id.addEventListener('change',()=>{yearChanged();eligibility.reset();eligibility.refresh({notify:true});});
    const registrar=document.getElementById('wmiRegRegistrar');
    const eligibility=setupWmiContestEligibility({form,select:form.elements.grade_contest,birth:form.elements.date_of_birth,current:form.elements.current_grade,
        anchor:()=>form.elements.wmi_year_id.selectedOptions[0]?.dataset.gradeZeroFrom,
        contextMessage:()=>form.elements.wmi_year_id.value?'':'Select a WMI year to load the contest-grade requirements.',
        sync:()=>{const picker=pickers.get(form.elements.grade_contest);picker.sync();picker.refresh();},
        focus:()=>pickers.get(form.elements.grade_contest).trigger.click()});
    const snapshot=(data)=>{
        ['enrollment_id','student_name','student_name_kh','date_of_birth','gender','current_grade','campus_study','phone_number','email_address'].forEach(key=>{form.elements[key].value=data[key]??'';});
        birthDate.sync(true);
        syncTelegram();sync();
        eligibility.reset();eligibility.refresh({notify:true});
    };
    const search=async()=>{
        const q=studentSearch.value.trim();searchController?.abort();const version=++searchVersion;
        if(!academicYear.value){studentPicker.setStatus('Select an academic year to find a Western student.');return;}
        searchController=new AbortController();studentPicker.setStatus('Searching students…');
        try{
            const url=new URL(root.dataset.searchUrl,window.location.origin);url.searchParams.set('q',q);url.searchParams.set('academic_year_id',academicYear.value);
            if(lookupCampus.value)url.searchParams.set('campus_id',lookupCampus.value);
            if(lookupGrade.value){const [gradeId,classId]=lookupGrade.value.split(':');url.searchParams.set('grade_id',gradeId);url.searchParams.set('class_id',classId);}
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:searchController.signal});const data=await response.json();
            if(version!==searchVersion)return;if(!response.ok)throw Error(data.message||'Could not search enrollments.');
            const selectedId=studentSelect.value,selectedOption=studentSelect.selectedOptions[0]?.cloneNode(true);
            const options=data.data.map(record=>{studentRecords.set(String(record.enrollment_id),record);const option=new Option(`${record.student_name} · ${record.student_code||''} · ${record.current_grade} · ${record.campus_study}`,record.enrollment_id);option.dataset.kh=record.student_name_kh||'';return option;});
            if(selectedId&&selectedOption&&!data.data.some(record=>String(record.enrollment_id)===selectedId))options.push(selectedOption);
            const placeholder=new Option('Select Student','');placeholder.disabled=true;
            studentSelect.replaceChildren(placeholder,...options);studentSelect.value=selectedId;
            studentPicker.sync();studentPicker.refresh();
        }catch(problem){if(problem.name!=='AbortError'&&version===searchVersion)studentPicker.setStatus(problem.message);}
    };
    studentSearch.addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(search,300);});
    studentPicker.trigger.addEventListener('click',()=>{if(studentPicker.trigger.getAttribute('aria-expanded')==='true')search();});
    studentSelect.addEventListener('change',()=>{const record=studentRecords.get(studentSelect.value);if(record)snapshot(record);else form.elements.enrollment_id.value='';});
    let classController,classVersion=0;
    const loadClasses=async()=>{
        classController?.abort();const version=++classVersion;
        lookupGrade.replaceChildren(new Option(academicYear.value?'Loading classes…':'Select Academic Year first',''));
        lookupGrade.disabled=true;sync();
        if(!academicYear.value)return;
        classController=new AbortController();
        try{
            const url=new URL(root.dataset.searchUrl,window.location.origin);
            url.searchParams.set('academic_year_id',academicYear.value);url.searchParams.set('options','classes');
            if(lookupCampus.value)url.searchParams.set('campus_id',lookupCampus.value);
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:classController.signal});const data=await response.json();
            if(version!==classVersion)return;
            if(!response.ok)throw Error(data.message||'Could not load classes.');
            lookupGrade.replaceChildren(new Option('All Grades / Classes',''),...data.classes.map(item=>new Option(item.class_name,item.value)));
            lookupGrade.disabled=false;sync();
        }catch(problem){
            if(problem.name!=='AbortError'&&version===classVersion){lookupGrade.replaceChildren(new Option('Could not load classes',''));sync();studentPicker.setStatus(problem.message);}
        }
    };
    lookupGrade.addEventListener('change',()=>{resetSearch();form.elements.enrollment_id.value='';search();});
    [academicYear,lookupCampus].forEach(select=>select.addEventListener('change',async()=>{
        resetSearch();form.elements.enrollment_id.value='';
        await loadClasses();search();
    }));
    form.querySelectorAll('[name="student_source"]').forEach(radio=>radio.addEventListener('change',()=>{
        resetSearch();samePhone.checked=false;['enrollment_id','student_name','student_name_kh','date_of_birth','gender','current_grade','campus_study','phone_number','telegram_number','email_address','wmi_school_id'].forEach(key=>{form.elements[key].value='';});sourceState();
        eligibility.reset();eligibility.refresh();
    }));
    const open=(record=null)=>{
        if(busy)return;form.reset();resetSearch();loadClasses();editing=record?.id||null;error.hidden=true;
        fields.forEach(key=>{if(key!=='student_source')form.elements[key].value=record?.[key]??'';});
        samePhone.checked=Boolean(phone.value&&phone.value===telegram.value);
        form.querySelector(`[name="student_source"][value="${record?.student_source||'western'}"]`).checked=true;
        if(!record){
            const years=Array.from(form.elements.wmi_year_id.options).filter(option=>option.value&&!option.disabled);
            form.elements.wmi_year_id.value=years.find(option=>option.value===filterYear.value)?.value||years[0]?.value||'';
        }
        form.elements.wmi_year_id.disabled=!!record;
        registrar.value=record?(record.registration_channel==='online'?'online':String(record.registrar_campus_id)):(registrar.dataset.defaultCampus||'online');
        if(record?.student_source==='western'&&record.enrollment_id){studentSelect.append(new Option(`${record.student_name} · ${record.student_code||''}`,record.enrollment_id));studentSelect.value=String(record.enrollment_id);}
        yearChanged();sourceState();eligibility.reset();eligibility.refresh({preserve:!!record});sync();element.querySelector('.modal-title').textContent=editing?'Edit WMI Registration':'Register WMI Student';save.querySelector('span').textContent=editing?'Update Registration':'Register Candidate';modal.show();
    };
    root.querySelector('[data-wmi-registration-new]')?.addEventListener('click',()=>open());
    root.querySelectorAll('[data-wmi-registration-edit]').forEach(button=>button.addEventListener('click',()=>open(JSON.parse(button.dataset.registration))));
    root.querySelectorAll('[data-wmi-registration-delete]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy||button.disabled)return;
        const answer=await showConfirm('Delete registration?',`Delete the WMI registration for ${button.dataset.name}? The registration, committee ID, and seating assignment will be removed. Student and enrollment records will be preserved.`,'Delete Registration');
        if(!answer.isConfirmed||busy)return;
        busy=true;button.disabled=true;
        try {const result=await request(`${root.dataset.saveUrl}/${button.dataset.id}`,'DELETE');await showSuccess(result.message);window.location.reload();}
        catch(problem){await showError(problem.message);button.disabled=false;}
        finally {busy=false;}
    }));
    element.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();else resetSearch();});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!form.reportValidity())return;
        if(source()==='western'&&!form.elements.enrollment_id.value){error.textContent='Select a student from Student Enrollments.';error.hidden=false;return;}
        const payload=Object.fromEntries(fields.map(key=>[key,form.elements[key].value||null]));
        payload.registration_channel=registrar.value==='online'?'online':'campus';payload.registrar_campus_id=registrar.value==='online'?null:registrar.value;
        busy=true;save.disabled=true;error.hidden=true;
        try{const result=await request(root.dataset.saveUrl+(editing?`/${editing}`:''),editing?'PUT':'POST',payload);busy=false;modal.hide();await showSuccess(result.message);window.location.reload();}
        catch(problem){error.textContent=problem.message;error.hidden=false;error.scrollIntoView({block:'nearest'});}finally{busy=false;save.disabled=false;}
    });
    sync();
}
