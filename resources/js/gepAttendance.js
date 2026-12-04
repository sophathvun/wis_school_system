import {initPremiumDateRangePicker} from './helpers/premiumDateRangePicker.js';
import {Tooltip} from 'bootstrap';
import Swal from 'sweetalert2';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {renderPagination} from './helpers/pagination.js';
import {setupGepPhotoViewer} from './helpers/gepPhotoViewer.js';

const root=document.querySelector('[data-gep-attendance]');
if(root){
    setupGepPhotoViewer(root);
    const reportNavigation=root.querySelector('.gep-report-navigation');
    const reportToggle=reportNavigation?.querySelector('.gep-report-navigation-toggle');
    if(reportToggle){
        const storageKey='gepAttendanceReportsTabsCollapsed',phone=matchMedia('(max-width:991.98px)');
        const tooltips=[reportToggle,...reportNavigation.querySelectorAll('[data-report-tab-label]')].map(element=>{
            const tooltip=Tooltip.getOrCreateInstance(element,{container:'body',placement:'right',customClass:'gep-report-tabs-tooltip',delay:{show:200,hide:0},title:()=>element===reportToggle?element.getAttribute('aria-label'):element.dataset.reportTabLabel});
            element.addEventListener('click',()=>tooltip.hide());return tooltip;
        });
        const sync=()=>{
            const collapsed=phone.matches?!reportNavigation.classList.contains('is-open'):root.classList.contains('gep-report-tabs-collapsed');
            reportToggle.setAttribute('aria-expanded',String(!collapsed));
            reportToggle.setAttribute('aria-label',collapsed?'Expand report types':'Collapse report types');
            reportToggle.querySelector('i').className=collapsed?'ti ti-layout-sidebar-left-expand':'ti ti-layout-sidebar-left-collapse';
            tooltips.forEach(tooltip=>{tooltip.hide();collapsed?tooltip.enable():tooltip.disable();});
        };
        try{root.classList.toggle('gep-report-tabs-collapsed',localStorage.getItem(storageKey)==='1');}catch{}
        reportToggle.addEventListener('click',event=>{
            event.stopPropagation();
            if(phone.matches)reportNavigation.classList.toggle('is-open');
            else{const collapsed=root.classList.toggle('gep-report-tabs-collapsed');try{localStorage.setItem(storageKey,collapsed?'1':'0');}catch{}}
            sync();
        });
        reportNavigation.querySelector('nav').addEventListener('click',event=>event.stopPropagation());
        const close=()=>{reportNavigation.classList.remove('is-open');sync();};
        document.addEventListener('click',()=>{if(phone.matches)close();});
        window.addEventListener('resize',close);sync();
    }
    const filters=root.querySelector('[data-attendance-filters]'),register=root.querySelector('[data-attendance-register]');
    const status=root.querySelector('[data-attendance-status]');
    let busy=false,navigating=false;
    let autosaveTimer,autosavePromise=null,autosaveError=null;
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
    const reportRange=root.querySelector('[data-gep-report-date-range]');
    if(reportRange)initPremiumDateRangePicker(reportRange,()=>{labels();filters.requestSubmit();});
    root.addEventListener('input',labels);root.addEventListener('change',labels);labels();
    const notifyError=error=>Swal.fire({icon:'error',title:'GEP Attendance',text:error.message});
    const request=async(url,method,payload)=>{
        const response=await fetch(url,{method,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||root.querySelector('[name="_token"]')?.value},body:payload?JSON.stringify(payload):undefined});
        const result=await response.json().catch(()=>({message:'The server did not return a valid response. Refresh and try again.'}));
        if(!response.ok){const error=new Error(Object.values(result.errors||{}).flat().join('\n')||result.message||'Unable to complete this action.');error.status=response.status;throw error;}return result;
    };
    const proceed=async()=>{await flushAutosave();return !dirty().length||(await Swal.fire({icon:'warning',title:'Attendance Not Saved',text:'Some changes could not be saved. Leave this register and discard those changes?',showCancelButton:true,confirmButtonText:'Discard changes',cancelButtonText:'Keep editing'})).isConfirmed;};
    const navigate=async(url)=>{if(busy||!await proceed())return;navigating=true;location.assign(url);};
    const filterValues=()=>new URLSearchParams(new FormData(filters));
    filters.addEventListener('change',event=>{
        if(!event.target.matches('select,[data-premium-date-value]'))return;
        const values=filterValues(),chain=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','student_id'];
        const index=chain.indexOf(event.target.name);if(index>=0)chain.slice(index+1).forEach(key=>values.delete(key));
        const url=new URL(location.href);url.search=values.toString();navigate(url);
    });
    filters.addEventListener('submit',event=>{event.preventDefault();const url=new URL(location.href);url.search=filterValues().toString();navigate(url);});
    root.querySelectorAll('[data-attendance-date]').forEach(button=>button.addEventListener('click',()=>{
        const values=filterValues();if(values.get('date')===button.dataset.attendanceDate)return;
        values.set('date',button.dataset.attendanceDate);const url=new URL(location.href);url.search=values.toString();navigate(url);
    }));
    const monthDays=root.querySelector('.gep-attendance-month-days'),selectedDay=monthDays?.querySelector('[aria-current="date"]');
    if(selectedDay)requestAnimationFrame(()=>{monthDays.scrollLeft=selectedDay.offsetLeft-monthDays.offsetLeft-(monthDays.clientWidth-selectedDay.offsetWidth)/2;});
    document.querySelectorAll('#gep-attendance-menu a').forEach(link=>link.addEventListener('click',event=>{event.preventDefault();navigate(link.href);}));
    addEventListener('beforeunload',event=>{if(!navigating&&(dirty().length||autosavePromise)){event.preventDefault();event.returnValue='';}});
    const rowValue=row=>({enrollment_id:Number(row.dataset.enrollment),version:Number(row.dataset.version),status:row.querySelector('input[type=radio]:checked')?.value,
        missed_sessions:row.querySelector('[data-missed]').value===''?null:Number(row.querySelector('[data-missed]').value),remarks:row.querySelector('[data-remarks]').value});
    rows().forEach(row=>row.dataset.initial=JSON.stringify(rowValue(row)));
    const update=()=>{
        rows().forEach(row=>{
            const current=rowValue(row),isDirty=JSON.stringify(current)!==row.dataset.initial;
            row.classList.toggle('is-dirty',isDirty);row.querySelector('.att-row-state').textContent=isDirty?(row.dataset.saving==='true'?'Saving…':autosaveError?'Not saved':'Waiting to save…'):row.dataset.leaveRecord==='true'?'Approved leave':row.dataset.saved==='true'?'Saved':'Not marked';
            if(row.dataset.editable==='true')row.querySelector('[data-missed]').disabled=current.status==='P';
        });
        const count=dirty().length,indicator=root.querySelector('[data-autosave-status]');
        if(indicator){indicator.textContent=autosaveError?'Not saved: '+autosaveError.message:autosavePromise?'Saving attendance…':count?count+' change'+(count===1?'':'s')+' waiting to save':'All changes saved automatically';indicator.classList.toggle('text-danger',Boolean(autosaveError));}
        const retry=root.querySelector('[data-autosave-retry]');if(retry){retry.hidden=!autosaveError;retry.disabled=Boolean(autosavePromise);}
        for(const code of ['P','T','E','U']){const el=root.querySelector(`[data-summary="${code}"]`);if(register&&el)el.textContent=rows().filter(row=>rowValue(row).status===code).length;}
        labels();
    };
    const validMark=mark=>mark.status&&Number.isInteger(mark.missed_sessions)&&mark.missed_sessions>=0&&mark.missed_sessions<=99;
    const flushAutosave=async()=>{
        clearTimeout(autosaveTimer);
        if(autosavePromise){await autosavePromise;if(!autosaveError&&dirty().length)return flushAutosave();return;}
        if(busy||autosaveError||!register)return;
        const changed=dirty().filter(row=>row.dataset.editable==='true');if(!changed.length)return;
        const batch=changed.map(row=>({row,mark:rowValue(row)}));
        if(batch.some(({mark})=>!validMark(mark))){autosaveError=new Error('Select attendance and enter whole missed sessions from 0 to 99.');update();return;}
        const payload=Object.fromEntries(new FormData(register));delete payload._token;payload.marks=batch.map(({mark})=>mark);
        batch.forEach(({row})=>{row.dataset.saving='true';if(root.dataset.attendanceCanEdit!=='true')row.querySelectorAll('input').forEach(input=>input.disabled=true);});
        autosavePromise=(async()=>{
            try{
                const result=await request(root.dataset.save,'POST',payload);
                status.textContent='';
                for(const {row,mark} of batch){
                    const saved=result.saved?.find(item=>Number(item.enrollment_id)===mark.enrollment_id);
                    if(!saved)throw new Error('The server could not confirm the saved attendance. Reload this register before continuing.');
                    row.dataset.version=String(saved.version);row.dataset.saved='true';
                    row.dataset.initial=JSON.stringify({...mark,version:Number(saved.version)});
                    if(saved.added_by){row.querySelector('[data-added-by-name]').textContent=saved.added_by.name;row.querySelector('[data-added-by-date]').textContent=saved.added_by.at;}
                    if(!saved.can_edit){row.dataset.editable='false';row.querySelectorAll('input').forEach(input=>input.disabled=true);}
                    const actions=row.lastElementChild.querySelector('.d-flex');
                    if(actions){
                        let history=actions.querySelector('[data-mark-history]');
                        if(!history){history=document.createElement('button');history.type='button';history.className='btn btn-icon btn-outline-secondary';history.setAttribute('aria-label','View attendance history');history.innerHTML='<i class="ti ti-history"></i>';actions.append(history);}history.dataset.markHistory=saved.history_url;
                        let remove=actions.querySelector('[data-mark-delete]');
                        if(saved.delete_url){if(!remove){remove=document.createElement('button');remove.type='button';remove.className='btn btn-icon btn-outline-danger';remove.setAttribute('aria-label','Delete attendance');remove.innerHTML='<i class="ti ti-trash"></i>';actions.append(remove);}remove.dataset.markDelete=saved.delete_url;remove.dataset.version=String(saved.version);}
                    }
                }
            }catch(error){autosaveError=error;status.textContent='Attendance has not been saved. '+error.message;}
            finally{batch.forEach(({row})=>{delete row.dataset.saving;if(row.dataset.editable==='true')row.querySelectorAll('input').forEach(input=>input.disabled=false);});}
        })();
        update();await autosavePromise;autosavePromise=null;update();
        if(!autosaveError&&dirty().length)return flushAutosave();
    };
    const scheduleAutosave=()=>{if(autosaveError?.status===409)return;autosaveError=null;clearTimeout(autosaveTimer);update();autosaveTimer=setTimeout(flushAutosave,650);};
    root.querySelector('[data-autosave-retry]')?.addEventListener('click',()=>{autosaveError=null;status.textContent='';flushAutosave();});
    register?.addEventListener('input',event=>{
        const row=event.target.closest('[data-attendance-row]');if(!row)return;
        if(event.target.matches('input[type=radio]')&&event.target.value==='P')row.querySelector('[data-missed]').value=0;scheduleAutosave();
    });
    register?.addEventListener('change',event=>{if(event.target.closest('[data-attendance-row]'))scheduleAutosave();});
    root.querySelector('[data-mark-present]')?.addEventListener('click',async()=>{
        if(busy||!await proceed())return;
        const confirm=await Swal.fire({icon:'question',title:'Apply P to Blank Students?',text:'Mark all blank students in this class Present for the selected date. Saved attendance and approved leave will remain unchanged.',showCancelButton:true,confirmButtonText:'P — Apply to Blank'});
        if(confirm.isConfirmed)action('Applying Present',()=>request(root.dataset.present,'POST',Object.fromEntries(new FormData(register))));
    });
    const action=async(title,execute)=>{
        if(busy)return;busy=true;update();
        Swal.fire({title,html:'Please wait while your changes are saved.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{const result=await execute();await Swal.fire({icon:'success',title:'Completed',text:result.message,confirmButtonText:'OK'});navigating=true;location.reload();}
        catch(error){notifyError(error);}finally{busy=false;update();}
    };
    register?.addEventListener('submit',event=>{event.preventDefault();flushAutosave();});
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-mark-delete]');if(!button)return;
        if(busy||!await proceed())return;
        const result=await Swal.fire({icon:'warning',title:'Delete Attendance?',text:'The record will be removed from attendance totals. Audit history is retained.',input:'textarea',inputLabel:'Deletion Reason',inputAttributes:{maxlength:500},showCancelButton:true,confirmButtonText:'Delete Attendance',confirmButtonColor:'#c34e64',inputValidator:value=>!value.trim()?'Enter a reason.':undefined});
        if(result.isConfirmed)action('Deleting Attendance',()=>request(button.dataset.markDelete,'DELETE',{version:Number(button.dataset.version),reason:result.value}));
    });
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-mark-history]');if(!button)return;
        if(busy)return;
        Swal.fire({title:'Attendance History',allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
        try{const result=await request(button.dataset.markHistory,'GET');const list=document.createElement('div');list.className='att-audit-list';
            result.events.forEach(event=>{const item=document.createElement('div');item.className='att-audit-event';const title=document.createElement('strong'),meta=document.createElement('small');title.textContent=event.action;meta.textContent=event.by+' · '+event.at;item.append(title,meta);
                for(const [key,label] of [['before','Before'],['after','After']])if(event[key]){const p=document.createElement('p');p.textContent=label+': '+event[key].status+' · Sessions: '+event[key].sessions+(event[key].remarks?' · '+event[key].remarks:'');item.append(p);}
                if(event.reason){const p=document.createElement('p');p.textContent='Reason: '+event.reason;item.append(p);}list.append(item);});
            if(!result.events.length)list.textContent='No history available.';Swal.fire({title:'Attendance History',html:list,width:650});
        }catch(error){notifyError(error);}
    });
    const calendar=root.querySelector('[data-attendance-calendar]'),holidayList=root.querySelector('[data-holiday-list]');
    const leaveForm=root.querySelector('[data-apply-leave]');
    if(leaveForm)leaveForm.elements.enrollment_id.required=false;
    leaveForm?.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;
        const values=Object.fromEntries(new FormData(leaveForm));
        if(!values.enrollment_id){notifyError(new Error('Select a student for this leave.'));return;}
        if(!leaveForm.reportValidity())return;
        if(values.end_date<values.start_date){notifyError(new Error('Leave Until must be on or after Leave From.'));return;}
        if(!await proceed())return;
        const confirm=await Swal.fire({icon:'question',title:'Apply Student Leave?',text:'Record E — Excused Absence on school days from '+values.start_date+' to '+values.end_date+'? Existing attendance will be preserved.',showCancelButton:true,confirmButtonText:'Apply Leave'});
        if(confirm.isConfirmed){const payload={...Object.fromEntries(new FormData(register)),...values};bootstrap.Modal.getInstance(root.querySelector('#gep-attendance-leave-modal'))?.hide();action('Applying Leave',()=>request(root.dataset.leave,'POST',payload));}
    });
    root.querySelectorAll('[data-cancel-leave]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy||!await proceed())return;
        const confirm=await Swal.fire({icon:'warning',title:'Cancel Remaining Leave?',text:'Cancel today and future leave days. Earlier attendance and audit history will be kept.',input:'textarea',inputLabel:'Cancellation Reason',inputAttributes:{maxlength:500},showCancelButton:true,confirmButtonText:'Cancel Remaining Leave',inputValidator:value=>!value.trim()?'Enter a cancellation reason.':undefined});
        if(confirm.isConfirmed)action('Cancelling Leave',()=>request(button.dataset.cancelLeave,'POST',{version:Number(button.dataset.version),reason:confirm.value}));
    }));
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
    root.querySelectorAll('[data-gep-report-export]').forEach(link=>link.addEventListener('click',async event=>{
        if(link.dataset.gepReportExport==='print')return;
        event.preventDefault();if(busy)return;busy=true;
        const label=link.dataset.gepReportExport==='xlsx'?'Excel':'PDF';
        Swal.fire({title:'Preparing '+label+' Report',text:'Including every row in the selected report.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{
            const response=await fetch(link.href,{headers:{Accept:'application/json'}});
            if(!response.ok){const result=await response.json().catch(()=>({message:'Unable to prepare this report. Refresh the page and try again.'}));throw new Error(Object.values(result.errors||{}).flat().join('\n')||result.message);}
            const blob=await response.blob(),url=URL.createObjectURL(blob),download=document.createElement('a');download.href=url;
            download.download='gep-attendance-'+filters.elements.report.value+'.'+link.dataset.gepReportExport;document.body.append(download);download.click();download.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
            Swal.close();status.textContent=label+' report prepared. Your download includes all matching records.';
        }catch(error){notifyError(error);}finally{busy=false;}
    }));
    if(pagination)renderPagination(JSON.parse(pagination.textContent),'gep-attendance-records-pagination','gep-attendance-records-per-page',(page,size)=>{const url=new URL(location.href);url.searchParams.set('page',page);url.searchParams.set('perPage',size);navigate(url);},['all',15,25,50,75,100]);
    update();if(root.dataset.blocked)Swal.fire({icon:'info',title:'Attendance Unavailable',text:root.dataset.blocked});
}
