import Swal from 'sweetalert2';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {dropdownOptionMatches} from './helpers/dropdownSearch.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {renderPagination} from './helpers/pagination.js';

const page=document.querySelector('.gep-graduation');
if(page){
    const modalElement=page.querySelector('#gep-graduation-modal');
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement);
    const cancelElement=page.querySelector('#gep-graduation-cancel-modal');
    const cancelModal=bootstrap.Modal.getOrCreateInstance(cancelElement);
    const source=page.querySelector('[data-graduation-source]');
    const form=page.querySelector('[data-graduation-apply]');
    const studentSelect=source.querySelector('[name="student_ids[]"]');
    const pickers=new Map();
    const syncLabels=()=>page.querySelectorAll('.scholarship-field,.transfer-floating-field').forEach(field=>{
        const input=[...field.children].find(child=>child.matches('input:not([type=hidden]),select,textarea'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    page.querySelectorAll('.scholarship-field select').forEach(select=>{
        select.dataset.placeholder='';const picker=createSeatPicker(select);pickers.set(select,picker);
        const field=select.closest('.scholarship-field'),search=field.querySelector('.scholarship-select-menu>input');
        search.removeAttribute('placeholder');search.id=select.id+'-search';
        const wrapper=document.createElement('div');wrapper.className='transfer-floating-field';
        const label=document.createElement('label');label.htmlFor=search.id;label.textContent=select.name.includes('student')?'Search ID or name':'Search';
        search.before(wrapper);wrapper.append(label,search);
        if(select.multiple){
            const actions=document.createElement('div');actions.className='d-flex gap-2 mb-2';
            const all=document.createElement('button');all.type='button';all.className='btn btn-sm btn-outline-primary';all.textContent='Select all';all.dataset.graduationSelectAll='';
            const clear=document.createElement('button');clear.type='button';clear.className='btn btn-sm btn-outline-secondary';clear.textContent='Clear selection';
            actions.append(all,clear);wrapper.after(actions);
            const count=document.createElement('small');count.className='text-secondary d-block border-top mt-2 pt-2';count.setAttribute('aria-live','polite');field.querySelector('.scholarship-select-menu').append(count);
            const updateCount=()=>{count.textContent=select.selectedOptions.length+' / '+select.options.length+' selected';};
            all.addEventListener('click',()=>{
                const matches=[...select.options].filter(option=>!option.disabled&&dropdownOptionMatches(option,search.value));
                if(new Set([...select.selectedOptions,...matches]).size>50){count.textContent='Select up to 50 students. Narrow the filters or search.';return;}
                matches.forEach(option=>option.selected=true);picker.refresh();select.dispatchEvent(new Event('change',{bubbles:true}));
            });
            clear.addEventListener('click',()=>{[...select.options].forEach(option=>option.selected=false);picker.refresh();select.dispatchEvent(new Event('change',{bubbles:true}));});
            select.addEventListener('change',updateCount);select._refreshGraduationCount=updateCount;updateCount();
        }
    });
    ['input','change','focusin','focusout'].forEach(type=>page.addEventListener(type,syncLabels,true));
    const calendar=initPremiumDatePicker(page.querySelector('[data-premium-date-picker]'));
    if(modalElement.dataset.open==='true')modal.show();
    const historyFilters=page.querySelector('[data-graduation-history-filters]');
    historyFilters.addEventListener('change',event=>{
        if(!event.target.matches('select'))return;
        const chain=['history_term','history_campus_id','history_level_id','history_class_id','history_class_type_id','history_group_id','history_student'];
        const index=chain.indexOf(event.target.name);if(index>=0)chain.slice(index+1).forEach(name=>historyFilters.elements[name].value='');
        historyFilters.requestSubmit();
    });
    const pagination=JSON.parse(page.querySelector('[data-pagination-for="gep-graduation-history"]').textContent);
    renderPagination(pagination,'gep-graduation-history-pagination','gep-graduation-history-per-page',(pageNumber,size)=>{
        const url=new URL(location.href);url.searchParams.set('page',pageNumber);url.searchParams.set('perPage',size);
        for(const key of [...url.searchParams.keys()])if(['source_term','campus_id','level_id','class_id','class_type_id','group_id','student_ids[]','open_graduation'].includes(key))url.searchParams.delete(key);
        location.assign(url);
    },['all',15,25,50,75,100]);
    let selectionReady=true,selectionVersion=0,selectionRequest,submitting=false;
    const status=page.querySelector('[data-graduation-selection-status]');
    const syncSelection=()=>{const count=form.querySelectorAll('[name="enrollments[]"]').length;page.querySelector('[data-graduation-selected-count]').textContent=count;page.querySelector('[data-graduation-review]').hidden=count===0;};
    const loadSelection=async()=>{
        selectionReady=false;selectionRequest?.abort();const version=++selectionVersion;
        if(studentSelect.selectedOptions.length>50){status.textContent='Select up to 50 students.';return;}
        selectionRequest=new AbortController();status.textContent='Updating filters and selected students...';source.setAttribute('aria-busy','true');
        const url=new URL(location.href);url.search=new URLSearchParams(new FormData(source)).toString();
        try{
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:selectionRequest.signal});
            if(!response.ok||response.redirected)throw new Error('Unable to update students. Change the selection to retry.');
            const data=await response.json();if(version!==selectionVersion)return;
            for(const [name,options] of Object.entries(data.source_options)){
                const select=source.elements[name];
                pickers.get(select).setOptions(options,data.filters[name]||'');
                select.disabled=!options.length;pickers.get(select).refresh();
            }
            studentSelect.disabled=!data.student_filter_ready;
            pickers.get(studentSelect).setOptions(data.student_options,data.selected_ids);
            studentSelect._refreshGraduationCount();
            form.elements.source_term.value=data.filters.source_term||'';syncLabels();
            page.querySelector('[data-graduation-selected]').innerHTML=data.rows;syncSelection();history.replaceState(null,'',url);
            selectionReady=true;status.textContent='Selection updated.';
        }catch(error){if(error.name!=='AbortError'&&version===selectionVersion)status.textContent=error.message;}
        finally{if(version===selectionVersion)source.removeAttribute('aria-busy');}
    };
    source.addEventListener('submit',event=>{event.preventDefault();loadSelection();});
    source.addEventListener('change',event=>{
        if(!event.target.matches('select')||event.target===studentSelect)return;
        const chain=['source_term','campus_id','level_id','class_id','class_type_id','group_id','student_ids[]'];
        const index=chain.indexOf(event.target.name);if(index<0)return;
        chain.slice(index+1).forEach(name=>{
            const child=source.elements[name];
            if(child.multiple)[...child.options].forEach(option=>option.selected=false);else child.value='';
            child.disabled=true;pickers.get(child).refresh();child._refreshGraduationCount?.();
        });
        syncLabels();loadSelection();
    });
    studentSelect.addEventListener('change',loadSelection);
    form.addEventListener('click',event=>{
        const button=event.target.closest('[data-remove-graduate]');if(!button)return;
        [...studentSelect.options].filter(option=>option.value===button.dataset.removeGraduate).forEach(option=>option.selected=false);
        pickers.get(studentSelect).refresh();studentSelect.dispatchEvent(new Event('change',{bubbles:true}));
    });
    const loading=(title,target)=>Swal.fire({title,target,text:'Saving the graduation record and its history.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
    const confirmAll=page.querySelector('[data-graduation-confirm-all]');
    if(confirmAll){
        let busy=false;
        confirmAll.addEventListener('submit',async event=>{
            event.preventDefault();if(busy)return;
            const count=Number(confirmAll.dataset.count);
            const result=await Swal.fire({title:`Confirm all ${count} graduations?`,text:'This confirms passing term results for all pending L12 students matching the current filters, across all pages in your permitted campuses. Their enrollments will become Graduated. No certificate numbers will be issued.',icon:'warning',showCancelButton:true,confirmButtonText:`Confirm ${count} Students`,cancelButtonText:'Back to list'});
            if(!result.isConfirmed)return;
            busy=true;confirmAll.querySelector('button').disabled=true;loading('Confirming student graduations');HTMLFormElement.prototype.submit.call(confirmAll);
        });
    }
    form.noValidate=true;
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(submitting||!selectionReady)return;calendar.sync();
        const count=form.querySelectorAll('[name="enrollments[]"]').length;
        if(!count){await Swal.fire({target:modalElement,icon:'info',title:'Select students first',text:'Choose students using the Student Name filter.'});return;}
        if(!form.checkValidity()){await Swal.fire({target:modalElement,icon:'warning',title:'Check graduation details',text:'Enter a valid graduation date and notes within the allowed length.'});return;}
        const confirm=await Swal.fire({target:modalElement,title:'Apply graduation?',text:`Record ${count} student${count===1?'':'s'} as Pending Result. Their enrollments stay unchanged, and no certificate number is issued.`,icon:'question',showCancelButton:true,confirmButtonText:'Apply Graduation'});
        if(!confirm.isConfirmed)return;submitting=true;form.querySelector('button[type=submit]').disabled=true;loading('Recording graduation applications',modalElement);HTMLFormElement.prototype.submit.call(form);
    });
    page.querySelectorAll('[data-graduation-confirm]').forEach(confirmForm=>{
        let busy=false;confirmForm.addEventListener('submit',async event=>{
            event.preventDefault();if(busy)return;
            const confirm=await Swal.fire({title:'Confirm passing term result?',text:confirmForm.dataset.studentName+' will be marked Graduated. No certificate number will be issued.',icon:'question',showCancelButton:true,confirmButtonText:'Confirm Pass'});
            if(!confirm.isConfirmed)return;busy=true;confirmForm.querySelector('button').disabled=true;loading('Confirming graduation');HTMLFormElement.prototype.submit.call(confirmForm);
        });
    });
    const cancelForm=page.querySelector('[data-graduation-cancel-form]');cancelForm.noValidate=true;
    page.querySelectorAll('[data-graduation-cancel]').forEach(button=>button.addEventListener('click',()=>{
        cancelForm.reset();cancelForm.action=button.dataset.graduationCancel;cancelForm.elements.version.value=button.dataset.version;
        cancelForm.querySelector('[data-cancel-student]').textContent=button.dataset.studentName;pickers.get(cancelForm.elements.cancellation_type).refresh();syncLabels();cancelModal.show();
    }));
    let cancelling=false;
    cancelForm.addEventListener('submit',async event=>{
        event.preventDefault();if(cancelling)return;
        if(!cancelForm.checkValidity()||!cancelForm.elements.cancellation_reason.value.trim()){
            await Swal.fire({target:cancelElement,icon:'warning',title:'Enter a cancellation reason',text:'Record why this graduation is being cancelled.'});cancelForm.elements.cancellation_reason.focus();return;
        }
        const confirm=await Swal.fire({target:cancelElement,title:'Cancel this graduation?',text:'The cancellation and its reason will be retained in history.',icon:'warning',showCancelButton:true,confirmButtonText:'Cancel Graduation',cancelButtonText:'Keep Graduation',confirmButtonColor:'#bf5265'});
        if(!confirm.isConfirmed)return;cancelling=true;cancelForm.querySelector('button[type=submit]').disabled=true;loading('Cancelling graduation',cancelElement);HTMLFormElement.prototype.submit.call(cancelForm);
    });
    page.querySelectorAll('[data-graduation-details]').forEach(button=>button.addEventListener('click',()=>{
        const details=JSON.parse(button.dataset.graduationDetails),content=document.createElement('div');content.className='promotion-review';
        for(const [key,value] of Object.entries(details))if(value){const line=document.createElement('p'),label=document.createElement('strong');label.textContent=key.replaceAll('_',' ')+': ';line.append(label,document.createTextNode(value));content.append(line);}
        Swal.fire({title:'Graduation details',html:content,confirmButtonText:'Close'});
    }));
    syncLabels();syncSelection();
    if(page.dataset.success)Swal.fire({icon:'success',title:'GEP Graduation',text:page.dataset.success});
}
