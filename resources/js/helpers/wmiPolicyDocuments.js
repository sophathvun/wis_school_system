import Swal from 'sweetalert2';
import {setupWmiYearPicker} from './wmiYearPicker.js';
export function setupWmiPolicyDocuments(){
    const root=document.querySelector('[data-wmi-policies]');if(!root)return;
    const filters=root.querySelector('[data-policy-filters]'),editor=root.querySelector('[data-policy-editor]');let dirty=false;
    const guard=async()=>!dirty||(await Swal.fire({title:'Discard unsaved changes?',icon:'warning',showCancelButton:true,confirmButtonText:'Discard changes'})).isConfirmed;
    root.querySelectorAll('[data-policy-picker]').forEach(select=>{
        const picker=setupWmiYearPicker(select,select.dataset.policyPicker,'ti-file-description');let previous=select.value;
        select.addEventListener('change',async()=>{if(!await guard()){select.value=previous;picker.sync();return;}dirty=false;
            if(select.name!=='document_id')filters.elements.document_id.disabled=true;
            if(select.name==='wmi_year_id'&&filters.elements.wmi_exam_center_id)filters.elements.wmi_exam_center_id.disabled=true;
            filters.requestSubmit();
        });
    });
    editor?.addEventListener('input',()=>dirty=true);editor?.addEventListener('submit',()=>dirty=false);
    root.querySelectorAll('[data-policy-transition]').forEach(form=>form.addEventListener('submit',async event=>{
        event.preventDefault();if(dirty){Swal.fire({icon:'info',title:'Save your draft first'});return;}
        if((await Swal.fire({title:form.dataset.policyTransition,icon:'question',showCancelButton:true,confirmButtonText:'Continue'})).isConfirmed){dirty=false;form.submit();}
    }));
    root.querySelectorAll('[data-policy-report]').forEach(link=>link.addEventListener('click',event=>{if(dirty){event.preventDefault();Swal.fire({icon:'info',title:'Save your draft first',text:'Print and PDF use the saved document.'});}}));
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    const success=root.querySelector('[data-policy-success]');if(success)Swal.fire({toast:true,position:'top-end',icon:'success',titleText:success.dataset.policySuccess,showConfirmButton:false,showCloseButton:true,timer:3500,timerProgressBar:true});
}
