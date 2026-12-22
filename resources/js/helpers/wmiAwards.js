import Swal from 'sweetalert2';

export function setupWmiAwards(){
    const root=document.querySelector('[data-wmi-awards]');if(!root)return;
    const element=root.querySelector('#wmiAwardModal'),modal=bootstrap.Modal.getOrCreateInstance(element),form=element.querySelector('form');
    const toggle=form.querySelector('[data-award-form-status]');let editing=null,busy=false;
    const theme=()=>({heightAuto:false,customClass:{container:'wmi-scoring-alert'},confirmButtonColor:'var(--tblr-primary)',...(document.documentElement.dataset.bsTheme==='dark'?{background:'#1f2937',color:'#f8fafc'}:{})});
    const request=async(url,method,body)=>{
        const response=await fetch(url,{method,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':form.elements._token.value,'X-Requested-With':'XMLHttpRequest'},body:body===undefined?undefined:JSON.stringify(body)});
        const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save award.');return data;
    };
    const status=(button,active)=>{button.classList.toggle('is-active',active);button.setAttribute('aria-pressed',String(active));button.querySelector('.status-toggle-label').textContent=active?'ON':'OFF';};
    const float=()=>form.querySelectorAll('.wmi-modal-field').forEach(field=>field.classList.toggle('wmi-has-value',field.querySelector('input').value!==''));
    const open=record=>{
        if(busy)return;editing=record?.id??null;form.reset();form.elements.name.value=record?.name??'';form.elements.discount.value=record?.discount??'0';form.elements.sort_order.value=record?.sort_order??'1';status(toggle,record?.status??true);float();
        element.querySelector('.modal-title').textContent=editing?'Edit Award':'Add Award';form.querySelector('[type=submit]').textContent=editing?'Update Award':'Save Award';modal.show();
    };
    root.querySelector('[data-award-new]').addEventListener('click',()=>open());
    root.querySelectorAll('[data-award-edit]').forEach(button=>button.addEventListener('click',()=>open(JSON.parse(button.dataset.record))));
    toggle.addEventListener('click',()=>status(toggle,toggle.getAttribute('aria-pressed')!=='true'));form.addEventListener('input',float);
    element.addEventListener('shown.bs.modal',()=>form.elements.name.focus());element.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy||!form.reportValidity())return;busy=true;const save=form.querySelector('[type=submit]');save.disabled=true;
        try{
            const data=await request(root.dataset.url+(editing?`/${editing}`:''),editing?'PUT':'POST',{name:form.elements.name.value.trim(),discount:form.elements.discount.value,sort_order:form.elements.sort_order.value,status:toggle.getAttribute('aria-pressed')==='true'});
            busy=false;modal.hide();await Swal.fire({...theme(),icon:'success',title:editing?'Award updated':'Award added',text:data.message});location.reload();
        }catch(error){await Swal.fire({...theme(),icon:'error',title:'Award not saved',text:error.message});}
        finally{busy=false;save.disabled=false;}
    });
    root.querySelectorAll('[data-award-status]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy)return;busy=true;button.disabled=true;
        try{
            const data=await request(`${root.dataset.url}/${button.dataset.id}/status`,'PATCH',{status:button.getAttribute('aria-pressed')!=='true'});status(button,data.status);
            const edit=button.closest('tr').querySelector('[data-award-edit]'),record=JSON.parse(edit.dataset.record);record.status=data.status;edit.dataset.record=JSON.stringify(record);
            await Swal.fire({...theme(),icon:'success',title:'Status updated',text:data.message,timer:1400,showConfirmButton:false});
        }catch(error){await Swal.fire({...theme(),icon:'error',title:'Status update failed',text:error.message});}
        finally{busy=false;button.disabled=false;}
    }));
    root.querySelectorAll('[data-award-delete]').forEach(button=>button.addEventListener('click',async()=>{
        if(busy)return;busy=true;
        try{
            const answer=await Swal.fire({...theme(),icon:'warning',title:'Delete award?',text:`Delete ${button.dataset.name}?`,showCancelButton:true,confirmButtonText:'Delete',reverseButtons:true});if(!answer.isConfirmed)return;
            button.disabled=true;const data=await request(`${root.dataset.url}/${button.dataset.id}`,'DELETE');await Swal.fire({...theme(),icon:'success',title:'Award deleted',text:data.message});location.reload();
        }catch(error){await Swal.fire({...theme(),icon:'error',title:'Award not deleted',text:error.message});}
        finally{busy=false;button.disabled=false;}
    }));
    root.querySelector('[data-pagination-per-page]').addEventListener('change',event=>{const url=new URL(location.href);url.searchParams.set('per_page',event.target.value);url.searchParams.delete('page');location.assign(url);});
    root.querySelector('[data-pagination-goto]').addEventListener('change',event=>{const url=new URL(location.href);url.searchParams.set('page',Math.max(1,Math.min(Number(event.target.max),Number(event.target.value)||1)));location.assign(url);});
}
