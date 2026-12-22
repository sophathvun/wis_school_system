import Swal from 'sweetalert2';

export function setupWmiTopScorers(){
    const form=document.querySelector('[data-top-scorers-form]');if(!form)return;
    const modal=form.closest('.modal'),search=form.querySelector('[data-top-scorer-search]'),options=Array.from(form.querySelectorAll('[data-top-scorer-option]'));let busy=false;
    const sync=()=>{
        let visible=0;const query=search.value.trim().toLocaleLowerCase();
        options.forEach(option=>{option.hidden=!option.textContent.toLocaleLowerCase().includes(query);if(!option.hidden)visible++;});
        search.closest('.wmi-modal-field').classList.toggle('wmi-has-value',search.value!=='');
        form.querySelector('[data-top-scorer-empty]').hidden=visible>0;
        form.querySelector('[data-top-scorer-count]').textContent=`${form.querySelectorAll('input[type=checkbox]:checked').length} selected`;
    };
    search.addEventListener('input',sync);form.addEventListener('change',sync);
    modal.addEventListener('show.bs.modal',()=>{form.reset();search.value='';sync();});
    modal.addEventListener('shown.bs.modal',()=>search.focus());
    modal.addEventListener('hide.bs.modal',event=>{if(busy)event.preventDefault();});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;busy=true;const button=form.querySelector('[type=submit]');button.disabled=true;
        const theme={target:modal,heightAuto:false,customClass:{container:'wmi-scoring-alert'},confirmButtonColor:'var(--tblr-primary)'};
        Swal.fire({...theme,title:'Saving selection',showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        try{
            const response=await fetch(form.action,{method:'PUT',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify({students:Array.from(form.querySelectorAll('input[type=checkbox]:checked'),input=>Number(input.value))})});
            const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save selection.');
            await Swal.fire({...theme,icon:'success',title:'Top Scorers saved',text:data.message});location.reload();
        }catch(error){await Swal.fire({...theme,icon:'error',title:'Selection not saved',text:error.message});}
        finally{busy=false;button.disabled=false;}
    });
    sync();
}
