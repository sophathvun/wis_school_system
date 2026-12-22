import Swal from 'sweetalert2';

export function setupWmiConfirmationContact(){
    document.querySelectorAll('[data-confirmation-contact]').forEach(form=>{
        const select=form.elements.method;let busy=false;
        form.addEventListener('submit',event=>event.preventDefault());
        select.addEventListener('change',async()=>{
            if(busy||!select.value)return;busy=true;select.disabled=true;
            const theme={heightAuto:false,confirmButtonColor:'var(--tblr-primary)',...(document.documentElement.dataset.bsTheme==='dark'?{background:'#1f2937',color:'#f8fafc'}:{})};
            Swal.fire({...theme,title:'Saving confirmation contact',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
            try{
                const response=await fetch(form.action,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify({method:select.value})});
                const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save confirmation contact.');
                const wrapper=document.createElement('div');wrapper.className='mt-2';const badge=document.createElement('span');badge.className='badge wmi-confirmation-contact-badge';badge.textContent=data.label;wrapper.append(badge);
                for(const text of [`by: ${data.recorded_by}`,data.recorded_at]){const line=document.createElement('div');line.className='wmi-confirmation-contact-meta';line.textContent=text;wrapper.append(line);}
                form.replaceWith(wrapper);
                await Swal.fire({...theme,icon:'success',title:'Confirmation contact saved',text:data.message,timer:1600,showConfirmButton:false});
            }catch(error){select.value='';select.disabled=false;await Swal.fire({...theme,icon:'error',title:'Confirmation contact not saved',text:error.message});}
            finally{busy=false;}
        });
    });
}
