import Swal from 'sweetalert2';
import {setupWmiYearPicker} from './wmiYearPicker.js';

export function setupWmiInvigilators(){
    const root=document.querySelector('[data-wmi-invigilators]');if(!root)return;
    root.querySelectorAll('[data-invigilator-filter]').forEach(select=>{
        setupWmiYearPicker(select,select.dataset.invigilatorFilter);
        select.addEventListener('change',()=>{if(select.name==='wmi_year_id')select.form.elements.wmi_exam_center_id.value='';select.form.requestSubmit();});
    });
    const form=root.querySelector('[data-invigilator-form]');
    if(form){
        const people=JSON.parse(root.querySelector('[data-invigilator-people]').textContent),staff=JSON.parse(root.querySelector('[data-invigilator-staff]').textContent),rooms=JSON.parse(root.querySelector('[data-invigilator-rooms]').textContent);
        const center=form.elements.exam_center,room=form.elements.room_no;
        const updateRooms=()=>{
            const id=Number(center.selectedOptions[0]?.dataset.centerId);room.replaceChildren(new Option('Select Room',''));
            rooms.filter(r=>Number(r.wmi_exam_center_id)===id).forEach(r=>room.add(new Option(r.room_no,r.room_no)));
        };
        center.addEventListener('change',updateRooms);
        const attendance=()=>{const absent=form.elements.attendance.value==='absent',section=form.querySelector('[data-invigilator-substitute]');section.hidden=!absent;section.querySelector('fieldset').disabled=!absent;};
        form.elements.attendance.addEventListener('change',attendance);
        root.querySelectorAll('[data-invigilator-picker]').forEach(select=>setupWmiYearPicker(select,select.dataset.invigilatorPicker));
        form.querySelectorAll('[data-invigilator-person]').forEach(select=>select.addEventListener('change',()=>{
            const [source,code]=select.value.split(':'),person=(source==='staff'?staff:people).find(p=>p.code===code);if(!person)return;
            for(const key of ['code','name','gender','phone','position','campus'])form.elements[select.dataset.invigilatorPerson+key].value=person[key]??'';
        }));
        root.querySelector('[data-invigilator-reset]').addEventListener('click',()=>{form.reset();updateRooms();attendance();form.querySelectorAll('[data-invigilator-picker]').forEach(s=>s.dispatchEvent(new Event('change')));});
        root.querySelectorAll('[data-invigilator-edit]').forEach(button=>button.addEventListener('click',()=>{
            form.reset();const data=JSON.parse(button.dataset.invigilatorEdit);
            center.value=data.exam_center;center.dispatchEvent(new Event('change'));
            for(const [key,value] of Object.entries(data))if(form.elements[key])form.elements[key].value=value;
            form.querySelectorAll('[data-invigilator-person]').forEach(select=>{
                const code=data[select.dataset.invigilatorPerson+'code'];select.value=code?'person:'+code:'';
                // Refresh the visible picker label without overwriting edited details.
                select.dispatchEvent(new Event('change'));
            });
            attendance();root.querySelector('[data-invigilator-editor]').open=true;form.scrollIntoView({behavior:'smooth',block:'start'});form.elements.name.focus();
        }));
    }
    async function send(url,data,method='POST'){
        const response=await fetch(url,{method,body:data,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
        const result=await response.json();if(!response.ok)throw Error(Object.values(result.errors||{}).flat().join('\n')||result.message||'Unable to save assignments.');
        await Swal.fire({icon:'success',title:'Invigilators updated',text:result.message});location.reload();
    }
    root.querySelectorAll('[data-invigilator-form],[data-invigilator-import]').forEach(form=>{
        let busy=false;form.addEventListener('submit',async event=>{
            event.preventDefault();if(busy||!form.reportValidity())return;busy=true;const button=form.querySelector('[type=submit]');button.disabled=true;
            Swal.fire({title:'Saving invigilator assignments',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});
            try{await send(form.action,new FormData(form));}catch(error){await Swal.fire({icon:'error',title:'Assignments not saved',text:error.message});}
            finally{busy=false;button.disabled=false;}
        });
    });
    root.querySelectorAll('[data-invigilator-remove]').forEach(button=>button.addEventListener('click',async()=>{
        if(!(await Swal.fire({icon:'question',title:'Remove room assignment?',text:'The invigilator profile will remain available.',showCancelButton:true,confirmButtonText:'Remove Assignment'})).isConfirmed)return;
        const data=new FormData();data.set('_token',document.querySelector('meta[name=csrf-token]').content);data.set('_method','DELETE');data.set('version',button.dataset.version);button.disabled=true;
        try{await send(button.dataset.invigilatorRemove,data);}catch(error){await Swal.fire({icon:'error',title:'Assignment not removed',text:error.message});}finally{button.disabled=false;}
    }));
}
