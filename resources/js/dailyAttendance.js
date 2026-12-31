import {renderDailyAttendanceRow} from './dailyAttendanceRow.js';
import {initAttendancePeriodPopup} from './attendancePeriodPopup.js';
import {initAttendanceLeave} from './attendanceLeave.js';
import Swal from 'sweetalert2';
import {dailyAttendanceGroups, matchesDailyAttendance} from './helpers/dailyAttendanceFilters.js';
import {dailyAttendanceDateReason} from './helpers/dailyAttendanceDate.js';

export function initDailyAttendance(root,meta){
    const get=s=>root.querySelector(s),filters=get('[data-att-filters]');
    const periodPopup=initAttendancePeriodPopup(root);
    const escape=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let scope,register,students=[],dirty=false,loading=0,busy=false,lastFilters;
    let autosaveTimer,revision=0;
    let editPast=false,blankOnly=false,locked=true;
    let blockedDate=false,lastDateNotice='';
    const showDateNotice=(reason,date)=>{
        const key=`${date}:${reason}`;if(key===lastDateNotice)return;lastDateNotice=key;
        Swal.fire({icon:'warning',title:'Attendance unavailable',text:`${date}: ${reason}. Attendance cannot be entered on this date. Please select a school day.`,background:'#fff1f2',color:'#8b2535',confirmButtonColor:'#d63939'});
    };
    let permissions={};
    const leave=initAttendanceLeave(root,meta,()=>({scope,students,busy,dirty}),load);
    const queueSave=()=>{clearTimeout(autosaveTimer);autosaveTimer=setTimeout(saveChanges,700);};
    const changed=()=>{if(locked)return;blankOnly=false;dirty=true;revision++;counts();get('[data-daily-message]').textContent='Changes will save automatically…';queueSave();};
    const statuses={P:'Present',EX:'Excused Absent',UX:'Unexcused Absent',T:'Tardy'};
    const studentFilter=get('[data-daily-student-filter]');
    const groupFilter=get('[data-daily-group-filter]');
    const filterStudents=()=>{
        const filters={group:groupFilter.value,studentId:studentFilter.value,search:get('[data-daily-search]').value};
        get('[data-daily-students]').querySelectorAll('[data-daily-name]').forEach(row=>{
            const student=students.find(student=>String(student.id)===row.dataset.dailyStudent);
            row.hidden=!student||!matchesDailyAttendance(student,filters);
        });
        counts();
    };
    const syncStudentFilter=(previous=studentFilter.value)=>{
        studentFilter.replaceChildren(new Option('All students',''),...students.filter(student=>matchesDailyAttendance(student,{group:groupFilter.value})).map(student=>new Option([student.name_kh,student.name].filter(Boolean).join(' · '),student.id)));
        if([...studentFilter.options].some(option=>option.value===previous))studentFilter.value=previous;
        filterStudents();
    };
    const sessionSections=[get('[data-att-summary]'),get('[data-att-sessions]').closest('section'),get('[data-att-history-panel]')];
    const active=()=>filters.elements.mode.value==='daily';
    if(meta.manage_campuses.length){filters.elements.mode.append(new Option('Admin — Daily Attendance','daily'));if(root.dataset.workspace==='daily')filters.elements.mode.value='daily';}
    const call=async(body,query,method)=>{
        const response=await fetch(root.dataset.base+'/daily'+(body?'':'?'+query),{method:method||(body?'POST':'GET'),credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content,...(body?{'Content-Type':'application/json'}:{})},body:body?JSON.stringify(body):undefined});
        const data=await response.json();if(!response.ok)throw new Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to load attendance.');return data;
    };
    function counts(){
        get('[data-daily-students]').querySelectorAll('[data-daily-student]').forEach(row=>{
            const status=row.querySelector('[data-daily-status]');
            if(row.dataset.periodRecords)status.disabled=true;
            status.dataset.attStatus=status.value;
            const exception=['EX','UX','T'].includes(status.value);
            row.querySelectorAll('[data-daily-exception]').forEach(field=>field.hidden=!exception);
            row.querySelectorAll('[data-status-choice]').forEach(button=>{
                button.setAttribute('aria-pressed',String(button.dataset.statusChoice===status.value));
                button.disabled=status.disabled;
            });
            row.querySelectorAll('[data-daily-missed], [data-daily-remarks]').forEach(input=>input.disabled=status.disabled||!status.value);
            row.querySelectorAll('[data-daily-period]').forEach(input=>{
                input.disabled=status.disabled;
                if(status.value==='P')input.checked=false;
            });
            const selected=row.querySelectorAll('[data-daily-period]:checked').length;
            const total=row.querySelectorAll('[data-daily-period]').length;
            const selectAll=row.querySelector('[data-daily-period-all]');
            selectAll.disabled=status.disabled||!total;
            selectAll.checked=total>0&&selected===total;
            selectAll.indeterminate=selected>0&&selected<total;
            row.querySelector('[data-daily-period-count]').textContent=`${selected} of ${total} selected`;
            const missed=row.querySelector('[data-daily-missed]');
            missed.readOnly=Boolean(selected)||status.value==='P';
            if(selected||status.value==='P')missed.value=selected;
            row.querySelector('[data-daily-period-summary]').textContent=selected?`${selected} periods selected`:'Select session';
            row.querySelector('[data-daily-missed-note]').textContent=`Missed periods: ${missed.value||0}`;
        });
        const result={P:0,EX:0,UX:0,T:0,unmarked:0};
        get('[data-daily-students]').querySelectorAll('[data-daily-status]').forEach(input=>{
            const row=input.closest('[data-daily-student]');if(row.hidden)return;
            const saved=students.find(student=>student.id===Number(row.dataset.dailyStudent))?.mark?.absent_periods||[];
            const values=row.dataset.periodRecords?[...new Set(saved.map(period=>period.attendance_status))]:[input.value||'unmarked'];
            values.forEach(value=>{if(value in result)result[value]++;});
        });
        get('[data-daily-counts]').innerHTML=Object.entries(result).map(([key,value])=>`<span class="badge ${key==='P'?'bg-green-lt':key==='UX'?'bg-red-lt':'bg-blue-lt'}">${key==='unmarked'?'Unmarked':`${{EX:'E',UX:'U'}[key]||key} · ${statuses[key]}`}: ${value}</span>`).join('');
    }
    function syncClasses(){
        const campus=filters.elements.campus_id, previous=campus.value;
        const closed=new Set((meta.campus_closures||[]).filter(row=>String(row.academic_year_id)===filters.elements.academic_year_id.value).map(row=>String(row.campus_id)));
        campus.replaceChildren(new Option('All accessible campuses',''),...meta.campuses.filter(row=>!closed.has(String(row.id))).map(row=>new Option(row.campus_name_en,row.id)));
        if([...campus.options].some(option=>option.value===previous))campus.value=previous;
        const value=filters.elements.class_id.value;
        const pairs=meta.class_scopes.filter(row=>String(row.academic_year_id)===filters.elements.academic_year_id.value&&String(row.campus_id)===filters.elements.campus_id.value);
        const allowed=new Set(pairs.map(row=>`${row.class_id}:${row.grade_id||0}`));
        filters.elements.class_id.replaceChildren(new Option('Select grade',''),...pairs.map(row=>new Option(row.label,`${row.class_id}:${row.grade_id||0}`)));
        if(allowed.has(value))filters.elements.class_id.value=value;
    }
    async function load(){
        periodPopup.close();
        clearTimeout(autosaveTimer);
        editPast=false;blankOnly=false;locked=true;get('[data-daily-edit]').hidden=true;
        const version=++loading;
        blockedDate=false;get('[data-att-daily]').classList.remove('att-non-school-day');
        const daily=active();get('[data-att-daily]').hidden=!daily;get('[data-att-daily-class]').hidden=!daily;
        root.querySelectorAll('[data-att-daily-filter]').forEach(field=>field.hidden=!daily);
        get('[data-att-filter-title]').textContent=daily?'Daily Attendance Filters':'Subject Session Filters';
        get('[data-att-date-label]').textContent=daily?'Attendance Date':'Session Date';
        sessionSections.forEach(section=>section.hidden=daily);
        if(!daily)return;
        const selectedStudent=studentFilter.value,selectedGroup=groupFilter.value;
        groupFilter.replaceChildren(new Option('All groups',''));
        get('[data-att-register]').hidden=true;
        syncClasses();
        lastFilters=Object.fromEntries(new FormData(filters));
        const {academic_year_id,campus_id,date}=lastFilters;
        const day=date?new Date(`${date}T12:00:00`).getDay():-1;
        const calendar=(meta.daily_calendars||[]).find(calendar=>String(calendar.academic_year_id)===String(academic_year_id)&&String(calendar.campus_id)===String(campus_id));
        const dateReason=dailyAttendanceDateReason(date,calendar);
        root.dispatchEvent(new CustomEvent('attendance-date-availability',{detail:{holidays:calendar?.holidays||[],holiday_descriptions:calendar?.holiday_descriptions||{},weekdays:calendar?.weekdays||[1,2,3,4,5]}}));
        if(dateReason){blockedDate=true;get('[data-att-daily]').classList.add('att-non-school-day');showDateNotice(dateReason,date);}else lastDateNotice='';
        const [class_id,grade_id]=String(lastFilters.class_id||'').split(':');
        get('[data-daily-save]').disabled=true;get('[data-daily-save]').hidden=true;get('[data-daily-present]').disabled=true;
        scope=null;students=[];get('[data-daily-lock-notice]').hidden=true;get('[data-daily-counts]').innerHTML='';get('[data-daily-history]').textContent='';
        leave.load();
        syncStudentFilter();
        if(!academic_year_id||!campus_id||!class_id||!date){get('[data-daily-students]').innerHTML='<tr><td colspan="7">Select Academic Year, Campus, and Grade/Class to display students.</td></tr>';return;}
        if(!meta.manage_campuses.includes(Number(campus_id))){get('[data-daily-students]').innerHTML='<tr><td colspan="7">Choose a campus where you can administer attendance.</td></tr>';return;}
        get('[data-daily-students]').innerHTML='<tr><td colspan="7">Loading class register…</td></tr>';
        try{
            const data=await call(null,new URLSearchParams({academic_year_id,campus_id,class_id,...(Number(grade_id)?{grade_id}:{}),date}));if(version!==loading)return;
            scope={academic_year_id,campus_id,class_id,...(Number(grade_id)?{grade_id}:{}),date};register=data.register;students=data.students;dirty=false;
            blockedDate=blockedDate||data.date_availability?.allowed===false;
            get('[data-att-daily]').classList.toggle('att-non-school-day',blockedDate);
            root.dispatchEvent(new CustomEvent('attendance-date-availability',{detail:{holidays:data.date_availability?.holidays||[],holiday_descriptions:calendar?.holiday_descriptions||{},weekdays:data.date_availability?.weekdays||[1,2,3,4,5]}}));
            if(blockedDate)showDateNotice(data.date_availability?.reason||(day===0?'Sunday':'Saturday'),date);else lastDateNotice='';
            permissions=data.permissions||{};meta.current_attendance_permissions=permissions;
            get('[data-leave-open]').hidden=!permissions['leave-create'];
            const today=data.today;
            const future=date>today,past=date<today,recent=data.recent_entry===true,conflict=students.some(s=>s.other_class),disabled=blockedDate||future||(past&&!recent)||(!permissions.create&&!permissions.edit);
            locked=disabled;
            get('[data-daily-edit]').hidden=blockedDate||!past||!students.length||!permissions.edit;
            get('[data-daily-students]').innerHTML=students.length?students.map((student,index)=>renderDailyAttendanceRow({...student,can_delete:permissions.delete&&!student.mark?.leave_id&&!student.other_class&&!future},index,disabled||(past&&Boolean(student.mark))||!(student.mark?permissions.edit:permissions.create),statuses,escape,meta.periods)).join(''):'<tr><td colspan="7">No students enrolled in this class on the selected date.</td></tr>';
            const writable=students.some(student=>!student.other_class&&!(past&&student.mark)&&(student.mark?permissions.edit:permissions.create));
            get('[data-daily-save]').disabled=disabled||!writable;get('[data-daily-present]').disabled=disabled||!writable;
            get('[data-daily-present]').hidden=!permissions.create;
            get('[data-daily-message]').textContent=future?'Future date — read only.':conflict?'Update the original class register to avoid duplicate daily attendance.':past?(recent?'Blank attendance can be recorded for the previous seven days. Saved records require Edit permission and Edit mode.':'Attendance older than seven days is read only. Click Edit to enter or correct it.'):register?'Saved register loaded. Changes save automatically.':'Changes save automatically when you mark attendance.';
            if(blockedDate)get('[data-daily-message]').textContent=`${data.date_availability?.reason||'Weekend'} — attendance entry is unavailable. Choose a school day.`;
            const notice=get('[data-daily-lock-notice]');
            const reason=blockedDate?`${data.date_availability?.reason||'Non-school day'}: select a school day.`
                :future?`Attendance is read only for ${date}. The server's current school date is ${today}.`
                :!permissions.create&&!permissions.edit?'Your account has no permission to add or edit attendance for this campus.'
                :past&&!recent?'Attendance older than seven days requires Edit permission and Edit mode.'
                :conflict?'Students already recorded in another class are locked to prevent duplicates. You can record attendance for the remaining students.'
                :!permissions.create?'Your account can edit existing attendance, but needs Add daily attendance permission to mark blank records.':'';
            notice.textContent=reason;notice.hidden=!reason;
            get('[data-daily-history]').innerHTML=data.history.length?data.history.map(event=>`<div class="border-bottom py-2">${escape(event.name)} · ${escape(event.created_at)}</div>`).join(''):'No saved changes yet.';
            groupFilter.replaceChildren(new Option('All groups',''),...dailyAttendanceGroups(students).map(group=>new Option(group,group)));
            if([...groupFilter.options].some(option=>option.value===selectedGroup))groupFilter.value=selectedGroup;
            counts();
            syncStudentFilter(selectedStudent);
            leave.load();
        }catch(error){if(version===loading)get('[data-daily-students]').innerHTML=`<tr><td colspan="7" class="text-danger">${escape(error.message)}</td></tr>`;}
    }
    filters.addEventListener('change',event=>{
        if(event.target.matches('[data-premium-date-input], .location-combobox-search, [data-daily-student-filter], [data-daily-group-filter], [data-daily-search]'))return;
        if(busy){event.stopImmediatePropagation();Object.entries(lastFilters||{}).forEach(([key,value])=>filters.elements[key].value=value);return;}
        if(dirty&&!confirm('Discard unsaved daily attendance changes?')){
            event.stopImmediatePropagation();Object.entries(lastFilters||{}).forEach(([key,value])=>filters.elements[key].value=value);return;
        }
        dirty=false;
        if(['academic_year_id','campus_id'].includes(event.target.name))syncClasses();
    },true);
    get('[data-daily-edit]').addEventListener('click',()=>{
        if(busy||!scope||blockedDate)return;
        editPast=true;locked=false;
        get('[data-daily-students]').querySelectorAll('[data-daily-status]').forEach(input=>{const student=students.find(student=>student.id===Number(input.closest('[data-daily-student]').dataset.dailyStudent));input.disabled=Boolean(student?.other_class)||!(student?.mark?permissions.edit:permissions.create);});
        get('[data-daily-edit]').hidden=true;get('[data-daily-present]').disabled=false;get('[data-daily-save]').disabled=false;
        counts();get('[data-daily-message]').textContent='Editing past attendance. Corrections save automatically.';
    });
    get('[data-daily-present]').addEventListener('click',()=>{
        if(locked||busy)return;
        let filled=0;
        get('[data-daily-students]').querySelectorAll('[data-daily-status]').forEach(input=>{
            if(input.value||input.disabled||input.closest('[data-daily-student]').hidden)return;
            input.value='P';input.closest('[data-daily-student]').querySelector('[data-daily-missed]').value=0;filled++;
        });
        if(!filled){get('[data-daily-message]').textContent='No blank attendance to fill. Existing statuses are unchanged.';return;}
        const wasDirty=dirty;changed();blankOnly=!wasDirty;
    });
    get('[data-daily-form]').addEventListener('click',event=>{
        const button=event.target.closest('[data-status-choice]');
        if(!button||button.disabled)return;
        const status=button.closest('[data-daily-student]').querySelector('[data-daily-status]');
        if(status.value===button.dataset.statusChoice)return;
        status.value=button.dataset.statusChoice;
        changed();
    });
    get('[data-daily-form]').addEventListener('input',event=>{
        if(event.target.matches('[data-daily-period], [data-daily-period-all]')){
            const row=event.target.closest('[data-daily-student]');
            const status=row.querySelector('[data-daily-status]');
            if(event.target.matches('[data-daily-period-all]')){
                row.querySelectorAll('[data-daily-period]:not(:disabled)').forEach(input=>input.checked=event.target.checked);
            }
            if(event.target.checked&&(!status.value||status.value==='P'))status.value='UX';
            row.querySelector('[data-daily-missed]').value=row.querySelectorAll('[data-daily-period]:checked').length;
        }
        changed();
    });
    get('[data-daily-form]').addEventListener('change',changed);
    get('[data-daily-form]').addEventListener('click',async event=>{
        const button=event.target.closest('[data-delete-attendance]');if(!button||busy)return;
        if(dirty){await Swal.fire({icon:'info',text:'Wait until attendance changes are saved before deleting.'});return;}
        const result=await Swal.fire({icon:'warning',title:'Delete attendance record?',input:'textarea',inputLabel:'Reason',showCancelButton:true,confirmButtonText:'Delete',inputValidator:value=>value.trim()?undefined:'Enter a reason.'});
        if(!result.isConfirmed)return;
        busy=true;
        try{await call({...scope,student_id:Number(button.dataset.deleteAttendance),version:register?.version||0,reason:result.value},null,'DELETE');await load();}
        catch(error){await Swal.fire({icon:'error',text:error.message});}finally{busy=false;}
    });
    get('[data-daily-search]').addEventListener('input',filterStudents);
    studentFilter.addEventListener('change',filterStudents);
    groupFilter.addEventListener('change',()=>{periodPopup.close();studentFilter.value='';syncStudentFilter();});
    async function saveChanges(){
        clearTimeout(autosaveTimer);
        if(busy||locked||!scope||!dirty)return;
        const marks=[...get('[data-daily-students]').querySelectorAll('[data-daily-student]')].filter(row=>!row.querySelector('[data-daily-status]').disabled).map(row=>({student_id:Number(row.dataset.dailyStudent),status:row.querySelector('[data-daily-status]').value,missed_sessions:Number(row.querySelector('[data-daily-missed]').value||0),absent_period_ids:[...row.querySelectorAll('[data-daily-period]:checked')].map(input=>Number(input.value)),remarks:row.querySelector('[data-daily-remarks]').value}));
        const marked=marks.filter(mark=>mark.status);
        if(!marked.length){get('[data-daily-message]').textContent='Choose an attendance status to save. Unmarked students remain blank.';return;}
        if(!get('[data-daily-form]').checkValidity()){get('[data-daily-message]').textContent='Not saved — correct the highlighted field.';get('[data-daily-form]').reportValidity();return;}
        const savedRevision=revision;
        busy=true;get('[data-daily-save]').disabled=true;
        get('[data-daily-message]').textContent='Saving…';
        try{
            const result=await call({...scope,version:register?.version||0,partial:true,edit_past:editPast,only_blank:blankOnly,marks:marked});
            register={...register,version:result.version};dirty=revision!==savedRevision;
            // Refresh attribution without replacing controls or interrupting typing.
            const savedScope={...scope};
            call(null,new URLSearchParams(savedScope)).then(data=>{
                if(Object.entries(savedScope).some(([key,value])=>scope?.[key]!==value)||data.register?.version!==register?.version)return;
                data.students.forEach(student=>{
                    if(student.mark&&(!permissions.edit||(scope.date<data.today&&!editPast))){const status=get(`[data-daily-student="${student.id}"] [data-daily-status]`);if(status)status.disabled=true;}
                    const row=get(`[data-daily-student="${student.id}"]`);
                    if(row&&permissions.delete&&student.mark&&!student.mark.leave_id&&!row.querySelector('[data-delete-attendance]')){
                        const button=document.createElement('button');button.type='button';button.className='btn btn-sm btn-outline-danger mt-2';button.dataset.deleteAttendance=student.id;button.textContent='Delete';button.setAttribute('aria-label','Delete attendance for '+student.name);
                        row.querySelector('.att-status-buttons').after(button);
                    }
                    const cell=get(`[data-daily-author="${student.id}"]`),author=student.added_by;
                    if(!cell||!author)return;
                    cell.innerHTML=`<strong class="att-name">${escape(author.name||'—')}</strong><small class="att-name">${escape(author.position||'—')}</small><small class="att-name">${escape(author.date||'—')}</small>`;
                });
                counts();
            }).catch(()=>{});
            get('[data-daily-message]').textContent=dirty?'Saving latest changes…':`All changes saved · ${new Date().toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}`;
            get('[data-daily-save]').hidden=true;
            if(dirty)queueSave();
        }
        catch(error){clearTimeout(autosaveTimer);get('[data-daily-message]').textContent=`Not saved — ${error.message} Use Retry Save to try again.`;get('[data-daily-save]').hidden=false;}
        finally{busy=false;if(scope)get('[data-daily-save]').disabled=false;}
    }
    get('[data-daily-form]').addEventListener('submit',event=>{event.preventDefault();saveChanges();});
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    return {active,load};
}
