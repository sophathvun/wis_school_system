import Swal from 'sweetalert2';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {dropdownOptionMatches} from './helpers/dropdownSearch.js';
import {createSeatPicker} from './scholarshipSeatPicker.js';

const page=document.querySelector('.gep-promotion');
if(page){
    const modalElement=page.querySelector('#gep-promotion-modal');
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement);
    if(modalElement.dataset.open==='true')modal.show();
    const historyFilters=page.querySelector('[data-history-filters]');
    historyFilters.addEventListener('change',event=>{
        if(!event.target.matches('select'))return;
        const chain=['history_term','history_campus','history_level','history_class','history_group'];
        const parent=chain.indexOf(event.target.name);
        if(parent>=0)chain.slice(parent+1).forEach(name=>{historyFilters.elements[name].value='';});
        historyFilters.requestSubmit();
    });
    let historyTimer;
    historyFilters.elements.history_search.addEventListener('input',()=>{clearTimeout(historyTimer);historyTimer=setTimeout(()=>historyFilters.requestSubmit(),500);});
    page.querySelectorAll('[data-promotion-details]').forEach(button=>button.addEventListener('click',()=>{
        const data=JSON.parse(button.dataset.promotionDetails),content=document.createElement('div');content.className='promotion-review';
        for(const [key,value] of Object.entries(data)){
            const line=document.createElement('p'),label=document.createElement('strong');label.textContent=key.replaceAll('_',' ')+': ';line.append(label,document.createTextNode(value||'—'));content.append(line);
        }
        Swal.fire({title:'Promotion details',html:content,width:650,confirmButtonText:'Close'});
    }));
    page.querySelectorAll('select').forEach(select=>{
        select.dataset.placeholder='';const picker=createSeatPicker(select);select._promotionPicker=picker;
        const field=select.closest('.scholarship-field'),search=field.querySelector('.scholarship-select-menu>input');
        search.removeAttribute('placeholder');search.id=select.id+'Search';
        const wrapper=document.createElement('div');wrapper.className='transfer-floating-field';
        const label=document.createElement('label');label.htmlFor=search.id;label.textContent=select.multiple?'Search ID or name':'Search';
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
                const total=select.selectedOptions.length;
                const available=[...select.options].filter(option=>option.value && !option.disabled).length;
                count.textContent=total+' / '+available+' selected';
                picker.button.textContent=total?total+' students selected':'';
            };
            select.addEventListener('change',refreshCount);
            picker.button.addEventListener('click',refreshCount);select._refreshCount=refreshCount;
            footer.append(count);menu.append(footer);refreshCount();
        }
    });
    const enrollmentDate=initPremiumDatePicker(page.querySelector('[data-premium-date-picker]'));
    const syncFloatingLabels=()=>page.querySelectorAll('.scholarship-field,.transfer-floating-field').forEach(field=>{
        const input=[...field.children].find(child=>child.matches('input:not([type=hidden]),select,textarea'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    for(const event of ['input','change','focusin','focusout'])page.addEventListener(event,syncFloatingLabels,true);
    window.addEventListener('pageshow',syncFloatingLabels);syncFloatingLabels();
    const filters=page.querySelector('[data-source-filters]');
    const form=page.querySelector('[data-promotion-form]');
    let checks=[...form.querySelectorAll('[name="enrollments[]"]')];
    const all=form.querySelector('[data-select-all]');
    const selected=()=>checks.filter(check=>check.checked);
    const update=()=>{
        const count=selected().length;
        form.querySelectorAll('[data-selection-count]').forEach(el=>el.textContent=count);
        all.checked=checks.length>0 && count===checks.length;all.indeterminate=count>0 && count<checks.length;
        checks.forEach(check=>check.closest('tr').classList.toggle('is-selected',check.checked));
    };
    all.addEventListener('change',()=>{checks.filter(check=>!check.disabled).forEach(check=>check.checked=all.checked);update();});
    form.addEventListener('change',event=>{if(event.target.matches('[name="enrollments[]"]'))update();});update();
    const students=document.getElementById('filter-student_id'),review=form.querySelector('[data-review]');
    const studentCard=form.querySelector('.promotion-students');
    studentCard.hidden=students.selectedOptions.length===0 && selected().length===0;
    const status=document.createElement('p');status.className='small text-secondary px-4 mt-2';status.setAttribute('role','status');filters.append(status);
    let selectionRequest,selectionVersion=0,selectionReady=true;
    const destinationTerm=form.elements.term_assignment_id;
    const loadStudents=async()=>{
        studentCard.hidden=students.selectedOptions.length===0;
        selectionRequest?.abort();const current=++selectionVersion;selectionReady=false;review.disabled=true;
        if(students.selectedOptions.length>50){status.textContent='Select at most 50 students.';return;}
        selectionRequest=new AbortController();status.textContent='Updating filters and students...';filters.setAttribute('aria-busy','true');
        const url=new URL(filters.action);url.search=new URLSearchParams(new FormData(filters)).toString();
        if(destinationTerm.value)url.searchParams.set('destination_term',destinationTerm.value);
        try{
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:selectionRequest.signal});
            if(!response.ok || response.redirected)throw new Error('Unable to update students. Change the selection to retry.');
            const data=await response.json();if(current!==selectionVersion)return;
            for(const [name,options] of Object.entries(data.source_options)){
                const select=filters.elements[name];
                const placeholder=select.options[0]?.textContent||'';
                select._promotionPicker.setOptions(options,data.filters[name]||'');
                select.options[0].textContent=placeholder;
                select.disabled=!options.length;select._promotionPicker.refresh();
            }
            const chosenDestination=data.filters.destination_term||'';
            destinationTerm._promotionPicker.setOptions(data.target_terms,chosenDestination);
            destinationTerm.options[0].textContent='Choose destination';
            data.target_terms.forEach((term,index)=>destinationTerm.options[index+1].dataset.state=term.state);
            destinationTerm._promotionPicker.refresh();
            form.elements.source_term.value=data.filters.source_term||'';
            if(data.student_options){
                students.disabled=!data.student_filter_ready;
                students._promotionPicker.setOptions(data.student_options,data.selected_ids||[]);students._refreshCount();syncFloatingLabels();
                studentCard.hidden=students.selectedOptions.length===0;
            }
            form.querySelector('tbody').innerHTML=data.rows;page.querySelector('[data-promotion-pagination]').innerHTML=data.pagination;
            page.querySelector('[data-match-count]').textContent=Number(data.total).toLocaleString();
            checks=[...form.querySelectorAll('[name="enrollments[]"]')];all.disabled=!checks.length || checks.every(check=>check.disabled);update();
            history.replaceState(null,'',url);selectionReady=true;review.disabled=!review.hasAttribute('data-promotion-allowed');status.textContent=students.disabled?'Choose source year / term, campus, level, class and group to find students.':selected().length+' students selected';
        }catch(error){if(error.name!=='AbortError' && current===selectionVersion)status.textContent=error.message;}
        finally{if(current===selectionVersion)filters.removeAttribute('aria-busy');}
    };
    filters.addEventListener('submit',event=>{event.preventDefault();loadStudents();});
    filters.addEventListener('change',event=>{
        if(!event.target.matches('select') || event.target.multiple)return;
        const chain=['source_term','campus_id','level_id','class_id','group_id','student_ids[]'];
        const parent=chain.indexOf(event.target.name);
        if(parent<0)return;
        chain.slice(parent+1).forEach(name=>{
            const child=filters.elements[name];
            if(child.multiple)[...child.options].forEach(option=>option.selected=false);else child.value='';
            child.disabled=true;child._promotionPicker.refresh();child._refreshCount?.();
        });
        if(parent===0){destinationTerm.value='';destinationTerm._promotionPicker.refresh();}
        syncFloatingLabels();loadStudents();
    });
    students.addEventListener('change',loadStudents);
    destinationTerm.addEventListener('change',loadStudents);
    // Custom searchable selects are hidden; validate them explicitly before opening review.
    form.noValidate=true;
    form.addEventListener('submit',async event=>{
        event.preventDefault();
        if(!selectionReady)return;
        enrollmentDate.sync();
        if(!selected().length){await Swal.fire({target:modalElement,icon:'info',title:'Select students first',text:'Tick the students you want to promote.'});return;}
        const invalid=[...form.querySelectorAll('[required]')].find(field=>!field.checkValidity());
        if(invalid){await Swal.fire({target:modalElement,icon:'info',title:'Complete the destination',text:`Please select or enter ${invalid.closest('.scholarship-field').querySelector('label').textContent.replace('*','').trim()}.`});(invalid.hidden?document.getElementById(invalid.id+'Toggle'):invalid)?.focus();return;}
        const content=document.createElement('div');content.className='promotion-review';
        const add=(label,value)=>{const line=document.createElement('p');const strong=document.createElement('strong');strong.textContent=label+': ';line.append(strong,document.createTextNode(value));content.append(line);};
        add('Students',String(selected().length));
        form.querySelectorAll('select').forEach(select=>add(select.closest('.scholarship-field').querySelector('label').textContent.replace('*','').trim(),select.selectedOptions[0].textContent));
        add('Enrollment date',form.querySelector('[data-premium-date-input]').value);
        const active=form.elements.term_assignment_id.selectedOptions[0].dataset.state==='started';
        add('Result',active?'Destination Active · source Active enrollments become Completed.':'Destination Pending · source status stays as saved.');
        const list=document.createElement('p');list.textContent=selected().map(check=>check.dataset.studentName).join(', ');content.append(list);
        const result=await Swal.fire({target:modalElement,title:'Review student promotion',html:content,icon:'question',showCancelButton:true,confirmButtonText:`Promote ${selected().length} students`,cancelButtonText:'Back to selection',confirmButtonColor:'#4169cf',width:650});
        if(!result.isConfirmed)return;
        const button=form.querySelector('[data-review]');button.disabled=true;button.textContent='Saving promotion…';form.setAttribute('aria-busy','true');
        Swal.fire({target:modalElement,title:'Promoting students',text:'Saving enrollments and activity history. Please wait.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        HTMLFormElement.prototype.submit.call(form);
    });
    if(page.dataset.success)Swal.fire({icon:'success',title:'Promotion completed',text:page.dataset.success,confirmButtonText:'Done'});
    window.addEventListener('pageshow',()=>{const button=form.querySelector('[data-review]');if(form.hasAttribute('aria-busy')){form.removeAttribute('aria-busy');button.disabled=false;button.textContent='Review promotion';Swal.close();}});
}
