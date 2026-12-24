import Swal from 'sweetalert2';

export function setupSettingsFeedback(settings) {
    if(!settings)return;
    settings.addEventListener('submit',async event=>{
        const form=event.target;
        if(event.defaultPrevented||form.tagName!=='FORM'||form.method.toLowerCase()!=='post')return;
        event.preventDefault();
        if(form.dataset.settingsSaving==='true'||!form.reportValidity())return;
        const body=new FormData(form),buttons=[...form.querySelectorAll('button[type="submit"],button:not([type])')];
        const states=buttons.map(button=>button.disabled);
        form.dataset.settingsSaving='true';form.setAttribute('aria-busy','true');buttons.forEach(button=>button.disabled=true);
        const modal=form.closest('.modal.show');
        const options={target:modal||document.body,heightAuto:false,
            background:document.documentElement.dataset.bsTheme==='dark'?'#1f2937':'#fff',
            color:document.documentElement.dataset.bsTheme==='dark'?'#f8fafc':'#1f2937',
            customClass:{container:'support-booking-alert-container',popup:'support-booking-alert'},confirmButtonColor:'var(--tblr-primary)'};
        const preventHide=event=>event.preventDefault();modal?.addEventListener('hide.bs.modal',preventHide);
        Swal.fire({...options,title:'Saving changes',text:'Please wait while your settings are saved.',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{
            const response=await fetch(form.action,{method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
            const data=await response.json().catch(()=>({message:'Unable to save your settings. Please try again.'}));
            if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save your settings.');
            const addingOption=form.matches('[data-policy-form], [data-relationship-form]')&&!body.get('option_id');
            if(addingOption){
                await Swal.fire({target:document.body,toast:true,position:'top-end',icon:'success',title:data.message||'Added successfully',
                    showConfirmButton:false,timer:2000,timerProgressBar:true,heightAuto:false,
                    background:options.background,color:options.color});
            }else{
                await Swal.fire({...options,icon:'success',title:'Saved successfully',text:data.message||'Your changes have been saved.',confirmButtonText:'Done',allowOutsideClick:false});
            }
            window.location.reload();
        }catch(error){
            await Swal.fire({...options,icon:'error',title:'Changes not saved',text:error.message||'Check your connection and try again.',confirmButtonText:'Review form'});
        }finally{
            delete form.dataset.settingsSaving;form.removeAttribute('aria-busy');buttons.forEach((button,index)=>button.disabled=states[index]);modal?.removeEventListener('hide.bs.modal',preventHide);
        }
    });
}
