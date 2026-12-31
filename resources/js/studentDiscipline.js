import {renderPagination} from './helpers/pagination.js';
import {setupAppointmentBooking} from './studentAppointmentBooking.js';
import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {enhanceSubjectTemporal} from './scholarshipTemporalInputs.js';
import {setupSettingsFeedback} from './studentSettingsFeedback.js';
import {showError,showSuccess} from './helpers/sweet-alert2.js';
import {Modal,Tooltip} from 'bootstrap';
import {setupReferralIntake} from './studentReferralIntake.js';
import {setupDisciplineRelationships} from './helpers/discipline-relationships.js';

function initializeDiscipline() {
    const root=document.querySelector('[data-student-support]');if(!root)return;
    const reports=root.querySelector('[data-support-reports-layout]');
    if(reports){
        const toggle=reports.querySelector('[data-support-report-toggle]'),nav=reports.querySelector('.support-report-nav');
        const mobile=matchMedia('(max-width:991.98px)'),storageKey='studentSupportReportsTabsCollapsed';
        const tooltips=[...nav.querySelectorAll('.support-report-tab')].map(link=>Tooltip.getOrCreateInstance(link,{container:'body',placement:'right',title:link.getAttribute('aria-label')}));
        const sync=()=>{
            const collapsed=mobile.matches?!nav.classList.contains('is-open'):reports.classList.contains('is-collapsed');
            toggle.setAttribute('aria-expanded',String(!collapsed));toggle.setAttribute('aria-label',collapsed?'Expand report types':'Collapse report types');
            toggle.querySelector('i').className='ti '+(collapsed?'ti-layout-sidebar-left-expand':'ti-layout-sidebar-left-collapse');
            tooltips.forEach(tooltip=>{tooltip.hide();if(collapsed&&!mobile.matches)tooltip.enable();else tooltip.disable();});
        };
        try{reports.classList.toggle('is-collapsed',localStorage.getItem(storageKey)==='1');}catch{/* Use the default layout when storage is unavailable. */}
        toggle.addEventListener('click',()=>{
            if(mobile.matches)nav.classList.toggle('is-open');
            else{reports.classList.toggle('is-collapsed');try{localStorage.setItem(storageKey,reports.classList.contains('is-collapsed')?'1':'0');}catch{/* Keep the current layout usable. */}}
            sync();
        });
        mobile.addEventListener('change',()=>{nav.classList.remove('is-open');sync();});
        document.addEventListener('click',event=>{if(mobile.matches&&!nav.contains(event.target)){nav.classList.remove('is-open');sync();}});
        document.addEventListener('keydown',event=>{if(event.key==='Escape'&&mobile.matches&&nav.classList.contains('is-open')){nav.classList.remove('is-open');sync();toggle.focus();}});
        sync();
    }
    root.querySelectorAll('[data-case-history-toggle]').forEach(button=>button.addEventListener('click',()=>{
        const expanded=button.getAttribute('aria-expanded')==='true';
        document.getElementById(button.getAttribute('aria-controls')).hidden=expanded;
        button.setAttribute('aria-expanded',String(!expanded));
    }));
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
        if(control.closest('.location-combobox,.date-picker,.support-searchable-select,.support-settings-list,.support-search-results,.sr-editor-toolbar')||control.hasAttribute('data-calendar-view')||control.closest('.support-calendar-toolbar'))return;
        floating(control);
    });
    root.querySelectorAll('.support-searchable-select').forEach(field=>field.classList.add('sd-field'));
    // Floating controls replace these legacy icon/unit wrappers.
    root.querySelectorAll('.support-input-icon').forEach(wrapper=>{if(!wrapper.querySelector('input'))wrapper.remove();});
    root.querySelectorAll('.support-number-control').forEach(wrapper=>{
        if(wrapper.querySelector('input'))return;
        const label=wrapper.closest('.support-setting-field')?.querySelector('.sd-field>label'),unit=wrapper.querySelector('span')?.textContent.trim();
        if(label&&unit)label.textContent+=` (${unit})`;wrapper.remove();
    });
    const sync=field=>{
        if(!field)return;
        if(field.hasAttribute('data-premium-student-field')){field.classList.toggle('has-value',Boolean(field.querySelector('[data-student-value]').value));return;}
        const select=field.querySelector(':scope > select');
        const input=field.querySelector(':scope > input:not([type=hidden]),:scope > .input-icon > input:not([type=hidden]),:scope > textarea,:scope > .date-picker input:not([type=hidden]),:scope > .sd-datetime input:not([type=hidden])');
        const hasValue=select?(select.multiple?select.selectedOptions.length>0:select.value!==''):Boolean(input?.value);
        field.classList.toggle('has-value',hasValue);field.dataset.sdValue=String(hasValue);
    };
    const combos=new Map(),requiredSelects=[];
    root.querySelectorAll('[data-discipline-select]').forEach(select=>{
        const field=select.closest('.sd-field');field.classList.add('staff-form-field');
        if(select.name==='specific_ids[]')field.classList.add('sd-specific-issue-picker');
        select.dataset.disciplineRequired=String(select.required);select.required=false;requiredSelects.push(select);
        const api=setupStaffLocationSelect(select.closest('form'),select,{labelId:select.id+'-label',optionsId:select.id+'-options',locationLabel:field.querySelector('label').textContent.replace('*','').trim(),popover:(['parent_id','consequence_ids[]'].includes(select.name)&&Boolean(select.closest('[data-policy-form]')))||(select.name==='guardian_relationship_id'&&Boolean(select.closest('#supportReferralModal')))});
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
    root.querySelectorAll('[data-referral-filters-url]').forEach(modal=>{
        const form=modal.querySelector('form'),names=['academic_year_id','campus_id','grade_id','group_filter'],query=form.querySelector('[data-student-query]'),message=form.querySelector('[data-referral-filter-message]'),submit=form.querySelector('[type=submit],.modal-footer .btn-primary');
        let controller,hydrating=false,loaded=false;
        query.placeholder='Student ID, English or Khmer name';
        const update=async(changed,preset=null)=>{
            controller?.abort();controller=new AbortController();const signal=controller.signal;
            form.dispatchEvent(new Event('referral-filters-changing'));query.disabled=true;submit.disabled=true;
            message.textContent='Loading student filters...';
            names.forEach(name=>{form.elements[name].disabled=true;combos.get(form.elements[name]).toggle.disabled=true;});
            const url=new URL(modal.dataset.referralFiltersUrl,location.origin);url.searchParams.set('program',root.dataset.program);
            names.forEach((name,index)=>{if(changed&&index>names.indexOf(changed))return;const value=form.elements[name].value;if(value)url.searchParams.set(name,value);});
            const initial=preset||JSON.parse(modal.dataset.referralInitial||'{}');
            if((!loaded||preset)&&!changed){if(root.dataset.referralCampus||root.dataset.campus)url.searchParams.set('campus_id',root.dataset.referralCampus||root.dataset.campus);names.forEach(name=>{if(initial[name])url.searchParams.set(name,initial[name]);else if(preset)url.searchParams.delete(name);});}
            try{
                const response=await fetch(url,{headers:{Accept:'application/json'},signal}),data=await response.json();
                if(!response.ok)throw Error(data.message||'Unable to load student filters.');
                if(signal.aborted)return;hydrating=true;
                names.forEach((name,index)=>{
                    const select=form.elements[name],rows=data[['years','campuses','grades','groups'][index]];
                    select.replaceChildren(new Option(index<2?'Select an option':index===2?'All grades':'All groups',''),...rows.map(row=>new Option(row.label,String(row.id))));
                    select.value=String(data.selected[name]??'');select.disabled=rows.length===0;combos.get(select).toggle.disabled=select.disabled;
                    combos.get(select).sync();sync(select.closest('.sd-field'));
                });
                const people=form.querySelector('[data-referral-people]');
                if(people){
                    const previousCampus=people.dataset.campus,previous=[...people.selectedOptions].map(option=>option.value);
                    const chosen=previousCampus===undefined?JSON.parse(people.dataset.initial||'[]'):previousCampus===String(data.selected.campus_id)?previous:previous.filter(value=>value==='homeroom');
                    const homeroom=new Option('Homeroom Teacher','homeroom',false,chosen.includes('homeroom'));homeroom.dataset.person='homeroom';
                    people.replaceChildren(homeroom,...(data.staff||[]).map(person=>{
                        const option=new Option([person.name_kh,person.name_en,person.position].filter(Boolean).join(' | '),String(person.id),false,chosen.includes(String(person.id)));
                        Object.assign(option.dataset,{person:'staff',kh:person.name_kh||'',en:person.name_en||'',position:person.position||'',photo:person.photo_url||''});return option;
                    }));
                    people.dataset.campus=String(data.selected.campus_id);combos.get(people).sync();people.dispatchEvent(new Event('change',{bubbles:true}));
                }
                loaded=true;hydrating=false;
                const ready=Boolean(data.selected.academic_year_id&&data.selected.campus_id);query.disabled=submit.disabled=!ready;
                message.textContent=ready?'Search by Student ID, English name or Khmer name.':'No eligible enrollments are available for this academic year.';
                if(ready&&!changed&&initial.enrollment_id){form.elements.enrollment_id.value=initial.enrollment_id;form.dispatchEvent(new CustomEvent('student-referral-selected',{detail:{enrollment_id:initial.enrollment_id}}));}
            }catch(error){if(error.name!=='AbortError'){message.textContent=error.message;names.forEach(name=>{form.elements[name].disabled=false;combos.get(form.elements[name]).toggle.disabled=false;});}}
        };
        names.forEach(name=>form.elements[name].addEventListener('change',()=>{if(!hydrating)update(name);}));
        modal.addEventListener('show.bs.modal',()=>{if(!loaded)update();});
        root.querySelectorAll('[data-case-referral]').forEach(button=>button.addEventListener('click',()=>{
            const preset=JSON.parse(button.dataset.caseReferral);
            // Start loading first so the modal's standard opening handler does not duplicate it.
            loaded=true;update(null,preset);Modal.getOrCreateInstance(modal).show();
        }));
        if(modal.hasAttribute('data-referral-reopen'))setTimeout(()=>Modal.getOrCreateInstance(modal).show(),0);
    });
    setupReferralIntake(root,combos,sync);
    root.querySelectorAll('[data-attendee-list]').forEach(list=>new MutationObserver(()=>list.querySelectorAll('input').forEach(input=>sync(floating(input)))).observe(list,{childList:true,subtree:true}));
    root.addEventListener('input',event=>sync(event.target.closest('.sd-field')));root.addEventListener('change',event=>sync(event.target.closest('.sd-field')));
    root.querySelectorAll('form').forEach(form=>form.addEventListener('submit',event=>{
        const missing=requiredSelects.find(select=>select.form===form&&select.dataset.disciplineRequired==='true'&&!select.disabled&&(select.multiple?!select.selectedOptions.length:!select.value));
        if(missing){event.preventDefault();showError('Required field','Please select '+missing.closest('.sd-field').querySelector('label').textContent.replace('*','').trim()+'.');combos.get(missing)?.toggle.focus();}
    }));
    setupAppointmentBooking(root.querySelector('#supportAppointmentModal'));
    const filterForm=root.querySelector('[data-encounter-form]');
    if(filterForm){
        const category=filterForm.elements.category_id,issues=filterForm.querySelector('[name="specific_ids[]"]'),level=filterForm.elements.level_id,consequence=filterForm.elements.consequence_id;
        const preview=filterForm.querySelector('[data-consequence-preview]');
        const consequencePreview=()=>{const option=consequence.selectedOptions[0];preview.hidden=!consequence.value;if(consequence.value)preview.querySelector('p').textContent=`${option.dataset.description} ${option.dataset.approval==='1'?'Approval required.':'No approval required.'} ${option.dataset.document==='1'?'A supporting document must be attached before application.':'Supporting documents are optional.'}`;};
        const update=(reset=false)=>{
            [...issues.options].forEach(option=>{option.hidden=option.disabled=option.dataset.parent!==category.value;if(option.disabled)option.selected=false;});
            [...consequence.options].forEach(option=>{const levels=JSON.parse(option.dataset.levels||'[]'),assigned=JSON.parse(level.selectedOptions[0]?.dataset.consequences||'null');option.hidden=option.disabled=Boolean(option.value)&&(!level.value||(assigned!==null?!assigned.includes(Number(option.value)):(levels.length&&!levels.includes(Number(level.value)))));if(option.disabled)option.selected=false;});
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
        const modal=policy.querySelector('[data-policy-modal]');let opener;
        const labels={category:'issue category',issue:'specific issue',level:'disciplinary level',consequence:'consequence',role:'involved / referral role'};
        const openEditor=(editing,button)=>{
            if(!modal)return;opener=button;modal.dataset.policyKind=form.elements.kind.value;
            modal.querySelector('[data-policy-modal-title]').textContent=(editing?'Edit ':'Add new ')+(labels[form.elements.kind.value]||'option');
            modal.querySelector('[data-policy-submit]').textContent=editing?'Save changes':'Add new';
            Modal.getOrCreateInstance(modal).show();
        };
        modal?.addEventListener('shown.bs.modal',()=>form.elements.name_en.focus());
        modal?.addEventListener('hidden.bs.modal',()=>opener?.focus());
        const kindButtons=root.querySelectorAll('[data-policy-kind]');
        const paginatedKinds=['category','issue'];
        const paginatePolicy=(kind,page=1)=>{
            const rows=[...policy.querySelectorAll(`[data-policy-row="${kind}"]`)];
            const perPage=Number(policy.querySelector(`#discipline-${kind}-page-size`).value)||25;
            const total=rows.length,lastPage=Math.max(1,Math.ceil(total/perPage));
            page=Math.max(1,Math.min(lastPage,Number(page)||1));
            rows.forEach((row,index)=>row.hidden=index<(page-1)*perPage||index>=page*perPage);
            renderPagination({current_page:page,last_page:lastPage,total,from:total?(page-1)*perPage+1:0,to:Math.min(page*perPage,total)},`discipline-${kind}-pagination`,`discipline-${kind}-page-size`,nextPage=>paginatePolicy(kind,nextPage));
        };
        paginatePolicy('category');
        const selectKind=kind=>{
            policy.classList.toggle('sd-policy-category',kind==='category');
            policy.querySelectorAll('[data-policy-export-kind]').forEach(actions=>actions.hidden=actions.dataset.policyExportKind!==kind);
            policy.classList.toggle('sd-policy-issue',kind==='issue');
            policy.classList.toggle('sd-policy-level',kind==='level');
            policy.classList.toggle('sd-policy-consequence',kind==='consequence');
            policy.querySelector('[data-policy-code-heading]').textContent=['category','issue','level','consequence'].includes(kind)?'Order':'Code';
            activeKind=kind;policy.querySelectorAll('[data-policy-row]').forEach(row=>row.hidden=row.dataset.policyRow!==kind);
            policy.querySelectorAll('[data-policy-number-column]').forEach(cell=>cell.hidden=!['category','issue','level','consequence'].includes(kind));
            policy.querySelectorAll('[data-policy-issue-column]').forEach(cell=>cell.hidden=kind!=='issue');
            policy.querySelectorAll('[data-policy-consequence-column]').forEach(cell=>cell.hidden=kind!=='consequence');
            policy.querySelectorAll('[data-policy-level-column]').forEach(cell=>cell.hidden=kind!=='level');
            policy.querySelectorAll('[data-policy-category-column]').forEach(cell=>cell.hidden=kind!=='category');
            policy.querySelectorAll('[data-policy-other-column]').forEach(cell=>cell.hidden=['category','issue','level','consequence'].includes(kind));
            paginatedKinds.forEach(type=>policy.querySelector(`#discipline-${type}-pagination`).hidden=kind!==type);
            if(paginatedKinds.includes(kind))paginatePolicy(kind);
            const columnLabels=[...policy.querySelectorAll('thead th')].filter(cell=>!cell.hidden).map(cell=>cell.textContent.trim());
            policy.querySelectorAll(`[data-policy-row="${kind}"]`).forEach(row=>[...row.cells].forEach((cell,index)=>cell.dataset.columnLabel=columnLabels[index]));
            const button=[...kindButtons].find(button=>button.dataset.policyKind===kind);
            if(button)policy.querySelector('[data-policy-heading]').textContent=button.getAttribute('aria-label');
        };
        kindButtons.forEach(button=>button.addEventListener('click',()=>{
            selectKind(button.dataset.policyKind);
            if(form&&form.elements.kind.value!==activeKind){form.reset();form.elements.kind.value=activeKind;refresh();}
        }));
        const refresh=()=>{
            if(!form)return;const issue=form.elements.kind.value==='issue',consequence=form.elements.kind.value==='consequence';
            form.querySelector('[data-policy-khmer-description]').hidden=!(issue||consequence);form.elements.description_kh.disabled=!(issue||consequence);
            form.elements.description.closest('.sd-field').querySelector('label').textContent=issue||consequence?'Description (English)':'Description / school policy';
            const category=['category','issue','level','consequence'].includes(form.elements.kind.value);
            form.elements.code.closest('.sd-field').hidden=category;
            form.elements.code.required=!category;
            for(const name of ['requires_approval','requires_document'])form.elements[name].closest('.sd-field').hidden=!consequence;
            form.elements['level_ids[]'].closest('.sd-field').hidden=true;form.elements['level_ids[]'].disabled=true;
            form.elements.parent_id.closest('.sd-field').hidden=!issue;form.elements.parent_id.dataset.disciplineRequired=String(issue);
            const consequencePicker=form.querySelector('[name="consequence_ids[]"]');
            consequencePicker.closest('.sd-field').hidden=form.elements.kind.value!=='level';consequencePicker.disabled=form.elements.kind.value!=='level';
            form.querySelector('[data-policy-hint]').textContent=form.elements.kind.value==='level'?'Select the consequences available for this level. A consequence can be shared by multiple levels.':form.elements.kind.value==='consequence'?'Assign this consequence to levels in Disciplinary Levels.':'Existing codes cannot be renamed or deleted.';
            form.elements.description.required=false;
            const status=form.querySelector('[data-policy-form-status]'),active=form.elements.active.value==='1';
            status.classList.toggle('is-active',active);status.setAttribute('aria-pressed',String(active));status.querySelector('.status-toggle-label').textContent=active?'ON':'OFF';
            form.querySelectorAll('select').forEach(select=>combos.get(select)?.sync());form.querySelectorAll('.sd-field').forEach(sync);
        };
        form?.querySelector('[data-policy-form-status]').addEventListener('click',()=>{
            form.elements.active.value=form.elements.active.value==='1'?'0':'1';refresh();
        });
        policy.querySelectorAll('[data-policy-status]').forEach(button=>button.addEventListener('click',async()=>{
            if(button.disabled)return;button.disabled=true;button.setAttribute('aria-busy','true');
            try{
                const response=await fetch(policy.dataset.policyStatusUrl,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||''},body:JSON.stringify({program:policy.dataset.policyProgram,campus_id:policy.dataset.policyCampus,option_id:button.dataset.optionId,version:button.dataset.version,active:button.dataset.status==='1'?0:1})});
                const result=await response.json();
                if(!response.ok||result.status!=='success')throw new Error(result.message||'Unable to update status.');
                const active=Boolean(result.active);button.dataset.status=active?'1':'0';button.dataset.version=String(result.version);button.classList.toggle('is-active',active);button.setAttribute('aria-pressed',String(active));button.setAttribute('aria-label',`Set ${button.dataset.optionName} status ${active?'inactive':'active'}`);button.querySelector('.status-toggle-label').textContent=active?'ON':'OFF';
                const edit=button.closest('tr').querySelector('[data-policy-edit]');
                if(edit){const option=JSON.parse(edit.dataset.option);option.active=active?1:0;option.version=result.version;edit.dataset.option=JSON.stringify(option);}
                showSuccess('Status updated',`${button.dataset.optionName} is now ${active?'active':'inactive'}.`);
            }catch(error){showError('Status update failed',error.message||'Unable to update status.');}
            finally{button.disabled=false;button.removeAttribute('aria-busy');}
        }));
        policy.querySelectorAll('[data-policy-edit]').forEach(button=>button.addEventListener('click',()=>{
            const option=JSON.parse(button.dataset.option);form.dataset.hydrating='1';form.reset();delete form.dataset.hydrating;form.elements.option_id.value=option.id;form.elements.version.value=option.version;
            for(const name of ['kind','code','name_en','name_kh','description','description_kh','parent_id','sort_order','active','requires_approval','requires_document'])if(form.elements[name])form.elements[name].value=option[name]??'';
            const consequences=JSON.parse(option.consequence_ids||'[]');[...form.querySelector('[name="consequence_ids[]"]').options].forEach(value=>value.selected=consequences.includes(Number(value.value)));
            const levels=JSON.parse(option.level_ids||'[]');[...form.querySelector('[name="level_ids[]"]').options].forEach(value=>value.selected=levels.includes(Number(value.value)));
            form.elements.code.readOnly=true;form.dataset.lockedKind=option.kind;selectKind(option.kind);refresh();openEditor(true,button);
        }));
        policy.querySelector('[data-policy-add]')?.addEventListener('click',event=>{
            form.dataset.hydrating='1';form.reset();delete form.dataset.hydrating;delete form.dataset.lockedKind;
            for(const name of ['option_id','version','code','name_en','name_kh','description','description_kh','parent_id'])form.elements[name].value='';
            form.elements.kind.value=activeKind;form.elements.sort_order.value='1';form.elements.active.value='1';form.elements.requires_approval.value='0';form.elements.requires_document.value='0';form.elements.code.readOnly=false;
            [...form.querySelector('[name="level_ids[]"]').options,...form.querySelector('[name="consequence_ids[]"]').options].forEach(option=>option.selected=false);
            refresh();openEditor(false,event.currentTarget);
        });
        form?.elements.kind.addEventListener('change',()=>{if(form.dataset.lockedKind)form.elements.kind.value=form.dataset.lockedKind;[...kindButtons].find(button=>button.dataset.policyKind===form.elements.kind.value)?.click();refresh();});
        form?.elements.active.addEventListener('change',refresh);
        form?.addEventListener('reset',()=>{if(form.dataset.hydrating)return;delete form.dataset.lockedKind;setTimeout(()=>{form.elements.option_id.value='';form.elements.version.value='';form.elements.code.readOnly=false;form.elements.kind.value=activeKind;refresh();},0);});
        if(form?.elements.option_id.value){form.dataset.lockedKind=form.elements.kind.value;form.elements.code.readOnly=true;selectKind(form.elements.kind.value);}refresh();
        if(modal?.hasAttribute('data-policy-reopen'))setTimeout(()=>openEditor(Boolean(form.elements.option_id.value),policy.querySelector('[data-policy-add]')),0);
    });
    const settings=root.querySelector('[data-settings-layout]');
    if(settings){
        setupDisciplineRelationships(settings);
        setupSettingsFeedback(settings);
        const tabs=[...settings.querySelectorAll('[data-settings-tab]')],panels=[...settings.querySelectorAll('[data-settings-panel]')];
        const activate=tab=>{
            tabs.forEach(button=>{const active=button===tab;button.classList.toggle('is-active',active);button.setAttribute('aria-selected',String(active));button.tabIndex=active?0:-1;});
            const target=tab.getAttribute('aria-controls');
            panels.forEach(panel=>{panel.hidden=panel.id!==target;if(!panel.hidden)panel.setAttribute('aria-labelledby',tab.id);});
            const url=new URL(location.href);url.searchParams.set('settings_tab',tab.dataset.settingsTab);history.replaceState(null,'',url);
            const filters=root.querySelector('[data-support-auto-filter]');
            if(filters){let field=filters.querySelector('[name=settings_tab]');if(!field){field=document.createElement('input');field.type='hidden';field.name='settings_tab';filters.append(field);}field.value=tab.dataset.settingsTab;}
        };
        tabs.forEach((tab,index)=>{
            tab.addEventListener('click',()=>activate(tab));
            tab.addEventListener('keydown',event=>{
                let next;if(event.key==='ArrowDown')next=(index+1)%tabs.length;else if(event.key==='ArrowUp')next=(index+tabs.length-1)%tabs.length;else if(event.key==='Home')next=0;else if(event.key==='End')next=tabs.length-1;else return;
                event.preventDefault();tabs[next].focus();tabs[next].click();
            });
        });
        const toggle=settings.querySelector('[data-settings-collapse]'),storageKey='discipline-settings-collapsed';
        const collapse=collapsed=>{
            settings.classList.toggle('is-collapsed',collapsed);toggle.setAttribute('aria-expanded',String(!collapsed));
            const label=collapsed?'Expand settings tabs':'Collapse settings tabs';toggle.setAttribute('aria-label',label);toggle.title=label;
            toggle.querySelector('i').className='ti '+(collapsed?'ti-layout-sidebar-left-expand':'ti-layout-sidebar-left-collapse');
        };
        try{collapse(localStorage.getItem(storageKey)==='true');}catch{collapse(false);}
        toggle.addEventListener('click',()=>{const collapsed=!settings.classList.contains('is-collapsed');collapse(collapsed);try{localStorage.setItem(storageKey,String(collapsed));}catch{ /* Preference storage is optional. */ }});
        (tabs.find(tab=>tab.dataset.settingsTab===settings.dataset.settingsInitial)||tabs[0])?.click();
    }
    root.querySelectorAll('[data-case-tab]').forEach(button=>button.addEventListener('click',()=>{const url=new URL(location.href);if(button.dataset.caseTab==='overview')url.searchParams.delete('tab');else url.searchParams.set('tab',button.dataset.caseTab);history.replaceState(null,'',url);}));
    const activeTab=new URLSearchParams(location.search).get('tab');if(activeTab)root.querySelector(`[data-case-tab="${CSS.escape(activeTab)}"]`)?.click();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initializeDiscipline,{once:true});else initializeDiscipline();
