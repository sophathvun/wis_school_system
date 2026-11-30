import Swal from 'sweetalert2';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {renderPagination} from './helpers/pagination.js';

const root=document.querySelector('[data-gep-attendance]');
if(root){
    const filters=root.querySelector('[data-attendance-filters]'),register=root.querySelector('[data-attendance-register]');
    const status=root.querySelector('[data-attendance-status]');
    let busy=false,navigating=false;
    const rows=()=>[...root.querySelectorAll('[data-attendance-row]')];
    const dirty=()=>rows().filter(row=>row.classList.contains('is-dirty'));
    const labels=()=>root.querySelectorAll('.scholarship-field,.transfer-floating-field').forEach(field=>{
        const input=[...field.children].find(el=>el.matches('select,textarea,input:not([type=hidden])'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    root.querySelectorAll('.scholarship-field select').forEach(select=>{
        select.dataset.placeholder='';createSeatPicker(select);
        const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');search.removeAttribute('placeholder');
        const wrap=document.createElement('div'),label=document.createElement('label');wrap.className='transfer-floating-field';search.id=select.id+'-search';label.htmlFor=search.id;label.textContent=select.name==='student_id'?'Search ID or name':'Search';
        search.before(wrap);wrap.append(label,search);
    });
    root.querySelectorAll('[data-premium-date-picker]').forEach(el=>initPremiumDatePicker(el));
    root.addEventListener('input',labels);root.addEventListener('change',labels);labels();
    const notifyError=error=>Swal.fire({icon:'error',title:'GEP Attendance',text:error.message});
    const request=async(url,method,payload)=>{
        const response=await fetch(url,{method,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||root.querySelector('[name="_token"]')?.value},body:payload?JSON.stringify(payload):undefined});
        const result=await response.json().catch(()=>({message:'The server did not return a valid response. Refresh and try again.'}));
        if(!response.ok)throw new Error(Object.values(result.errors||{}).flat().join('\n')||result.message||'Unable to complete this action.');return result;
    };
    const proceed=async()=>!dirty().length||(await Swal.fire({icon:'warning',title:'Unsaved Attendance',text:'Leave this register and discard the unsaved changes?',showCancelButton:true,confirmButtonText:'Discard changes',cancelButtonText:'Keep editing'})).isConfirmed;
    const navigate=async(url)=>{if(busy||!await proceed())return;navigating=true;location.assign(url);};
    const filterValues=()=>new URLSearchParams(new FormData(filters));
    filters.addEventListener('change',event=>{
        if(!event.target.matches('select,[data-premium-date-value]'))return;
        const values=filterValues(),chain=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','student_id'];
        const index=chain.indexOf(event.target.name);if(index>=0)chain.slice(index+1).forEach(key=>values.delete(key));
        const url=new URL(location.href);url.search=values.toString();navigate(url);
    });
    filters.addEventListener('submit',event=>{event.preventDefault();const url=new URL(location.href);url.search=filterValues().toString();navigate(url);});
    root.querySelectorAll('[data-day]').forEach(button=>button.addEventListener('click',()=>{
        const values=filterValues(),date=new Date(values.get('date')+'T12:00:00');date.setDate(date.getDate()+Number(button.dataset.day));
        values.set('date',date.getFullYear()+'-'+String(date.getMonth()+1).padStart(2,'0')+'-'+String(date.getDate()).padStart(2,'0'));const url=new URL(location.href);url.search=values.toString();navigate(url);
    }));
    document.querySelectorAll('#gep-attendance-menu a').forEach(link=>link.addEventListener('click',event=>{event.preventDefault();navigate(link.href);}));
    addEventListener('beforeunload',event=>{if(!navigating&&dirty().length){event.preventDefault();event.returnValue='';}});
    const rowValue=row=>({enrollment_id:Number(row.dataset.enrollment),version:Number(row.dataset.version),status:row.querySelector('input[type=radio]:checked')?.value,
        missed_sessions:Number(row.querySelector('[data-missed]').value),remarks:row.querySelector('[data-remarks]').value});
    rows().forEach(row=>row.dataset.initial=JSON.stringify(rowValue(row)));
    const update=()=>{
        rows().forEach(row=>{
            const current=rowValue(row),isDirty=JSON.stringify(current)!==row.dataset.initial;
            row.classList.toggle('is-dirty',isDirty);row.querySelector('.att-row-state').textContent=isDirty?'Unsaved':row.dataset.saved==='true'?'Saved':'Not marked';
            if(row.dataset.editable==='true')row.querySelector('[data-missed]').disabled=current.status==='P';
        });
        const count=dirty().length;root.querySelector('[data-unsaved-count]')?.replaceChildren(document.createTextNode(count+' unsaved change'+(count===1?'':'s')));
        const save=root.querySelector('[data-save-attendance]');if(save)save.disabled=busy||count===0;
        for(const code of ['P','T','E','U']){const el=root.querySelector(`[data-summary="${code}"]`);if(register&&el)el.textContent=rows().filter(row=>rowValue(row).status===code).length;}
        labels();
    };
    register?.addEventListener('input',event=>{
        const row=event.target.closest('[data-attendance-row]');if(!row)return;
        if(event.target.matches('input[type=radio]')&&event.target.value==='P')row.querySelector('[data-missed]').value=0;update();
    });
    register?.addEventListener('change',update);
    root.querySelector('[data-mark-present]')?.addEventListener('click',()=>{
        rows().filter(row=>row.dataset.editable==='true'&&!row.querySelector('input[type=radio]:checked')).forEach(row=>{row.querySelector('input[value=P]').checked=true;row.querySelector('[data-missed]').value=0;});update();
    });
    const action=async(title,execute)=>{
        if(busy)return;busy=true;update();
        Swal.fire({title,html:'Please wait while your changes are saved.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{const result=await execute();await Swal.fire({icon:'success',title:'Completed',text:result.message,confirmButtonText:'OK'});navigating=true;location.reload();}
        catch(error){notifyError(error);}finally{busy=false;update();}
    };
    register?.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;
        const changed=dirty().map(rowValue);if(!changed.length)return;
        if(changed.some(row=>!row.status||!Number.isInteger(row.missed_sessions)||row.missed_sessions<0||row.missed_sessions>99)){notifyError(new Error('Select attendance for each changed student and enter sessions from 0 to 99.'));return;}
        const confirm=await Swal.fire({icon:'question',title:'Save Attendance?',text:`Save attendance for ${changed.length} student${changed.length===1?'':'s'}?`,showCancelButton:true,confirmButtonText:'Save Attendance'});if(!confirm.isConfirmed)return;
        const payload=Object.fromEntries(new FormData(register));delete payload._token;payload.marks=changed;
        action('Saving Attendance',()=>request(root.dataset.save,'POST',payload));
    });
    root.querySelectorAll('[data-mark-delete]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy||!await proceed())return;
        const result=await Swal.fire({icon:'warning',title:'Delete Attendance?',text:'The record will be removed from attendance totals. Audit history is retained.',input:'textarea',inputLabel:'Deletion Reason',inputAttributes:{maxlength:500},showCancelButton:true,confirmButtonText:'Delete Attendance',confirmButtonColor:'#c34e64',inputValidator:value=>!value.trim()?'Enter a reason.':undefined});
        if(result.isConfirmed)action('Deleting Attendance',()=>request(button.dataset.markDelete,'DELETE',{version:Number(button.dataset.version),reason:result.value}));
    }));
    root.querySelectorAll('[data-mark-history]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy)return;
        Swal.fire({title:'Attendance History',allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
        try{const result=await request(button.dataset.markHistory,'GET');const list=document.createElement('div');list.className='att-audit-list';
            result.events.forEach(event=>{const item=document.createElement('div');item.className='att-audit-event';const title=document.createElement('strong'),meta=document.createElement('small');title.textContent=event.action;meta.textContent=event.by+' · '+event.at;item.append(title,meta);
                for(const [key,label] of [['before','Before'],['after','After']])if(event[key]){const p=document.createElement('p');p.textContent=label+': '+event[key].status+' · Sessions: '+event[key].sessions+(event[key].remarks?' · '+event[key].remarks:'');item.append(p);}
                if(event.reason){const p=document.createElement('p');p.textContent='Reason: '+event.reason;item.append(p);}list.append(item);});
            if(!result.events.length)list.textContent='No history available.';Swal.fire({title:'Attendance History',html:list,width:650});
        }catch(error){notifyError(error);}
    }));
    const calendar=root.querySelector('[data-attendance-calendar]'),holidayList=root.querySelector('[data-holiday-list]');
    root.querySelector('[data-add-holiday]')?.addEventListener('click',()=>{
        const row=root.querySelector('[data-holiday-template]').content.firstElementChild.cloneNode(true),suffix=crypto.randomUUID(),idMap=new Map();
        row.querySelectorAll('[id]').forEach(el=>{idMap.set(el.id,el.id+'-'+suffix);el.id=idMap.get(el.id);});
        row.querySelectorAll('[for],[aria-controls]').forEach(el=>{for(const attr of ['for','aria-controls'])if(idMap.has(el.getAttribute(attr)))el.setAttribute(attr,idMap.get(el.getAttribute(attr)));});
        holidayList.append(row);initPremiumDatePicker(row.querySelector('[data-premium-date-picker]'));row.querySelector('[data-holiday-name]').focus();labels();
    });
    holidayList?.addEventListener('click',event=>{const button=event.target.closest('[data-remove-holiday]');if(button)button.closest('.att-holiday-row').remove();});
    calendar?.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!calendar.reportValidity())return;
        const values=new FormData(calendar),payload={term_assignment_id:Number(values.get('term_assignment_id')),campus_id:Number(values.get('campus_id')),version:Number(values.get('version')),
            weekdays:values.getAll('weekdays[]').map(Number),holidays:[...holidayList.children].map(row=>({date:row.querySelector('[data-premium-date-value]').value,name:row.querySelector('[data-holiday-name]').value}))};
        if(calendar.dataset.allCampuses==='true')payload.calendar_versions=JSON.parse(values.get('calendar_versions'));
        if(!payload.weekdays.length){notifyError(new Error('Choose at least one school day.'));return;}
        const all=calendar.dataset.allCampuses==='true';
        const result=await Swal.fire({icon:'question',title:all?'Apply to All Campuses?':'Save School Calendar?',text:all?`Replace school weekdays and public holidays for all ${calendar.dataset.campusCount} permitted campuses in this GEP term? Existing attendance is retained.`:'School-day rules will apply to this GEP term and campus. Existing attendance is retained.',showCancelButton:true,confirmButtonText:all?'Apply to All Campuses':'Save Calendar'});
        if(result.isConfirmed)action('Saving Calendar',()=>request(root.dataset.calendar,'POST',payload));
    });
    const pagination=root.querySelector('[data-pagination-for="gep-attendance-records"]');
    if(pagination)renderPagination(JSON.parse(pagination.textContent),'gep-attendance-records-pagination','gep-attendance-records-per-page',(page,size)=>{const url=new URL(location.href);url.searchParams.set('page',page);url.searchParams.set('perPage',size);navigate(url);},['all',15,25,50,75,100]);
    update();if(root.dataset.blocked)Swal.fire({icon:'info',title:'Attendance Unavailable',text:root.dataset.blocked});
}
