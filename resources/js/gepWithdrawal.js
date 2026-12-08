import {Tooltip} from 'bootstrap';
import Swal from 'sweetalert2';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {dropdownOptionMatches} from './helpers/dropdownSearch.js';
import {createSeatPicker} from './scholarshipSeatPicker.js';

const page=document.querySelector('.gep-withdrawal');
if(page){
    const editModalElement=page.querySelector('#gep-withdrawal-edit-modal');
    if(editModalElement){
        const editModal=bootstrap.Modal.getOrCreateInstance(editModalElement),editForm=editModalElement.querySelector('form');
        const editDate=initPremiumDatePicker(editModalElement.querySelector('[data-premium-date-picker]'));
        const editError=editForm.querySelector('[data-withdrawal-edit-error]');let saveUrl='',saving=false;
        page.querySelectorAll('[data-withdrawal-edit]').forEach(button=>button.addEventListener('click',()=>{
            if(saving)return;saveUrl=button.dataset.withdrawalEdit;editForm.reset();editError.hidden=true;
            editForm.elements.version.value=button.dataset.editVersion;editForm.elements.reason.value=button.dataset.editReason||'';
            editForm.elements.notes.value=button.dataset.editNotes||'';editDate.setValue(button.dataset.editDate||'');
            editForm.querySelector('[data-withdrawal-edit-student]').textContent=button.dataset.editStudent;
            editForm.querySelectorAll('.scholarship-field').forEach(field=>field.classList.toggle('has-value',Boolean(field.querySelector('input:not([type=hidden]),textarea')?.value)));
            editModal.show();
        }));
        editForm.addEventListener('submit',async event=>{
            event.preventDefault();if(saving)return;editDate.sync();if(!editForm.reportValidity())return;
            const save=editForm.querySelector('[type=submit]');saving=true;save.disabled=true;editError.hidden=true;
            try{
                const response=await fetch(saveUrl,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':editForm.querySelector('[name=_token]').value},body:new FormData(editForm)});
                const result=await response.json();if(!response.ok)throw new Error(Object.values(result.errors??{}).flat().join(' ')||result.message||'Unable to update withdrawal details.');
                saving=false;editModal.hide();await Swal.fire({icon:'success',title:'Withdrawal Updated',text:result.message,confirmButtonText:'OK'});location.reload();
            }catch(error){editError.textContent=error.message;editError.hidden=false;}
            finally{saving=false;save.disabled=false;}
        });
        editModalElement.addEventListener('hide.bs.modal',event=>{if(saving)event.preventDefault();});
    }
    page.querySelectorAll('[data-gep-withdrawal-review]').forEach(button=>{
        const tooltip=Tooltip.getOrCreateInstance(button,{title:'Click to review this withdrawal request and approve or reject it.',placement:'top',container:'body',trigger:'hover focus',customClass:'withdrawal-review-tooltip',delay:{show:180,hide:0}});
        button.addEventListener('click',async()=>{
            tooltip.hide();
            const content=document.createElement('div');content.className='promotion-review';
            const student=document.createElement('p');student.textContent=button.dataset.student;
            const reason=document.createElement('p');reason.textContent='Reason: '+button.dataset.reason;
            const note=document.createElement('p');note.textContent='Approval withdraws this enrollment. Rejection keeps the current enrollment unchanged.';
            content.append(student,reason,note);
            const choice=await Swal.fire({title:'Review withdrawal request',html:content,input:'select',inputOptions:{approve:'Approve Withdrawal',reject:'Reject Request'},inputValue:'approve',showCancelButton:true,confirmButtonText:'Continue',cancelButtonText:'Close',icon:'question'});
            if(!choice.isConfirmed)return;
            let rejection='';
            if(choice.value==='reject'){
                const result=await Swal.fire({title:'Reject withdrawal request',input:'textarea',inputLabel:'Rejection reason',inputAttributes:{maxlength:'2000'},inputValidator:value=>!value?.trim()?'Enter a rejection reason.':undefined,showCancelButton:true,confirmButtonText:'Reject Request',cancelButtonText:'Back'});
                if(!result.isConfirmed)return;rejection=result.value;
            }else{
                const confirmed=await Swal.fire({title:'Approve withdrawal?',text:button.dataset.student+' will be marked Withdrawn.',icon:'warning',showCancelButton:true,confirmButtonText:'Approve Withdrawal',cancelButtonText:'Back'});
                if(!confirmed.isConfirmed)return;
            }
            button.disabled=true;
            try{
                const response=await fetch(button.dataset.gepWithdrawalReview,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({action:choice.value,version:button.dataset.version,reason:rejection})});
                const result=await response.json();
                if(!response.ok)throw new Error(Object.values(result.errors||{}).flat().join('\n')||result.message||'Unable to review this request.');
                await Swal.fire({icon:'success',title:choice.value==='approve'?'Withdrawal approved':'Request rejected',text:result.message});location.reload();
            }catch(error){await Swal.fire({icon:'error',title:'GEP Withdrawal',text:error.message});button.disabled=false;}
        });
    });
    const modalElement=page.querySelector('#gep-withdrawal-modal');
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement);
    const scrollArea=modalElement.querySelector('.modal-body');
    const topButton=modalElement.querySelector('[data-withdrawal-top]');
    const syncTopButton=()=>{topButton.hidden=scrollArea.scrollTop<180;};
    scrollArea.addEventListener('scroll',syncTopButton,{passive:true});
    modalElement.addEventListener('shown.bs.modal',syncTopButton);
    modalElement.addEventListener('hidden.bs.modal',()=>{topButton.hidden=true;});
    topButton.addEventListener('click',()=>{
        scrollArea.scrollTo({top:0,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
        const heading=modalElement.querySelector('#transfer-source-title');
        heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true});
    });
    if(modalElement.dataset.open==='true')modal.show();
    const historyFilters=page.querySelector('[data-history-filters]');
    historyFilters.addEventListener('change',event=>{
        if(!event.target.matches('select'))return;
        const chain=['history_term','history_campus','history_level','history_class','history_class_type','history_group','history_student'];
        const parent=chain.indexOf(event.target.name);
        if(parent>=0)chain.slice(parent+1).forEach(name=>{historyFilters.elements[name].value='';});
        historyFilters.requestSubmit();
    });
    page.querySelectorAll('[data-withdrawal-details]').forEach(button=>button.addEventListener('click',()=>{
        const data=JSON.parse(button.dataset.withdrawalDetails),content=document.createElement('div');content.className='promotion-review';
        for(const [key,value] of Object.entries(data)){
            const line=document.createElement('p'),label=document.createElement('strong');label.textContent=key.replaceAll('_',' ')+': ';line.append(label,document.createTextNode(value||'—'));content.append(line);
        }
        Swal.fire({title:'Withdrawal details',html:content,width:650,confirmButtonText:'Close'});
    }));
    page.querySelectorAll('select').forEach(select=>{
        select.dataset.placeholder='';
        const picker=createSeatPicker(select);
        select._transferPicker=picker;
        const field=select.closest('.scholarship-field');
        const search=field.querySelector('.scholarship-select-menu>input');
        search.removeAttribute('placeholder');
        search.id=select.id+'Search';
        const wrapper=document.createElement('div');wrapper.className='transfer-floating-field';
        const label=document.createElement('label');label.htmlFor=search.id;
        const studentPicker=['filter-student_id','history-student'].includes(select.id);
        label.textContent=studentPicker?'Search ID or name':'Search';
        if(studentPicker)search.setAttribute('aria-label','Search student ID, English name or Khmer name');
        search.before(wrapper);wrapper.append(label,search);
        if(select.multiple){
            const menu=field.querySelector('.scholarship-select-menu');
            const footer=document.createElement('div');footer.className='d-flex align-items-center justify-content-between gap-2 pt-2 border-top mt-2';
            const count=document.createElement('small');count.className='text-secondary';count.setAttribute('aria-live','polite');
            const selectAll=document.createElement('button');selectAll.type='button';selectAll.className='btn btn-outline-primary btn-sm';selectAll.textContent='Select all';selectAll.dataset.selectAllStudents='';
            const clear=document.createElement('button');clear.type='button';clear.className='btn btn-outline-secondary btn-sm';clear.textContent='Clear selection';
            const actions=document.createElement('div');actions.className='d-flex gap-2 mb-2';actions.append(selectAll,clear);wrapper.after(actions);
            selectAll.addEventListener('click',()=>{
                const matches=[...select.options].filter(option=>!option.disabled && dropdownOptionMatches(option,search.value));
                const chosen=new Set([...select.selectedOptions,...matches]);
                if(chosen.size>50){count.textContent='More than 50 matches. Narrow your filters or search.';return;}
                matches.forEach(option=>option.selected=true);picker.refresh();select.dispatchEvent(new Event('change',{bubbles:true}));
            });
            clear.addEventListener('click',()=>{[...select.options].forEach(option=>option.selected=false);picker.refresh();select.dispatchEvent(new Event('change',{bubbles:true}));});
            const refreshCount=()=>{
                const total=select.selectedOptions.length;count.textContent=total+' / '+[...select.options].filter(o=>!o.disabled).length+' selected';
                picker.button.textContent=total?total+' students selected':'';
            };
            select.addEventListener('change',refreshCount);
            select._refreshWithdrawalCount=refreshCount;
            picker.button.addEventListener('click',refreshCount);
            footer.append(count);menu.append(footer);refreshCount();
        }
    });
    const withdrawalDate=initPremiumDatePicker(page.querySelector('[data-premium-date-picker]'));
    const floatingFields=[...page.querySelectorAll('.scholarship-field,.transfer-floating-field')];
    const syncFloatingLabels=()=>floatingFields.forEach(field=>{
        const input=[...field.children].find(child=>child.matches('input:not([type=hidden]),select,textarea'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    page.addEventListener('input',syncFloatingLabels,true);
    page.addEventListener('change',syncFloatingLabels,true);
    page.addEventListener('focusin',syncFloatingLabels);
    page.addEventListener('focusout',syncFloatingLabels);
    window.addEventListener('pageshow',syncFloatingLabels);
    syncFloatingLabels();
    const filters=page.querySelector('[data-source-filters]');
    const form=page.querySelector('[data-withdrawal-form]');
    let checks=[...form.querySelectorAll('[name="enrollments[]"]')];
    const selected=()=>checks.filter(check=>!check.disabled);
    const update=()=>{
        const count=selected().length;
        form.querySelectorAll('[data-selection-count]').forEach(el=>el.textContent=count);
        form.querySelector('[data-selected-empty]').hidden=count>0;
    };
    form.addEventListener('click',event=>{
        const button=event.target.closest('[data-remove-student]');if(!button)return;
        const row=button.closest('tr');row.querySelectorAll('input').forEach(input=>input.disabled=true);row.hidden=true;
        const select=document.getElementById('filter-student_id');
        [...select.options].filter(option=>option.value===button.dataset.removeStudent).forEach(option=>option.selected=false);
        select._transferPicker.refresh();select.dispatchEvent(new Event('change',{bubbles:true}));update();
    });update();
    const students=document.getElementById('filter-student_id');
    const review=form.querySelector('[data-review]');
    const selectionStatus=document.createElement('p');selectionStatus.className='small text-secondary px-4';selectionStatus.setAttribute('role','status');
    form.querySelector('.promotion-students').append(selectionStatus);
    let selectionRequest,selectionVersion=0,selectionReady=true;
    const loadStudents=async()=>{
        selectionRequest?.abort();const current=++selectionVersion;
        selectionReady=false;review.disabled=true;
        if(students.selectedOptions.length>50){selectionStatus.textContent='Select at most 50 students.';return;}
        selectionRequest=new AbortController();selectionStatus.textContent='Updating filters and selected students...';filters.setAttribute('aria-busy','true');
        const url=new URL(filters.action);url.search=new URLSearchParams(new FormData(filters)).toString();
        try{
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:selectionRequest.signal});
            if(!response.ok || response.redirected)throw new Error('Unable to update students. Change the selection to retry.');
            const data=await response.json();if(current!==selectionVersion)return;
            for(const [name,options] of Object.entries(data.source_options)){
                const select=filters.elements[name],placeholder=select.options[0]?.textContent||'';
                select._transferPicker.setOptions(options,data.filters[name]||'');
                select.options[0].textContent=placeholder;
                select.disabled=!options.length;select._transferPicker.refresh();
            }
            students.disabled=!data.student_filter_ready;
            students._transferPicker.setOptions(data.student_options,data.selected_ids);students._refreshWithdrawalCount();
            form.elements.source_term.value=data.filters.source_term||'';
            page.querySelector('[data-match-count]').textContent=Number(data.total).toLocaleString();syncFloatingLabels();
            form.querySelector('tbody').innerHTML=data.rows;
            checks=[...form.querySelectorAll('[name="enrollments[]"]')];update();
            history.replaceState(null,'',url);selectionReady=true;review.disabled=!page.querySelector('[data-review]').hasAttribute('data-withdrawal-allowed');
            selectionStatus.textContent=selected().length+' students selected';
        }catch(error){if(error.name!=='AbortError' && current===selectionVersion)selectionStatus.textContent=error.message;}
        finally{if(current===selectionVersion)filters.removeAttribute('aria-busy');}
    };
    filters.addEventListener('submit',event=>{event.preventDefault();loadStudents();});
    filters.addEventListener('change',event=>{
        if(!event.target.matches('select')||event.target.multiple)return;
        const chain=['source_term','campus_id','level_id','class_id','group_id','student_ids[]'];
        const parent=chain.indexOf(event.target.name);if(parent<0)return;
        chain.slice(parent+1).forEach(name=>{
            const child=filters.elements[name];
            if(child.multiple)[...child.options].forEach(option=>option.selected=false);else child.value='';
            child.disabled=true;child._transferPicker.refresh();child._refreshWithdrawalCount?.();
        });
        syncFloatingLabels();loadStudents();
    });
    students.addEventListener('change',loadStudents);
    // Custom searchable selects are hidden; validate them explicitly before opening review.
    form.noValidate=true;
    form.addEventListener('submit',async event=>{
        event.preventDefault();
        if(!selectionReady)return;
        withdrawalDate.sync();
        if(!selected().length){await Swal.fire({target:modalElement,icon:'info',title:'Select students first',text:'Choose students in the Student Name dropdown.'});return;}
        const invalid=[...form.querySelectorAll('[required]')].find(field=>!field.checkValidity());
        if(invalid){await Swal.fire({target:modalElement,icon:'info',title:'Complete withdrawal details',text:`Please select or enter ${invalid.closest('.scholarship-field').querySelector('label').textContent.replace('*','').trim()}.`});(invalid.hidden?document.getElementById(invalid.id+'Toggle'):invalid)?.focus();return;}
        const content=document.createElement('div');content.className='promotion-review';
        const add=(label,value)=>{const line=document.createElement('p');const strong=document.createElement('strong');strong.textContent=label+': ';line.append(strong,document.createTextNode(value));content.append(line);};
        add('Students',String(selected().length));
        form.querySelectorAll('select').forEach(select=>add(select.closest('.scholarship-field').querySelector('label').textContent.replace('*','').trim(),select.selectedOptions[0].textContent));
        add('Withdrawal date',form.querySelector('[data-premium-date-input]').value);
        add('Result','Requests are submitted as Pending. Students remain active until withdrawal is approved.');
        add('Reason',form.elements.reason.value);
        for(const name of ['requested_by','contact_phone','new_school','notes'])if(form.elements[name].value)add(form.elements[name].closest('.scholarship-field').querySelector('label').textContent,form.elements[name].value);
        const list=document.createElement('p');list.textContent=selected().map(check=>check.dataset.studentName).join(', ');content.append(list);
        const result=await Swal.fire({target:modalElement,title:'Review student withdrawal',html:content,icon:'question',showCancelButton:true,confirmButtonText:`Submit ${selected().length} requests`,cancelButtonText:'Back to selection',confirmButtonColor:'#b14b62',width:650});
        if(!result.isConfirmed)return;
        const button=form.querySelector('[data-review]');button.disabled=true;button.textContent='Saving withdrawal…';form.setAttribute('aria-busy','true');
        Swal.fire({target:modalElement,title:'Submitting requests',text:'Saving withdrawal requests for approval. Please wait.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        HTMLFormElement.prototype.submit.call(form);
    });
    if(page.dataset.success)Swal.fire({icon:'success',title:'GEP Withdrawal',text:page.dataset.success,confirmButtonText:'Done'});
    window.addEventListener('pageshow',()=>{const button=form.querySelector('[data-review]');if(form.hasAttribute('aria-busy')){form.removeAttribute('aria-busy');button.disabled=false;button.textContent='Review withdrawal';Swal.close();}});
}
