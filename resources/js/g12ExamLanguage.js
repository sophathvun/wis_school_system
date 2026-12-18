import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {Modal} from 'bootstrap';
import {renderPagination} from './helpers/pagination.js';

const root=document.querySelector('[data-exam-language]');
if(root){
    const form=root.querySelector('#examLanguageFilters'),toggle=root.querySelector('[data-language-toggle]'),mobile=matchMedia('(max-width:767.98px)');
    const combos=[];
    form.querySelectorAll('select').forEach(select=>{
        [...select.options].forEach(option=>option.dataset.en=option.textContent);
        combos.push(setupStaffLocationSelect(form,select,{labelId:select.id+'Label',optionsId:select.id+'Options',locationLabel:select.getAttribute('aria-label')}));
    });
    const expand=show=>{form.hidden=!show;toggle.setAttribute('aria-expanded',String(show));toggle.setAttribute('aria-label',(show?'Collapse':'Expand')+' filters');toggle.querySelector('i').className='ti ti-chevron-'+(show?'up':'down');if(!show)combos.forEach(combo=>combo.close());};
    expand(!mobile.matches);mobile.addEventListener('change',()=>expand(!mobile.matches));toggle.addEventListener('click',()=>expand(form.hidden));
    const order=['academic_year_id','campus_id','class_id','group_id','student_id'];
    form.addEventListener('change',event=>{const index=order.indexOf(event.target.name);if(index>=0)order.slice(index+1).forEach(name=>form.elements[name].value='');form.requestSubmit();});
    const pagination=JSON.parse(root.querySelector('[data-language-pagination]').textContent);
    renderPagination(pagination,'exam-language-pagination','exam-language-per-page',(page,size)=>{
        const url=new URL(form.action);const query=new URLSearchParams(new FormData(form));
        query.set('page',String(page));query.set('per_page',String(size));url.search=query.toString();window.location.assign(url);
    },['all',25,50,75,100]);
    const pageSize=root.querySelector('.premium-pagination-controls select');
    if(pageSize){
        const field=document.createElement('div');field.className='staff-form-field exam-language-page-size';
        const label=document.createElement('span');label.className='form-label visually-hidden';label.textContent='Entries per page';
        pageSize.id='examLanguagePageSize';pageSize.parentElement.replaceWith(field);field.append(label,pageSize);
        setupStaffLocationSelect(form,pageSize,{labelId:'examLanguagePageSizeLabel',optionsId:'examLanguagePageSizeOptions',locationLabel:'Entries per page'});
    }
    const historyModal=root.querySelector('#g12G9HistoryModal'),historyForm=root.querySelector('[data-g9-history-form]'),historyError=root.querySelector('[data-g9-history-error]'),historySave=root.querySelector('[data-g9-history-save]');
    let historyButton=null,historyVersion=0,historySaving=false;
    const provinceSelect=historyForm.elements.province_id;
    const provinceOrder=new Intl.Collator('km');
    [...provinceSelect.options].filter(option=>option.value).sort((a,b)=>provinceOrder.compare(a.textContent,b.textContent)).forEach(option=>provinceSelect.append(option));
    const historyProvince=setupStaffLocationSelect(historyForm,provinceSelect,{labelId:'g12G9ProvinceLabel',optionsId:'g12G9ProvinceOptions',locationLabel:'នៅខេត្ត/ក្រុង'});
    const historySource = historyForm.elements.source;
    const syncHistorySource = () => {
        const otherSchool = historySource.value === 'other_school';
        historyForm.querySelectorAll('[data-g9-other-school]').forEach(field => field.hidden = !otherSchool);
        ['school_name', 'change_reason', 'exam_center', 'province_id', 'exam_date'].forEach(field => historyForm.elements[field].required = otherSchool);
        ['exam_center', 'province_id', 'exam_date', 'room_number', 'seat_number'].forEach(field => historyForm.elements[field].disabled = !otherSchool);
        historyProvince.toggle.disabled = !otherSchool;
    };
    historySource.addEventListener('change', syncHistorySource);
    provinceSelect.addEventListener('invalid', event => { event.preventDefault(); historyProvince.toggle.focus(); });
    const provinceSearch=provinceSelect.parentElement.querySelector('input[type="search"]');
    provinceSearch.placeholder='ស្វែងរកខេត្ត/ក្រុង';provinceSearch.setAttribute('aria-label','ស្វែងរកខេត្ត/ក្រុង');
    root.querySelectorAll('[data-g9-history-edit]').forEach(button=>button.addEventListener('click',()=>{
        historyButton=button;historyError.hidden=true;historyForm.reset();
        root.querySelector('[data-g9-history-student]').textContent=button.dataset.student;
        const details=JSON.parse(button.dataset.history);historyVersion=details.version;
        historySource.querySelector('[value="western"]').disabled = !details.western_passed;
        historySource.value = details.source || (details.automatic ? 'western' : 'other_school');
        ['school_name','change_reason'].forEach(field=>historyForm.elements[field].value=details[field]??'');
        ['exam_center','province_id','exam_date','room_number','seat_number'].forEach(field=>historyForm.elements[field].value=details[field]??'');
        historyProvince.sync();
        syncHistorySource();
        Modal.getOrCreateInstance(historyModal).show();
    }));
    historyModal.addEventListener('hide.bs.modal',event=>{if(historySaving)event.preventDefault();});
    historyForm.addEventListener('submit',async event=>{
        event.preventDefault();if(historySaving||!historyButton||!historyForm.reportValidity())return;
        historySaving=true;historySave.disabled=true;historyError.hidden=true;
        try{
            const payload=Object.fromEntries(new FormData(historyForm));payload.version=historyVersion;
            const response=await fetch(historyButton.dataset.url,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content??''},body:JSON.stringify(payload)});
            if(response.redirected||[401,419].includes(response.status))throw new Error('Your session expired. Refresh the page and sign in again.');
            const data=await response.json();
            if(!response.ok)throw new Error(Object.values(data.errors??{}).flat().join('\n')||data.message||'Unable to save G9 exam details.');
            historySaving=false;Modal.getOrCreateInstance(historyModal).hide();window.location.reload();
        }catch(failure){historyError.textContent=failure.message;historyError.hidden=false;}
        finally{historySaving=false;historySave.disabled=false;}
    });
    const modalElement=root.querySelector('#examLanguageModal'),editor=root.querySelector('[data-language-edit-form]'),reasonField=root.querySelector('[data-language-reason-field]'),error=root.querySelector('[data-language-edit-error]'),save=root.querySelector('[data-language-save]');
    const languageSelect=editor.elements.exam_language;
    const languageCombo=setupStaffLocationSelect(editor,languageSelect,{labelId:'editExamLanguageLabel',optionsId:'editExamLanguageOptions',locationLabel:'Exam language'});
    languageSelect.addEventListener('invalid',event=>{event.preventDefault();languageCombo.toggle.focus();languageCombo.toggle.setAttribute('aria-invalid','true');});
    languageSelect.addEventListener('change',()=>languageCombo.toggle.removeAttribute('aria-invalid'));
    const streamSelect=editor.elements.exam_stream,streamField=root.querySelector('[data-language-stream-field]');
    const streamCombo=setupStaffLocationSelect(editor,streamSelect,{labelId:'editExamStreamLabel',optionsId:'editExamStreamOptions',locationLabel:'Exam stream'});
    streamSelect.addEventListener('invalid',event=>{event.preventDefault();streamCombo.toggle.focus();streamCombo.toggle.setAttribute('aria-invalid','true');});
    streamSelect.addEventListener('change',()=>streamCombo.toggle.removeAttribute('aria-invalid'));
    const phone=editor.elements.phone_number;
    const formatPhone=()=>{
        const raw=phone.value,start=phone.selectionStart;
        const digits=raw.replace(/\D/g,'');
        // Keep international pasted numbers intact until blur; the server also normalizes them.
        if(digits.startsWith('855')||digits.startsWith('00855'))return;
        const formatted=[digits.slice(0,3),digits.slice(3,6),digits.slice(6)].filter(Boolean).join(' ');
        const before=raw.slice(0,start??raw.length).replace(/\D/g,'').length;
        phone.value=formatted;
        if(document.activeElement===phone&&start!==null){let position=0,count=0;while(position<formatted.length&&count<before){if(/\d/.test(formatted[position]))count++;position++;}phone.setSelectionRange(position,position);}
    };
    phone.addEventListener('input',formatPhone);
    phone.addEventListener('blur',()=>{let digits=phone.value.replace(/\D/g,'');if(digits.startsWith('00855'))digits='0'+digits.slice(5);else if(digits.startsWith('855'))digits='0'+digits.slice(3);phone.value=digits;formatPhone();});
    let activeButton=null,saving=false;
    const syncReason=()=>{const required=editor.elements.exam_language.value==='not_exam';reasonField.hidden=!required;editor.elements.reason.required=required;streamField.hidden=required;streamSelect.required=!required;streamSelect.disabled=required;if(required)streamCombo.close();};
    editor.elements.exam_language.addEventListener('change',syncReason);
    root.querySelectorAll('[data-language-edit]').forEach(button=>button.addEventListener('click',()=>{
        activeButton=button;editor.reset();error.hidden=true;
        root.querySelector('[data-language-student]').textContent=button.dataset.student;
        editor.elements.exam_language.value=button.dataset.language;
        streamSelect.value=button.dataset.stream??'';streamCombo.sync();streamCombo.toggle.removeAttribute('aria-invalid');
        languageCombo.sync();languageCombo.toggle.removeAttribute('aria-invalid');
        phone.value=button.dataset.phone??'';formatPhone();
        editor.elements.reason.value=button.dataset.reason;syncReason();
        Modal.getOrCreateInstance(modalElement).show();
    }));
    modalElement.addEventListener('hide.bs.modal',event=>{if(saving)event.preventDefault();});
    editor.addEventListener('submit',async event=>{
        event.preventDefault();if(saving||!activeButton||!editor.reportValidity())return;
        saving=true;save.disabled=true;error.hidden=true;
        try{
            const response=await fetch(activeButton.dataset.url,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content??''},body:JSON.stringify({exam_language:editor.elements.exam_language.value,exam_stream:streamSelect.value,reason:editor.elements.reason.value,phone_number:phone.value,version:Number(activeButton.dataset.version)})});
            if(response.redirected||[401,419].includes(response.status))throw new Error('Your session expired. Refresh the page and sign in again.');
            const data=await response.json();
            if(!response.ok)throw new Error(Object.values(data.errors??{}).flat().join('\n')||data.message||'Unable to save the exam language selection.');
            const selection=data.selection;activeButton.dataset.language=selection.exam_language;activeButton.dataset.reason=selection.reason??'';activeButton.dataset.version=String(selection.version);
            const cell=root.querySelector(`[data-language-selection="${activeButton.dataset.enrollment}"]`),badge=cell.querySelector('.badge'),reason=cell.querySelector('.exam-language-reason');
            badge.textContent={english:'English',khmer:'Khmer',not_exam:'Not Exam'}[selection.exam_language];badge.className='badge bg-'+(selection.exam_language==='not_exam'?'orange':'blue')+'-lt';
            reason.textContent=selection.reason??'';reason.hidden=!selection.reason;
            saving=false;Modal.getOrCreateInstance(modalElement).hide();
            if(form.elements.exam_language.value)form.requestSubmit();
            else window.location.reload();
        }catch(failure){error.textContent=failure.message;error.hidden=false;}
        finally{saving=false;save.disabled=false;}
    });
}
