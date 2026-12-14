import {showConfirm,showError,showSuccess} from './sweet-alert2.js';
import Swal from 'sweetalert2';
import {initPremiumDatePicker} from '../premiumDatePicker.js';

export function setupWmiYears() {
    const root=document.querySelector('[data-wmi-years]');
    if(!root)return;
    const modalElement=document.getElementById('wmiYearModal');
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement);
    const form=modalElement.querySelector('form');
    const input=form.elements.year;
    const gradeZero=form.elements.grade_zero_birth_from;
    const datePicker=form.querySelector('[data-premium-date-picker]');
    datePicker.dataset.premiumDateMin='1900-09-01';datePicker.dataset.premiumDateMax='2100-09-01';
    const calendar=initPremiumDatePicker(datePicker);
    const dateInput=datePicker.querySelector('[data-premium-date-input]');
    const alertTheme=()=>document.documentElement.getAttribute('data-bs-theme')==='dark'?{background:'#1f2937',color:'#f8fafc'}:{};
    const updateEligibilityTable=()=>{
        const valid=/^\d{4}-09-01$/.test(gradeZero.value);
        form.querySelector('[data-wmi-eligibility-table]').hidden=!valid;
        if(gradeZero.value)dateInput.setCustomValidity(!valid?'Choose 1 September for the Grade 0 start date.':'');
        if(!valid)return;
        const start=Number(gradeZero.value.slice(0,4));
        form.querySelector('[data-wmi-eligibility-rows]').replaceChildren(...Array.from({length:13},(_,grade)=>{
            const row=document.createElement('tr'),label=document.createElement('td'),dates=document.createElement('td');
            label.textContent=grade===0?'K (Grade 0)':`Grade ${grade}`;
            dates.textContent=grade===0?`01-Sep-${start} onwards`:`01-Sep-${start-grade} – 31-Aug-${start-grade+1}`;
            row.append(label,dates);return row;
        }));
    };
    gradeZero.addEventListener('change',updateEligibilityTable);
    input.addEventListener('input',()=>{
        if(!editing&&/^\d{4}$/.test(input.value)&&!gradeZero.value){calendar.setValue(`${Number(input.value)-7}-09-01`);updateEligibilityTable();}
    });
    const problem=form.querySelector('[data-wmi-year-error]');
    const save=form.querySelector('[data-wmi-year-save]');
    const token=document.querySelector('meta[name="csrf-token"]')?.content;
    let editing=null,busy=false;
    const request=async(url,method,body)=>{
        const response=await fetch(url,{method,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token},...(body?{body:JSON.stringify(body)}:{})});
        const data=await response.json().catch(()=>({message:`Request failed (${response.status}). Refresh the page and try again.`}));
        if(!response.ok)throw Error(Object.values(data.errors||{}).flat()[0]||data.message);
        return data;
    };
    const open=(id=null,year='',birthFrom='')=>{
        if(busy)return;
        editing=id;form.reset();input.value=year;problem.hidden=true;
        calendar.setValue(birthFrom);updateEligibilityTable();
        document.getElementById('wmiYearModalTitle').textContent=id?'Edit WMI Year':'Add WMI Year';
        save.querySelector('span').textContent=id?'Update Year':'Save Year';modal.show();
    };
    root.querySelector('[data-wmi-year-new]').addEventListener('click',()=>open());
    root.querySelectorAll('[data-wmi-year-edit]').forEach(button=>button.addEventListener('click',()=>open(button.dataset.id,button.dataset.year,button.dataset.gradeZeroFrom||'')));
    modalElement.addEventListener('shown.bs.modal',()=>input.focus());
    modalElement.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    modalElement.addEventListener('hidden.bs.modal',()=>calendar.close());
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!form.reportValidity())return;
        busy=true;save.disabled=true;input.disabled=true;problem.hidden=true;
        try{
            calendar.close();
            const answer=await Swal.fire({...alertTheme(),icon:'question',title:editing?'Update WMI Year?':'Save WMI Year?',text:`Save WMI ${input.value.trim()}${gradeZero.value?` with Grade 0 / K starting ${dateInput.value}`:' without a date-of-birth eligibility table'}? Existing registrations will not be recalculated.`,showCancelButton:true,confirmButtonText:editing?'Update Year':'Save Year',cancelButtonText:'Cancel',confirmButtonColor:'#326bc3',reverseButtons:true});
            if(!answer.isConfirmed)return;
            const data=await request(root.dataset.saveUrl+(editing?`/${editing}`:''),editing?'PUT':'POST',{year:input.value.trim(),grade_zero_birth_from:gradeZero.value||null});
            busy=false;modal.hide();await Swal.fire({...alertTheme(),icon:'success',title:editing?'WMI Year Updated':'WMI Year Saved',text:data.message,confirmButtonText:'OK',confirmButtonColor:'#326bc3'});window.location.reload();
        }catch(error){problem.textContent=error.message;problem.hidden=false;await Swal.fire({...alertTheme(),icon:'error',title:'Unable to Save WMI Year',text:error.message});}
        finally{busy=false;save.disabled=false;input.disabled=false;}
    });
    root.querySelectorAll('[data-wmi-year-delete]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy||button.disabled)return;
        const answer=await showConfirm('Delete WMI year?',`Delete WMI ${button.dataset.year}? Years linked to data cannot be deleted.`,'Delete Year');
        if(!answer.isConfirmed)return;
        busy=true;button.disabled=true;
        try{const data=await request(`${root.dataset.saveUrl}/${button.dataset.id}`,'DELETE');await showSuccess(data.message);window.location.reload();}
        catch(error){showError(error.message);button.disabled=false;}
        finally{busy=false;}
    }));
}
