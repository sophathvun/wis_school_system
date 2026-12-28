import Swal from 'sweetalert2';
import {setupWmiYearPicker} from './wmiYearPicker.js';

export function setupWmiExamCommittees(){
    const root=document.querySelector('[data-wmi-committees]');if(!root)return;
    const toastKey='wmi-committee-action-toast';
    const toast=(title,icon='success')=>Swal.fire({toast:true,position:'top-end',icon,titleText:title,showConfirmButton:false,showCloseButton:true,timer:3500,timerProgressBar:true,didOpen:element=>{element.addEventListener('mouseenter',Swal.stopTimer);element.addEventListener('mouseleave',Swal.resumeTimer);}});
    try{
        const saved=JSON.parse(sessionStorage.getItem(toastKey)||'null');
        sessionStorage.removeItem(toastKey);
        if(saved&&Date.now()-saved.time<30000&&saved.url===window.location.href)toast(saved.message);
    }catch{/* The action still works when browser storage is unavailable. */}
    const form=root.querySelector('[data-committee-form]'),filter=root.querySelector('[data-committee-filters]');let dirty=false;
    const pickers=new Map();
    root.querySelectorAll('[data-committee-filter]').forEach(select=>{
        pickers.set(select,setupWmiYearPicker(select,select.dataset.committeeFilter,select.name==='wmi_year_id'?'ti-calendar':'ti-building'));
        let previous=select.value;
        select.addEventListener('change',async()=>{
            if(dirty){const answer=await Swal.fire({title:'Discard unsaved changes?',text:'Save your draft before changing the exam center or declaration.',icon:'warning',showCancelButton:true,confirmButtonText:'Discard changes'});if(!answer.isConfirmed){select.value=previous;pickers.get(select).sync();return;}}
            previous=select.value;dirty=false;
            if(select.name==='wmi_year_id'){filter.elements.wmi_exam_center_id.disabled=true;filter.elements.committee_id.disabled=true;}
            else if(select.name==='wmi_exam_center_id')filter.elements.committee_id.disabled=true;
            filter.requestSubmit();
        });
    });
    if(!form)return;
    const read=name=>JSON.parse(root.querySelector(`[data-committee-${name}]`).textContent),state=read('content'),groups=read('groups'),staff=read('staff'),invigilators=read('invigilators');
    const accounts=read('accounts');state.invigilator_users={...(state.invigilator_users||{})};
    const editable=form.dataset.editable==='1',error=root.querySelector('[data-committee-error]');
    const change=()=>{dirty=true;root.querySelector('[data-committee-save-status]').textContent='Unsaved changes';};
    const node=(tag,className,text)=>{const el=document.createElement(tag);if(className)el.className=className;if(text!==undefined)el.textContent=String(text);return el;};
    root.querySelectorAll('[data-signatory]').forEach(card=>{
        const role=card.dataset.signatory,select=card.querySelector('[data-signatory-picker]');
        setupWmiYearPicker(select,select.dataset.signatoryPicker,'ti-user-search');
        const image=card.querySelector('[data-signatory-photo]'),placeholder=card.querySelector('[data-signatory-placeholder]');
        image.addEventListener('error',()=>{image.hidden=true;placeholder.hidden=false;});
        select.addEventListener('change',()=>{
            const person=staff.find(person=>Number(person.id)===Number(select.value));
            form.elements[`details[${role}_name]`].value=person?.name||'';
            form.elements[`details[${role}_position]`].value=person?.position||'';
            image.hidden=!person?.photo;placeholder.hidden=Boolean(person?.photo);
            if(person?.photo)image.src=person.photo;else image.removeAttribute('src');
            change();
        });
    });
    const roomLabel=member=>member.overall?'Overall':(member.rooms||[]).join(', ')||'—';
    const renderMembers=()=>{
        for(const [key,label] of Object.entries(groups)){
            const section=root.querySelector(`[data-committee-group="${key}"]`),body=section.querySelector('[data-members-body]');body.replaceChildren();
            const members=state.members.map((member,index)=>({...member,index})).filter(member=>member.group===key);
            if(key==='invigilating')members.push(...invigilators.map(member=>({...member,automatic:true})));
            section.querySelector('[data-member-count]').textContent=`${members.reduce((sum,m)=>sum+Number(m.quantity||1),0)} people`;
            members.forEach((member,index)=>{
                const tr=node('tr');tr.append(node('td','',index+1));tr.append(node('td','wmc-person',member.name+(Number(member.quantity)>1?` (${member.quantity})`:'')));
                for(const value of [member.position,member.campus,member.phone,member.title,roomLabel(member)])tr.append(node('td','',value||'—'));
                const accountCell=node('td','wmc-account-cell');
                const linkedId=member.automatic?(editable?state.invigilator_users[member.person_id]:member.user_id):(member.user_id||(member.staff_id?accounts.find(account=>Number(account.staff_profile_id)===Number(member.staff_id))?.id:null));
                if(member.automatic&&editable){
                    const select=node('select','form-select');select.id=`wmc-account-${member.person_id}`;select.setAttribute('aria-label',`Notification account for ${member.name}`);
                    select.append(new Option('No linked account',''));
                    accounts.forEach(account=>select.append(new Option(`${account.name} (${account.staff_id||account.username||account.id})`,account.id)));
                    select.value=linkedId||'';select.addEventListener('change',()=>{state.invigilator_users[member.person_id]=select.value?Number(select.value):null;change();});
                    accountCell.append(select);tr.append(accountCell);setupWmiYearPicker(select,'Notification Account','ti-bell');
                }else{accountCell.textContent=accounts.find(account=>Number(account.id)===Number(linkedId))?.name||(linkedId?'Linked account':'No linked account');tr.append(accountCell);}
                const actions=node('td','wmc-row-actions');
                if(member.automatic)actions.append(node('span','wmc-source','From Settings'));
                else if(editable){
                    const edit=node('button','btn btn-sm btn-outline-primary','Edit');edit.type='button';edit.setAttribute('aria-label',`Edit ${member.name}`);edit.addEventListener('click',()=>openMember(member.index));
                    const remove=node('button','btn btn-sm btn-outline-danger','Remove');remove.type='button';remove.setAttribute('aria-label',`Remove ${member.name}`);remove.addEventListener('click',async()=>{const answer=await Swal.fire({title:'Remove member?',text:member.name,icon:'question',showCancelButton:true,confirmButtonText:'Remove'});if(answer.isConfirmed){state.members.splice(member.index,1);change();renderMembers();}});
                    actions.append(edit,remove);
                }else actions.append(node('span','text-secondary','—'));
                tr.append(actions);body.append(tr);
            });
            if(!members.length){const tr=node('tr'),td=node('td','wmc-empty-row','No members assigned.');td.colSpan=9;tr.append(td);body.append(tr);}
        }
    };
    const meetings=root.querySelector('[data-committee-meetings]');
    const renderMeetings=()=>{
        meetings.replaceChildren();
        if(!state.meetings.length){meetings.append(node('p','text-secondary small','No committee meetings added.'));return;}
        state.meetings.forEach((meeting,index)=>{
            const card=node('section','wmc-meeting'),heading=node('div','wmc-meeting-heading');heading.append(node('strong','',`Meeting ${index+1}`));
            if(editable){const remove=node('button','btn btn-sm btn-ghost-danger','Remove');remove.type='button';remove.addEventListener('click',()=>{state.meetings.splice(index,1);change();renderMeetings();});heading.append(remove);}card.append(heading);
            const fields=node('div','wmc-meeting-fields');
            for(const [key,type,label] of [['date','date','Meeting Date'],['time','time','Meeting Time'],['location','text','Meeting Location']]){
                const wrapper=node('label','wmc-field'),caption=node('span','',label),input=node('input','form-control');input.type=type;input.value=meeting[key]||'';input.required=true;input.disabled=!editable;if(key==='location')input.maxLength=255;input.setAttribute('aria-label',`Meeting ${index+1} ${label}`);input.addEventListener('input',()=>{meeting[key]=input.value;change();});wrapper.append(caption,input);fields.append(wrapper);
            }card.append(fields);
            const audience=node('fieldset','wmc-meeting-audience');audience.append(node('legend','','Attending Committees'));
            for(const [key,label] of Object.entries(groups)){const wrapper=node('label','wmc-check'),input=node('input');input.type='checkbox';input.checked=(meeting.groups||[]).includes(key);input.disabled=!editable;input.addEventListener('change',()=>{meeting.groups=[...audience.querySelectorAll('input:checked')].map(el=>el.value);change();});input.value=key;wrapper.append(input,document.createTextNode(label));audience.append(wrapper);}card.append(audience);meetings.append(card);
        });
    };
    root.querySelector('[data-meeting-add]')?.addEventListener('click',()=>{if(state.meetings.length>=10){Swal.fire({icon:'info',title:'Meeting limit',text:'Add up to 10 committee meetings.'});return;}state.meetings.push({date:'',time:'',location:'',groups:[]});change();renderMeetings();});
    const dialog=root.querySelector('[data-committee-member-dialog]'),memberForm=dialog?.querySelector('form');let editing=null;
    const memberPickers=new Map();
    const controllerFields=()=>{
        const controller=memberForm.elements.group.value==='controllers';memberForm.querySelector('[data-controller-rooms]').hidden=!controller;
        memberForm.querySelectorAll('[name="rooms[]"]').forEach(input=>input.disabled=!controller||memberForm.elements.overall.checked);
    };
    const openMember=(index=null,group='supervision')=>{
        editing=index;memberForm.reset();const member=index===null?{group,quantity:1,title:'Member',overall:false,rooms:[]}:state.members[index];
        for(const key of ['group','staff_id','user_id','name','position','campus','phone','title','quantity'])memberForm.elements[key].value=member[key]??'';
        memberForm.elements.overall.checked=Boolean(member.overall);
        memberForm.querySelector('[data-room-search]').value='';
        memberForm.querySelectorAll('[data-room-option]').forEach(label=>{label.hidden=false;label.querySelector('input').checked=(member.rooms||[]).map(Number).includes(Number(label.dataset.roomOption));});
        memberPickers.forEach(api=>api.sync());controllerFields();memberForm.querySelector('[data-member-error]').hidden=true;
        dialog.showModal();memberPickers.get(memberForm.elements.group)?.focus();
    };
    if(memberForm){
        memberForm.querySelectorAll('[data-member-picker]').forEach(select=>{select.setAttribute('data-picker-popover','');memberPickers.set(select,setupWmiYearPicker(select,select.dataset.memberPicker,'ti-user'));});
        root.querySelectorAll('[data-member-add]').forEach(button=>button.addEventListener('click',()=>openMember(null,button.dataset.memberAdd)));
        memberForm.elements.group.addEventListener('change',controllerFields);memberForm.elements.overall.addEventListener('change',controllerFields);
        memberForm.elements.staff_id.addEventListener('change',()=>{const person=staff.find(person=>Number(person.id)===Number(memberForm.elements.staff_id.value));if(person)for(const key of ['name','position','campus','phone'])memberForm.elements[key].value=person[key]||'';memberForm.elements.user_id.value=(person?accounts.find(account=>Number(account.staff_profile_id)===Number(person.id))?.id:null)||'';memberPickers.get(memberForm.elements.user_id)?.sync();});
        memberForm.querySelector('[data-room-search]').addEventListener('input',event=>memberForm.querySelectorAll('[data-room-option]').forEach(label=>label.hidden=!label.dataset.roomOption.includes(event.target.value.trim())));
        memberForm.querySelectorAll('[data-member-cancel]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
        dialog.addEventListener('close',()=>memberForm.querySelectorAll('.wmi-inline-award-panel:popover-open').forEach(panel=>panel.hidePopover()));
        memberForm.addEventListener('submit',event=>{
            event.preventDefault();const member={};for(const key of ['group','name','position','campus','phone','title'])member[key]=memberForm.elements[key].value.trim();
            member.staff_id=memberForm.elements.staff_id.value?Number(memberForm.elements.staff_id.value):null;member.quantity=Number(memberForm.elements.quantity.value);
            member.user_id=memberForm.elements.user_id.value?Number(memberForm.elements.user_id.value):null;
            member.overall=member.group==='controllers'&&memberForm.elements.overall.checked;member.rooms=member.group==='controllers'&&!member.overall?[...memberForm.querySelectorAll('[name="rooms[]"]:checked')].map(input=>Number(input.value)):[];
            if(member.group==='controllers'&&!member.overall&&!member.rooms.length){const error=memberForm.querySelector('[data-member-error]');error.textContent='Select assigned rooms or Overall.';error.hidden=false;return;}
            if(editing===null)state.members.push(member);else state.members[editing]=member;change();renderMembers();dialog.close();
        });
    }
    renderMembers();renderMeetings();
    if(editable)form.querySelector('fieldset').addEventListener('input',change);
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    let busy=false;
    const send=async(url,payload)=>{
        if(busy)return;busy=true;error.hidden=true;
        const buttons=[...form.querySelectorAll('button')],disabled=buttons.map(button=>button.disabled);buttons.forEach(button=>button.disabled=true);
        try{
            const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':form.querySelector('[name=_token]').value},body:JSON.stringify(payload)});
            const result=await response.json();if(!response.ok)throw Error(Object.values(result.errors||{}).flat().join(' ')||result.message||'Unable to save the declaration.');
            dirty=false;
            try{sessionStorage.setItem(toastKey,JSON.stringify({message:result.message,url:new URL(result.url,window.location.href).href,time:Date.now()}));}
            catch{await toast(result.message);}
            window.location.assign(result.url);
        }catch(problem){error.textContent=problem.message||'Unable to save. Reload the page and try again.';error.hidden=false;toast('Action could not be completed. Check the highlighted message.','error');error.scrollIntoView({block:'center',behavior:'smooth'});}
        finally{buttons.forEach((button,index)=>button.disabled=disabled[index]);busy=false;}
    };
    form.addEventListener('submit',event=>{
        event.preventDefault();if(!editable)return;
        const details={};for(const key of ['issue_date','issue_location','prepared_name','prepared_position','approver_name','approver_position','prepared_staff_id','approver_staff_id'])details[key]=form.elements[`details[${key}]`]?.value||null;
        if(state.meetings.some(meeting=>!meeting.groups?.length)){error.textContent='Select at least one attending committee for every meeting.';error.hidden=false;error.scrollIntoView({block:'center'});return;}
        send(form.action,{wmi_year_id:Number(form.elements.wmi_year_id.value),wmi_exam_center_id:Number(form.elements.wmi_exam_center_id.value),committee_id:form.elements.committee_id.value?Number(form.elements.committee_id.value):null,version:Number(form.elements.version.value),declaration_number:form.elements.declaration_number.value,details,members:state.members,meetings:state.meetings,invigilator_users:state.invigilator_users});
    });
    form.querySelectorAll('[data-committee-action]').forEach(button=>button.addEventListener('click',async()=>{
        if(dirty){Swal.fire({icon:'info',title:'Save your draft first',text:'Save all changes before approving or issuing the declaration.'});return;}
        const answer=await Swal.fire({title:button.textContent.trim()+'?',text:button.dataset.committeeAction==='test-notification'?'Send a test alert only to your own account. This does not approve the declaration.':button.dataset.committeeAction==='issue'?'This preserves the approved declaration as an issued copy.':'Continue with this declaration?',icon:'question',showCancelButton:true,confirmButtonText:'Continue'});
        if(answer.isConfirmed)send(button.dataset.url,{version:Number(form.elements.version.value)});
    }));
    root.querySelectorAll('[data-committee-print]').forEach(link=>link.addEventListener('click',event=>{if(dirty){event.preventDefault();Swal.fire({icon:'info',title:'Save your draft first',text:'Print and PDF use the last saved declaration.'});}}));
}
