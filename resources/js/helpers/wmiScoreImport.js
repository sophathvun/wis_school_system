import {setupWmiYearPicker} from './wmiYearPicker.js';
import Swal from 'sweetalert2';

export function setupWmiScoreImport(){
    const importForm=document.querySelector('[data-score-import-form]');
    if(importForm){
        setupWmiYearPicker(importForm.elements.wmi_year_id,'WMI Year','ti-calendar');
        let importing=false;
        const importModal=importForm.closest('.modal');
        importModal.addEventListener('hide.bs.modal',event=>{if(importing)event.preventDefault();});
        importForm.addEventListener('submit',async event=>{
            event.preventDefault();if(importing||!importForm.reportValidity())return;
            importing=true;const button=importForm.querySelector('[type="submit"]');button.disabled=true;
            const options={target:importModal,heightAuto:false,confirmButtonColor:'var(--tblr-primary)'};
            Swal.fire({...options,title:'Importing results',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});
            try{
                const response=await fetch(importForm.action,{method:'POST',body:new FormData(importForm),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Import failed.');
                await Swal.fire({...options,icon:'success',title:'Results imported',text:data.message});location.reload();
            }catch(error){await Swal.fire({...options,icon:'error',title:'Results not imported',text:error.message});}
            finally{importing=false;button.disabled=false;}
        });
    }
}
