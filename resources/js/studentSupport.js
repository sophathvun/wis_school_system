import {setupReferralStudentDropdown} from './studentReferralDropdown.js';
import {Modal} from 'bootstrap';
import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';

const root=document.querySelector('[data-student-support]');
if(root){
    const setDateTime=(input,value)=>{if(input._supportDateTime)input._supportDateTime(value);else input.value=value;};
    const context={program:root.dataset.program,campus_id:root.dataset.campus,academic_year_id:root.dataset.academicYear};
    const urlFor=(base,params={})=>{const url=new URL(base,window.location.origin);Object.entries({...context,...params}).forEach(([key,value])=>{if(value!==''&&value!=null)url.searchParams.set(key,value);});return url;};
    const element=(tag,cls,text)=>{const el=document.createElement(tag);if(cls)el.className=cls;if(text!=null)el.textContent=text;return el;};
    const request=async(url,signal)=>{const response=await fetch(url,{headers:{Accept:'application/json'},signal});const data=await response.json();if(!response.ok)throw Error(data.message||'Unable to load. Please try again.');return data;};
    root.querySelectorAll('[data-support-select]').forEach((select,index)=>{
        const form=select.closest('form');if(!form)return;
        const wrapper=element('div','staff-form-field support-searchable-select'),label=element('label','form-label',select.getAttribute('aria-label')||'Select option');
        const parentLabel=select.closest('label');if(parentLabel){label.textContent=parentLabel.firstChild?.textContent?.trim()||label.textContent;parentLabel.after(wrapper);wrapper.append(label,select);parentLabel.remove();}else{select.before(wrapper);wrapper.append(label,select);}
        select.id||=`support-select-${index}`;
        setupStaffLocationSelect(form,select,{labelId:select.id+'-label',optionsId:select.id+'-options',locationLabel:label.textContent});
    });
    root.querySelectorAll('[data-support-auto-filter]').forEach(form=>{
        let searchTimer;
        const apply=()=>{window.clearTimeout(searchTimer);form.requestSubmit();};
        form.addEventListener('change',event=>{
            if(event.target.matches('select[name],input[type="date"][name]'))apply();
        });
        form.addEventListener('input',event=>{
            if(event.target.name!=='q')return;
            window.clearTimeout(searchTimer);
            searchTimer=window.setTimeout(apply,500);
        });
        form.addEventListener('submit',()=>window.clearTimeout(searchTimer));
    });
    root.querySelectorAll('[data-support-open]').forEach(button=>button.addEventListener('click',()=>Modal.getOrCreateInstance(document.getElementById(button.dataset.supportOpen)).show()));
    root.querySelectorAll('[data-case-tab]').forEach(button=>button.addEventListener('click',()=>{
        root.querySelectorAll('[data-case-tab]').forEach(tab=>tab.classList.toggle('active',tab===button));
        root.querySelectorAll('[data-case-panel]').forEach(panel=>panel.hidden=panel.dataset.casePanel!==button.dataset.caseTab);
    }));
    root.querySelectorAll('[data-support-list]').forEach(list=>{
        const source=list.querySelector('[data-lines-name]'),entry=list.querySelector('[data-list-entry]'),items=list.querySelector('[data-list-items]'),feedback=list.querySelector('[data-list-feedback]');
        let values=source.value.split(/\r?\n/).map(value=>value.trim()).filter(Boolean);
        const dateList=list.dataset.listType==='date',maximum=Number(list.dataset.listMax),minimum=Number(list.dataset.listMin);
        const render=()=>{
            source.value=values.join('\n');items.replaceChildren();list.querySelector('[data-list-count]').textContent=values.length;
            values.forEach((value,index)=>{
                const chip=element('span','support-settings-chip'),label=dateList?new Date(value+'T12:00:00').toLocaleDateString('en-GB',{day:'numeric',month:'short',year:'numeric'}):value;
                chip.append(element('span','',label));const remove=element('button','','\u00d7');remove.type='button';remove.setAttribute('aria-label','Remove '+label);
                remove.addEventListener('click',()=>{if(values.length<=minimum){feedback.textContent='Keep at least one '+(dateList?'date':'item')+'.';return;}values.splice(index,1);feedback.textContent='';render();entry.focus();source.dispatchEvent(new Event('input',{bubbles:true}));});chip.append(remove);items.append(chip);
            });
            if(!values.length)items.append(element('span','support-list-empty',dateList?'No dates blocked. Your weekly schedule applies.':'No items added yet.'));
        };
        const add=()=>{
            const value=entry.value.trim();if(!value){feedback.textContent=dateList?'Choose a date first.':'Enter an item first.';entry.focus();return false;}
            if(!entry.checkValidity()){entry.reportValidity();return false;}
            if(values.some(item=>item.toLocaleLowerCase()===value.toLocaleLowerCase())){feedback.textContent='This item is already in the list.';entry.focus();return false;}
            if(values.length>=maximum){feedback.textContent=`You can add up to ${maximum} items.`;return false;}
            values.push(value);if(dateList)values.sort();entry.value='';feedback.textContent='';render();source.dispatchEvent(new Event('input',{bubbles:true}));entry.focus();return true;
        };
        entry.addEventListener('input',()=>feedback.textContent='');
        list.querySelector('[data-list-add]').addEventListener('click',add);entry.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();add();}});
        list.closest('form').addEventListener('submit',event=>{if(entry.value.trim()&&!add())event.preventDefault();});
        // Keep the original textarea as the submission source and a no-JavaScript fallback.
        source.hidden=true;list.querySelector('.support-list-enhancement').hidden=false;render();
    });
    root.querySelectorAll('.support-settings-form').forEach(form=>{
        const summary=form.querySelector('[data-schedule-summary] span');
        const sync=()=>{const days=form.querySelectorAll('[name="days[]"]:checked').length;if(summary)summary.textContent=`${days} ${days===1?'day':'days'} per week | ${form.elements.opens.value} - ${form.elements.closes.value}`;};
        form.addEventListener('change',sync);sync();
    });
    const buffer=root.querySelector('#support-meeting-buffer'),preview=root.querySelector('[data-buffer-preview]');
    buffer?.addEventListener('input',()=>{preview.textContent=`A 30-minute meeting reserves ${30+2*(Number(buffer.value)||0)} minutes in the schedule.`;});
    const invitation=root.querySelector('#support-invitation-template');
    invitation?.addEventListener('input',()=>root.querySelector('[data-invitation-count]').textContent=`${invitation.value.length.toLocaleString()} / 2,000`);
    root.querySelectorAll('[data-support-lines]').forEach(form=>form.addEventListener('submit',()=>{
        form.querySelectorAll('[data-generated-line]').forEach(input=>input.remove());
        form.querySelectorAll('[data-lines-name]').forEach(area=>area.value.split(/\r?\n/).map(line=>line.trim()).filter(Boolean).forEach(value=>{const input=element('input');input.type='hidden';input.name=area.dataset.linesName+'[]';input.value=value;input.dataset.generatedLine='';form.append(input);}));
    }));
    let attendeeId=0;
    const addAttendee=(form,person={})=>{
        const list=form.querySelector('[data-attendee-list]');if(!list||list.children.length>=10)return;
        const id=attendeeId++,row=element('div','support-attendee');
        for(const [field,placeholder,max] of [['name','Full name',120],['relationship','Relationship',60],['phone','Phone',40]]){
            const input=element('input','form-control');input.name=`attendees[${id}][${field}]`;input.placeholder=placeholder;input.setAttribute('aria-label',placeholder);input.value=person[field]||'';input.maxLength=max;input.required=field!=='phone';row.append(input);
        }
        const remove=element('button','btn btn-icon btn-ghost-danger','\u00d7');remove.type='button';remove.setAttribute('aria-label','Remove attendee');remove.addEventListener('click',()=>row.remove());row.append(remove);list.append(row);
    };
    root.querySelectorAll('[data-attendee-add]').forEach(button=>button.addEventListener('click',()=>addAttendee(button.closest('form'))));
    root.querySelectorAll('[data-student-picker]').forEach(picker=>{
        if(picker.hasAttribute('data-premium-student-field')){setupReferralStudentDropdown(root,picker);return;}
        const query=picker.querySelector('[data-student-query]'),value=picker.querySelector('[data-student-value]'),results=picker.querySelector('[data-student-results]'),selected=picker.querySelector('[data-student-selected]'),form=picker.closest('form');let timer,controller,contactController;
        const clear=()=>{contactController?.abort();if(value.value){form.querySelector('[data-attendee-list]')?.replaceChildren();if(form.elements.case_id)form.elements.case_id.value='';}value.value='';selected.textContent='Select an enrollment from the search results.';form.querySelector('[data-family-contacts]')?.replaceChildren();};
        form.addEventListener('referral-filters-changing',()=>{clearTimeout(timer);controller?.abort();clear();query.value='';results.replaceChildren();results.hidden=true;});
        const referralDropdown=picker.classList.contains('sd-referral-student-dropdown');
        query.addEventListener('input',()=>{
            clear();clearTimeout(timer);controller?.abort();results.replaceChildren();results.hidden=true;
            if(query.disabled||(!referralDropdown||query.value.trim().length>0)&&query.value.trim().length<2)return;
            timer=setTimeout(async()=>{
                controller=new AbortController();selected.textContent='Searching...';
                try{
                    const referral=form.closest('[data-referral-filters-url]');
                    const filters=referral?Object.fromEntries(['academic_year_id','campus_id','grade_id','group_filter'].map(name=>[name,form.elements[name].value])):{};
                    const rows=await request(urlFor(root.dataset.studentsUrl,{q:query.value.trim(),...filters,...(referral?{referral_lookup:1}:{})}),controller.signal);results.replaceChildren();results.hidden=false;query.setAttribute('aria-expanded','true');
                    if(!rows.length){selected.textContent='No matching enrollments found.';return;}
                    selected.textContent='Choose the correct academic year and class.';
                    rows.forEach(row=>{
                        const button=element('button','support-student-option',row.label);button.type='button';button.setAttribute('role','option');button.addEventListener('click',async()=>{
                            value.value=row.id;query.value=row.label;query.closest('.sd-field')?.classList.add('has-value');selected.textContent='Selected: '+row.label;results.hidden=true;query.setAttribute('aria-expanded','false');
                            form.dispatchEvent(new CustomEvent('student-referral-selected',{detail:{enrollment_id:row.id}}));
                            const contacts=form.querySelector('[data-family-contacts]');if(!contacts)return;
                            contactController?.abort();contactController=new AbortController();contacts.replaceChildren();
                            try{const family=await request(urlFor(root.dataset.contactsUrl,{enrollment_id:row.id}),contactController.signal);family.forEach(person=>{const add=element('button','btn btn-sm btn-outline-secondary me-2 mb-2',`${person.name} (${person.relationship})`);add.type='button';add.addEventListener('click',()=>{addAttendee(form,person);add.disabled=true;});contacts.append(add);});if(!family.length)contacts.append(element('p','form-hint','No saved family contacts. Add an attendee below.'));}catch(error){if(error.name!=='AbortError')contacts.textContent=error.message;}
                        });results.append(button);
                    });
                }catch(error){if(error.name!=='AbortError')selected.textContent=error.message;}
            },250);
        });
        if(referralDropdown){
            const open=()=>{if(!query.disabled){query.focus();if(!value.value)query.dispatchEvent(new Event('input',{bubbles:true}));else results.hidden=false;}};
            picker.querySelector('[data-student-dropdown-toggle]').addEventListener('click',open);
            query.addEventListener('focus',()=>{if(!value.value&&!query.value)query.dispatchEvent(new Event('input',{bubbles:true}));});
            new MutationObserver(()=>query.setAttribute('aria-expanded',String(!results.hidden))).observe(results,{attributes:true,attributeFilter:['hidden']});
        }
        query.addEventListener('keydown',event=>{if(event.key==='Escape'){if(!results.hidden)event.stopPropagation();results.hidden=true;}if(event.key==='ArrowDown'){event.preventDefault();results.querySelector('button')?.focus();}});
        results.addEventListener('keydown',event=>{const buttons=[...results.querySelectorAll('button')],index=buttons.indexOf(document.activeElement);if(event.key==='ArrowDown'||event.key==='ArrowUp'){event.preventDefault();buttons[(index+(event.key==='ArrowDown'?1:-1)+buttons.length)%buttons.length]?.focus();}if(event.key==='Escape'){event.stopPropagation();results.hidden=true;query.focus();}});
        document.addEventListener('click',event=>{if(!picker.contains(event.target))results.hidden=true;});
        form.addEventListener('submit',event=>{if(!value.value){event.preventDefault();selected.textContent='Select a student enrollment before submitting.';query.focus();}});
    });
    // A date cell pre-fills a new appointment; server validation still checks every resource.
    const bookAt=date=>{
        const modal=document.getElementById('supportAppointmentModal');if(!modal)return;
        const form=modal.querySelector('form');setDateTime(form.elements.starts_at,date+'T09:00');setDateTime(form.elements.ends_at,date+'T09:30');Modal.getOrCreateInstance(modal).show();
    };
    const calendar=root.querySelector('[data-support-calendar]');
    if(calendar){
        let cursor=new Date(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Phnom_Penh'}).format(new Date())+'T12:00:00'),controller,sequence=0;
        const view=root.querySelector('[data-calendar-view]'),heading=root.querySelector('[data-calendar-heading]'),message=root.querySelector('[data-calendar-message]');
        const iso=date=>`${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
        const addDays=(date,days)=>{const copy=new Date(date);copy.setDate(copy.getDate()+days);return copy;};
        const eventNode=event=>{const node=element(event.url?'a':'div',`support-calendar-event status-${event.status}`);if(event.url)node.href=event.url;node.append(element('strong','',event.starts_at.slice(11,16)+' '+event.title));if(event.student)node.append(element('small','',event.student));node.append(element('small','',event.room));return node;};
        const load=async()=>{
            controller?.abort();controller=new AbortController();const ticket=++sequence;
            let start=new Date(cursor),end;
            if(view.value==='month'||view.value==='agenda'){start=new Date(cursor.getFullYear(),cursor.getMonth(),1,12);if(view.value==='month')start=addDays(start,-((start.getDay()+6)%7));end=view.value==='month'?addDays(start,41):new Date(cursor.getFullYear(),cursor.getMonth()+1,0,12);}
            else if(view.value==='week'){start=addDays(start,-((start.getDay()+6)%7));end=addDays(start,6);}else end=new Date(start);
            heading.textContent=view.value==='month'||view.value==='agenda'?cursor.toLocaleDateString('en-GB',{month:'long',year:'numeric'}):`${start.toLocaleDateString('en-GB')} - ${end.toLocaleDateString('en-GB')}`;
            message.textContent='Loading appointments...';calendar.setAttribute('aria-busy','true');
            try{
                const events=await request(urlFor(root.dataset.calendarUrl,{from:iso(start),to:iso(end),staff_id:root.querySelector('[data-calendar-staff]').value,type:root.querySelector('[data-calendar-type]').value,status:root.querySelector('[data-calendar-status]').value}),controller.signal);
                if(ticket!==sequence)return;
                calendar.replaceChildren();calendar.className='support-calendar calendar-'+view.value;
                if(view.value==='month'||view.value==='week'){
                    ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].forEach(day=>calendar.append(element('div','support-calendar-weekday',day)));
                    for(let day=new Date(start);day<=end;day=addDays(day,1)){
                        const key=iso(day),cell=element('div','support-calendar-day'+(day.getMonth()!==cursor.getMonth()?' outside-month':''));
                        const dayButton=element('button','support-calendar-date',String(day.getDate()));dayButton.type='button';dayButton.setAttribute('aria-label','Book appointment on '+key);dayButton.addEventListener('click',()=>bookAt(key));cell.append(dayButton);
                        events.filter(e=>e.starts_at.slice(0,10)===key).forEach(event=>cell.append(eventNode(event)));calendar.append(cell);
                    }
                }else if(view.value==='day'){
                    const times=element('div','support-time-list');
                    for(let hour=7;hour<=17;hour++){const row=element('div','support-calendar-hour'),time=element('button','btn btn-ghost-primary',String(hour).padStart(2,'0')+':00');time.type='button';time.addEventListener('click',()=>{bookAt(iso(start));const form=document.querySelector('#supportAppointmentModal form');if(form){setDateTime(form.elements.starts_at,iso(start)+'T'+String(hour).padStart(2,'0')+':00');setDateTime(form.elements.ends_at,iso(start)+'T'+String(hour).padStart(2,'0')+':30');}});row.append(time);events.filter(e=>Number(e.starts_at.slice(11,13))===hour).forEach(e=>row.append(eventNode(e)));times.append(row);}calendar.append(times);
                }else{events.forEach(event=>{const row=element('div','support-agenda-row');row.append(element('strong','',new Date(event.starts_at.slice(0,10)+'T12:00:00').toLocaleDateString('en-GB',{weekday:'short',day:'numeric',month:'short'})),eventNode(event));calendar.append(row);});}
                message.textContent=events.length?`${events.length} appointment${events.length===1?'':'s'} in this period.`:'No appointments in this period. Select a date to book.';
            }catch(error){if(error.name!=='AbortError')message.textContent=error.message;}finally{if(ticket===sequence)calendar.removeAttribute('aria-busy');}
        };
        for(const [selector,delta] of [['[data-calendar-prev]',-1],['[data-calendar-next]',1]])root.querySelector(selector).addEventListener('click',()=>{if(view.value==='month'||view.value==='agenda')cursor=new Date(cursor.getFullYear(),cursor.getMonth()+delta,1,12);else cursor=addDays(cursor,delta*(view.value==='week'?7:1));load();});
        root.querySelector('[data-calendar-today]').addEventListener('click',()=>{cursor=new Date(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Phnom_Penh'}).format(new Date())+'T12:00:00');load();});
        [view,...root.querySelectorAll('[data-calendar-staff],[data-calendar-type],[data-calendar-status]')].forEach(input=>input.addEventListener('change',load));load();
    }
}
