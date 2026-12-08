import {createSeatPicker} from './scholarshipSeatPicker.js';
import Swal from 'sweetalert2';

const root=document.querySelector('[data-gep-signatories]');
if(root){
    const labels=()=>root.querySelectorAll('.scholarship-field').forEach(field=>field.classList.toggle('has-value',Boolean(field.querySelector('select')||field.querySelector('input:not([type=hidden])')?.value)));
    const pickers=new Map();
    root.querySelectorAll('select').forEach(select=>{
        select.disabled=select.matches(':disabled');
        pickers.set(select,createSeatPicker(select));
    });
    root.addEventListener('change',event=>{
        const select=event.target.closest('[data-staff-role]');
        if(select){const position=select.form.querySelector(`[data-staff-position="${select.dataset.staffRole}"]`);position.value=select.selectedOptions[0]?.dataset.position??'';pickers.get(select)?.refresh();}
        labels();
    });
    root.addEventListener('input',labels);labels();
    root.querySelector('[data-signatory-filters] select')?.addEventListener('change',event=>event.target.form.requestSubmit());
    root.querySelectorAll('[data-signatory-form]').forEach(form=>{
        let saving=false;
        form.addEventListener('submit',async event=>{
            event.preventDefault();if(saving)return;
            const button=form.querySelector('[data-signatory-save]');if(!button)return;
            saving=true;button.disabled=true;form.setAttribute('aria-busy','true');
            const error=form.querySelector('[data-signatory-error]');error.hidden=true;
            try{
                const response=await fetch(form.dataset.save,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':form.querySelector('[name=_token]').value},body:new FormData(form)});
                const result=await response.json();
                if(!response.ok)throw new Error(Object.values(result.errors??{}).flat().join(' ')||result.message||'Unable to save signatories.');
                form.querySelector('[name=version]').value=result.data.version;
                ['prepared','approved'].forEach(role=>{form.querySelector(`[data-staff-position="${role}"]`).value=result.data[`${role}_by_position`]??'';});
                form.querySelector('[data-signatory-status]').textContent='Report signatories saved.';
                const card=form.closest('.signatory-campus-card');card.querySelector('.signatory-campus-heading small').textContent='Assigned report signatories';
                if(form.dataset.canEdit!=='true'){
                    form.querySelector('fieldset').disabled=true;
                    form.querySelectorAll('select').forEach(select=>{select.disabled=true;pickers.get(select)?.refresh();});
                    card.querySelector('.badge').textContent='View only';button.remove();
                }else{button.textContent='Save Changes';card.querySelector('.badge').textContent='Editable';}
                await Swal.fire({icon:'success',title:'Saved Successfully',text:result.message||'Report signatories saved.',confirmButtonText:'OK'});
            }catch(exception){error.textContent=exception.message||'Unable to save signatories. Please try again.';error.hidden=false;}
            finally{saving=false;button.disabled=false;form.removeAttribute('aria-busy');labels();}
        });
    });
}
