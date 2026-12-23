import {setupWmiRegistrationFilters} from './wmiRegistrationFilters.js';
import {setupWmiYearPicker} from './wmiYearPicker.js';
import Swal from 'sweetalert2';

function displayAttendanceScores(inputs,absent){
    inputs.forEach(input=>{
        if(absent){
            if(input.type==='number')input.dataset.presentScore=input.value;
            input.type='text';input.value='A';input.readOnly=true;input.disabled=true;input.hidden=false;
        }else{
            if(input.type==='text'){
                const value=input.dataset.presentScore??'';
                input.type='number';input.value=value;delete input.dataset.presentScore;
            }
            input.readOnly=false;input.disabled=false;input.hidden=false;
        }
    });
}

export function setupWmiScoring(){
    const root=document.querySelector('[data-wmi-scoring]');if(!root)return;
    const filters=root.querySelector('[data-registration-filters]');
    filters.addEventListener('change',event=>{
        const names=['wmi_year_id','wmi_exam_center_id','room_no','seat_no','candidate_id'],index=names.indexOf(event.target.name);
        if(index>=0)names.slice(index+1).forEach(name=>filters.elements[name].value='');
    },true);
    setupWmiRegistrationFilters(root);
    root.addEventListener('keydown',event=>{
        if(event.key!=='Tab'||event.altKey||event.ctrlKey||event.metaKey||!event.target.matches('[data-inline-score]'))return;
        const scores=Array.from(root.querySelectorAll('[data-inline-score]')).filter(input=>!input.disabled&&!input.readOnly&&input.getClientRects().length);
        const index=scores.indexOf(event.target),next=scores[index+(event.shiftKey?-1:1)];
        if(next){event.preventDefault();next.focus();next.select();}
    });
    root.querySelectorAll('[data-scoring-sort]').forEach(button=>button.addEventListener('click',()=>{
        const sort=filters.elements.sort,direction=filters.elements.direction;
        direction.value=sort.value===button.dataset.scoringSort&&direction.value==='asc'?'desc':'asc';sort.value=button.dataset.scoringSort;filters.requestSubmit();
    }));
    root.querySelector('[data-pagination-per-page]').addEventListener('change',event=>{filters.elements.per_page.value=event.target.value;filters.requestSubmit();});
    root.querySelector('[data-pagination-goto]').addEventListener('change',event=>{
        const url=new URL(location.href);url.searchParams.set('page',Math.max(1,Math.min(Number(event.target.max),Number(event.target.value)||1)));location.assign(url);
    });
    const modalElement=root.querySelector('#wmiScoringModal');if(!modalElement)return;
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement),form=modalElement.querySelector('form');let busy=false;
    const awardSelect=form.elements.award_id,awardPicker=setupWmiYearPicker(awardSelect,'Award','ti-medal');
    root.querySelectorAll('[data-scoring-row]').forEach(row=>{
        const inlineAward=row.querySelector('[data-inline-award]');
        let inlineAwardPicker;
        if(inlineAward){
            inlineAward.id=`scoring-award-${row.querySelector('[data-scoring-edit]').dataset.url.split('/').pop()}`;
            inlineAwardPicker=setupWmiYearPicker(inlineAward,'Award','ti-medal');
        }
        const inputs=Array.from(row.querySelectorAll('[data-inline-score]'));
        const attendance=row.querySelector('[data-inline-attendance]');
        const syncRow=()=>{
            const absent=attendance?.value==='absent';
            displayAttendanceScores(inputs,absent);
            row.querySelectorAll('[data-absent-score]').forEach(badge=>badge.hidden=true);
            if(inlineAward){inlineAward.disabled=absent;inlineAwardPicker.sync();}
            row.querySelector('[data-inline-total]').textContent=absent?'0':inputs.every(input=>input.value!==''&&input.validity.valid)?String(Math.round(inputs.reduce((sum,input)=>sum+Number(input.value),0)*100)/100):'\u2014';
        };
        row.addEventListener('input',syncRow);attendance?.addEventListener('change',syncRow);syncRow();
        row.querySelector('[data-scoring-save]')?.addEventListener('click',async event=>{
            if(inputs.some(input=>!input.reportValidity()))return;
            const button=event.currentTarget,edit=row.querySelector('[data-scoring-edit]'),record=JSON.parse(edit.dataset.record);
            const body=new FormData(form);body.set('version',record.score_version??0);body.delete('award_id');
            body.set('attendance',attendance.value);
            const award=row.querySelector('[data-inline-award]');
            if(award&&award.value!=='__legacy__')body.set('award_id',award.value);
            inputs.forEach(input=>body.set(input.dataset.inlineScore,input.value));button.disabled=true;
            const options={heightAuto:false,customClass:{container:'wmi-scoring-alert'},confirmButtonColor:'var(--tblr-primary)'};
            Swal.fire({...options,title:'Saving scores',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
            try{
                const response=await fetch(edit.dataset.url,{method:'POST',body,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save scores.');
                await Swal.fire({...options,icon:'success',title:'Scores saved',text:data.message,confirmButtonText:'Done'});location.reload();
            }catch(error){await Swal.fire({...options,icon:'error',title:'Scores not saved',text:error.message});}
            finally{button.disabled=false;}
        });
    });
    const sync=()=>{
        const absent=form.elements.attendance.value==='absent';
        displayAttendanceScores([form.elements.score_a,form.elements.score_b],absent);
        form.querySelectorAll('[data-modal-absent-score]').forEach(badge=>badge.hidden=true);
        awardSelect.disabled=absent;awardPicker.sync();
        form.querySelectorAll('.wmi-modal-field').forEach(field=>field.classList.toggle('wmi-has-value',Boolean(field.querySelector('select'))||field.querySelector('input,select').value!==''));
        const a=form.elements.score_a.value,b=form.elements.score_b.value;
        form.querySelector('[data-scoring-total]').textContent=absent?'0':a!==''&&b!==''?(Math.round((Number(a)+Number(b))*100)/100).toString():'—';
    };
    form.addEventListener('input',sync);
    form.addEventListener('change',sync);
    root.querySelectorAll('[data-scoring-edit]').forEach(button=>button.addEventListener('click',()=>{
        const record=JSON.parse(button.dataset.record);form.action=button.dataset.url;
        form.elements.attendance.value=button.closest('[data-scoring-row]').querySelector('[data-inline-attendance]').value;
        for(const name of ['score_a','score_b']){
            const input=form.elements[name],inline=button.closest('[data-scoring-row]').querySelector(`[data-inline-score="${name}"]`);
            delete input.dataset.presentScore;input.type='number';
            input.value=inline?.dataset.presentScore??(inline?.value==='A'?'':inline?.value)??record[name]??'';
        }
        awardSelect.querySelectorAll('[data-current-award]').forEach(option=>option.remove());
        const awardValue=button.closest('[data-scoring-row]').querySelector('[data-inline-award]')?.value??(record.award_id?String(record.award_id):(record.award?'__legacy__':''));
        if(awardValue&&!Array.from(awardSelect.options).some(option=>option.value===awardValue)){
            const option=new Option(`${record.award} (current)`,awardValue);option.dataset.currentAward='true';awardSelect.append(option);
        }
        awardSelect.value=awardValue;awardPicker.sync();
        form.elements.version.value=record.score_version??0;form.querySelector('[data-scoring-student]').textContent=record.student_name;sync();modal.show();
    }));
    modalElement.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!form.reportValidity())return;busy=true;
        const button=form.querySelector('[type=submit]');button.disabled=true;
        const options={target:modalElement,heightAuto:false,customClass:{container:'wmi-scoring-alert'},confirmButtonColor:'var(--tblr-primary)'};
        Swal.fire({...options,title:'Saving scores',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{
            const body=new FormData(form);if(body.get('award_id')==='__legacy__')body.delete('award_id');
            const response=await fetch(form.action,{method:'POST',body,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
            const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save scores.');
            await Swal.fire({...options,icon:'success',title:'Scores saved',text:data.message,confirmButtonText:'Done'});location.reload();
        }catch(error){await Swal.fire({...options,icon:'error',title:'Scores not saved',text:error.message});}
        finally{busy=false;button.disabled=false;}
    });
}
