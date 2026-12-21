import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {enhanceSubjectTemporal} from './scholarshipTemporalInputs.js';
import {showError} from './helpers/sweet-alert2.js';

function initializeDiscipline() {
    const root=document.querySelector('[data-student-support]');if(!root)return;
    let sequence=0;
    const floating=control=>{
        if(control.closest('.sd-field'))return control.closest('.sd-field');
        let label=control.closest('label');
        if(!label)label=control.id?root.querySelector(`label[for="${CSS.escape(control.id)}"]`):null;
        if(!label&&control.previousElementSibling?.matches('label'))label=control.previousElementSibling;
        if(!label&&(control.getAttribute('aria-label')||control.placeholder)){
            label=document.createElement('label');label.className='form-label';label.textContent=control.getAttribute('aria-label')||control.placeholder;control.before(label);
        }
        if(!label||control.type==='checkbox')return null;
        const field=document.createElement('div');field.className='sd-field';
        if(label.contains(control)){
            field.classList.toggle('sd-wide',label.classList.contains('support-span'));
            label.before(field);const title=document.createElement('label');title.className='form-label';
            title.textContent=[...label.childNodes].filter(node=>node.nodeType===Node.TEXT_NODE).map(node=>node.textContent).join('').trim();
            field.append(title,control);[...label.children].filter(child=>child!==control).forEach(child=>field.append(child));label.remove();label=title;
        }else{label.before(field);field.append(label,control);label.classList.add('form-label');label.classList.remove('mt-3');}
        control.id||=`supportFloating${++sequence}`;label.htmlFor=control.id;return field;
    };
    // Existing module forms use the same floating-field behaviour as new discipline forms.
    root.querySelectorAll('form input:not([type=hidden]):not([type=file]):not([type=checkbox]):not([type=search]),form input[data-student-query],form textarea,form select').forEach(control=>{
        if(control.closest('.location-combobox,.date-picker,.support-searchable-select,.support-settings-list,.support-search-results')||control.hasAttribute('data-calendar-view')||control.closest('.support-calendar-toolbar'))return;
        floating(control);
    });
    root.querySelectorAll('.support-searchable-select').forEach(field=>field.classList.add('sd-field'));
    const sync=field=>{
        if(!field)return;const select=field.querySelector(':scope > select');
        const input=field.querySelector(':scope > input:not([type=hidden]),:scope > textarea,:scope > .date-picker input:not([type=hidden]),:scope > .sd-datetime input:not([type=hidden])');
        const hasValue=select?(select.multiple?select.selectedOptions.length>0:select.value!==''):Boolean(input?.value);
        field.classList.toggle('has-value',hasValue);field.dataset.sdValue=String(hasValue);
    };
    const combos=new Map(),requiredSelects=[];
    root.querySelectorAll('[data-discipline-select]').forEach(select=>{
        const field=select.closest('.sd-field');field.classList.add('staff-form-field');
        select.dataset.disciplineRequired=String(select.required);select.required=false;requiredSelects.push(select);
        const api=setupStaffLocationSelect(select.closest('form'),select,{labelId:select.id+'-label',optionsId:select.id+'-options',locationLabel:field.querySelector('label').textContent.replace('*','').trim()});
        api.toggle.setAttribute('aria-required',select.dataset.disciplineRequired);
        combos.set(select,api);select.addEventListener('change',()=>sync(field));sync(field);
    });
    root.querySelectorAll('form input[type=date],form input[type=time]').forEach(input=>{
        const initialTemporal=input.value;
        const field=floating(input);input.setAttribute('aria-label',field?.querySelector('label')?.textContent.trim()||input.getAttribute('aria-label')||'Date');
        const temporal=enhanceSubjectTemporal(input,{onChange:()=>sync(field)});if(field)field.querySelector('label').htmlFor=temporal.input.id;
        temporal.element.querySelector('[role=dialog]')?.setAttribute('aria-label','Choose '+input.getAttribute('aria-label'));
        let lastValue=input.value;
        input.addEventListener('change',()=>{const changed=input.value!==lastValue;lastValue=input.value;sync(field);if(changed&&input.closest('[data-support-auto-filter]'))input.form.requestSubmit();});sync(field);
        input.form?.addEventListener('reset',()=>setTimeout(()=>temporal.setValue(initialTemporal),0));
    });
    // Appointment dates remain ISO local datetimes for the existing API.
    root.querySelectorAll('form input[type="datetime-local"]').forEach(input=>{
        const field=floating(input);if(!field)return;
        const title=field.querySelector('label').textContent.trim(),initial=input.value.split('T'),required=input.required;
        const group=document.createElement('div');group.className='sd-datetime';input.before(group);input.type='hidden';input.required=false;group.append(input);
        const date=document.createElement('input'),time=document.createElement('input');date.type='date';time.type='time';date.value=initial[0]||'';time.value=initial[1]||'';date.required=time.required=required;date.setAttribute('aria-label',title+' date');time.setAttribute('aria-label',title+' time');group.append(date,time);
        const changed=()=>{input.value=date.value&&time.value?date.value+'T'+time.value:'';sync(field);};
        const dateUi=enhanceSubjectTemporal(date,{onChange:changed}),timeUi=enhanceSubjectTemporal(time,{onChange:changed});field.querySelector('label').htmlFor=dateUi.input.id;
        input._supportDateTime=value=>{const parts=(value||'').split('T');dateUi.setValue(parts[0]||'');timeUi.setValue(parts[1]||'');changed();};
        input.form?.addEventListener('reset',()=>setTimeout(()=>input._supportDateTime(initial.join('T')),0));
        group.querySelectorAll('input:not([type=hidden])').forEach(control=>control.classList.remove('form-control-sm'));sync(field);
    });
    root.querySelectorAll('.sd-field').forEach(sync);
    root.querySelectorAll('[data-attendee-list]').forEach(list=>new MutationObserver(()=>list.querySelectorAll('input').forEach(input=>sync(floating(input)))).observe(list,{childList:true,subtree:true}));
    root.addEventListener('input',event=>sync(event.target.closest('.sd-field')));root.addEventListener('change',event=>sync(event.target.closest('.sd-field')));
    root.querySelectorAll('form').forEach(form=>form.addEventListener('submit',event=>{
        const missing=requiredSelects.find(select=>select.form===form&&select.dataset.disciplineRequired==='true'&&!select.disabled&&(select.multiple?!select.selectedOptions.length:!select.value));
        if(missing){event.preventDefault();showError('Required field','Please select '+missing.closest('.sd-field').querySelector('label').textContent.replace('*','').trim()+'.');combos.get(missing)?.toggle.focus();}
    }));
    const filterForm=root.querySelector('[data-encounter-form]');
    if(filterForm){
        const category=filterForm.elements.category_id,issues=filterForm.querySelector('[name="specific_ids[]"]'),level=filterForm.elements.level_id,consequence=filterForm.elements.consequence_id;
        const preview=filterForm.querySelector('[data-consequence-preview]');
        const consequencePreview=()=>{const option=consequence.selectedOptions[0];preview.hidden=!consequence.value;if(consequence.value)preview.querySelector('p').textContent=`${option.dataset.description} ${option.dataset.approval==='1'?'Approval required.':'No approval required.'} ${option.dataset.document==='1'?'A supporting document must be attached before application.':'Supporting documents are optional.'}`;};
        const update=(reset=false)=>{
            [...issues.options].forEach(option=>{option.hidden=option.disabled=option.dataset.parent!==category.value;if(option.disabled)option.selected=false;});
            [...consequence.options].forEach(option=>{const levels=JSON.parse(option.dataset.levels||'[]');option.hidden=option.disabled=Boolean(option.value)&&(!level.value||(levels.length&&!levels.includes(Number(level.value))));if(option.disabled)option.selected=false;});
            combos.get(issues)?.sync();combos.get(consequence)?.sync();sync(issues.closest('.sd-field'));sync(consequence.closest('.sd-field'));consequencePreview();
        };
        category.addEventListener('change',()=>update(true));level.addEventListener('change',()=>update(true));consequence.addEventListener('change',consequencePreview);update();
        const conditional=(names,enabled)=>names.forEach(name=>{
            const value=filterForm.elements[name],field=value.closest('.sd-field');field.hidden=!enabled;
            if(value.tagName==='SELECT'){value.disabled=!enabled;value.dataset.disciplineRequired=String(enabled);combos.get(value)?.toggle.setAttribute('aria-required',String(enabled));}
            else{const visible=field.querySelector('input:not([type=hidden]),textarea');if(visible)visible.required=enabled;}
        });
        const contact=()=>conditional(['contacted_on','contacted_by','contact_method','contact_outcome'],filterForm.elements.parent_contacted.value==='1');
        const referral=()=>conditional(['referral_user_id','referral_reason'],Boolean(filterForm.elements.referral_role_id.value));
        filterForm.elements.parent_contacted.addEventListener('change',contact);filterForm.elements.referral_role_id.addEventListener('change',referral);contact();referral();
        filterForm.addEventListener('reset',()=>setTimeout(()=>{contact();referral();},0));
    }
    root.querySelectorAll('[data-discipline-policy]').forEach(policy=>{
        const form=policy.querySelector('[data-policy-form]');let activeKind='category';
        const selectKind=kind=>{activeKind=kind;policy.querySelectorAll('[data-policy-row]').forEach(row=>row.hidden=row.dataset.policyRow!==kind);policy.querySelectorAll('[data-policy-kind]').forEach(button=>{button.classList.toggle('btn-primary',button.dataset.policyKind===kind);button.classList.toggle('btn-outline-secondary',button.dataset.policyKind!==kind);});};
        policy.querySelectorAll('[data-policy-kind]').forEach(button=>button.addEventListener('click',()=>selectKind(button.dataset.policyKind)));
        const refresh=()=>{
            if(!form)return;const issue=form.elements.kind.value==='issue',consequence=form.elements.kind.value==='consequence';
            for(const name of ['level_ids[]','requires_approval','requires_document'])form.elements[name].closest('.sd-field').hidden=!consequence;
            form.elements.parent_id.closest('.sd-field').hidden=!issue;form.elements.parent_id.dataset.disciplineRequired=String(issue);
            form.elements.description.required=consequence&&form.elements.active.value==='1';
            form.querySelectorAll('select').forEach(select=>combos.get(select)?.sync());form.querySelectorAll('.sd-field').forEach(sync);
        };
        policy.querySelectorAll('[data-policy-edit]').forEach(button=>button.addEventListener('click',()=>{
            const option=JSON.parse(button.dataset.option);form.dataset.hydrating='1';form.reset();delete form.dataset.hydrating;form.elements.option_id.value=option.id;form.elements.version.value=option.version;
            for(const name of ['kind','code','name_en','name_kh','description','parent_id','sort_order','active','requires_approval','requires_document'])if(form.elements[name])form.elements[name].value=option[name]??'';
            const levels=JSON.parse(option.level_ids||'[]');[...form.querySelector('[name="level_ids[]"]').options].forEach(value=>value.selected=levels.includes(Number(value.value)));
            form.elements.code.readOnly=true;form.dataset.lockedKind=option.kind;selectKind(option.kind);refresh();form.closest('details').open=true;form.scrollIntoView({behavior:'smooth',block:'center'});form.elements.name_en.focus();
        }));
        form?.elements.kind.addEventListener('change',()=>{if(form.dataset.lockedKind)form.elements.kind.value=form.dataset.lockedKind;refresh();});
        form?.elements.active.addEventListener('change',refresh);
        form?.addEventListener('reset',()=>{if(form.dataset.hydrating)return;delete form.dataset.lockedKind;setTimeout(()=>{form.elements.option_id.value='';form.elements.version.value='';form.elements.code.readOnly=false;form.elements.kind.value=activeKind;refresh();},0);});
        if(form?.elements.option_id.value){form.dataset.lockedKind=form.elements.kind.value;form.elements.code.readOnly=true;selectKind(form.elements.kind.value);}refresh();
    });
    root.querySelectorAll('[data-case-tab]').forEach(button=>button.addEventListener('click',()=>{const url=new URL(location.href);if(button.dataset.caseTab==='overview')url.searchParams.delete('tab');else url.searchParams.set('tab',button.dataset.caseTab);history.replaceState(null,'',url);}));
    const activeTab=new URLSearchParams(location.search).get('tab');if(activeTab)root.querySelector(`[data-case-tab="${CSS.escape(activeTab)}"]`)?.click();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initializeDiscipline,{once:true});else initializeDiscipline();
