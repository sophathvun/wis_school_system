import Swal from 'sweetalert2';
import {setupWmiYearPicker} from './wmiYearPicker.js';
import {setupWmiCertificatePreview} from './wmiCertificatePreview.js';
import {setupWmiTemplateUpload} from './wmiTemplateUpload.js';
import {setupWmiTemplatePreview} from './wmiTemplatePreview.js';

export function setupWmiCertificateTemplates(){
    const certificates=document.querySelector('[data-wmi-certificates]');
    if(certificates){
        setupWmiCertificatePreview(certificates);
        certificates.querySelectorAll('[data-certificate-filter]').forEach(select=>{
            setupWmiYearPicker(select,select.dataset.certificateFilter,'ti-filter');
            select.addEventListener('change',()=>select.form.requestSubmit());
        });
        let printing=false;
        certificates.querySelectorAll('[data-wmi-certificate-export]').forEach(link=>link.addEventListener('click',async event=>{
            event.preventDefault();if(printing)return;printing=true;
            const print=link.dataset.wmiCertificateExport==='print';
            const preview=print?window.open('about:blank','_blank'):null;
            if(preview)preview.opener=null;
            Swal.fire({title:'Preparing certificates',text:'Please wait while certificate pages are generated.',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});
            try{
                const exportUrl=new URL(link.href);
                const filters=certificates.querySelector('[data-certificate-filters]');
                for(const key of ['wmi_year_id','award_type','grade_contest','campus_study','q']){
                    const value=new FormData(filters).get(key);
                    if(value)exportUrl.searchParams.set(key,value);else exportUrl.searchParams.delete(key);
                }
                const response=await fetch(exportUrl,{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                if(!response.ok){
                    const data=await response.json();throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to prepare certificates.');
                }
                const url=URL.createObjectURL(await response.blob());
                if(preview){preview.location.href=url;Swal.close();}
                else{
                    const download=document.createElement('a');download.href=url;download.download='WMI-Certificates.pdf';download.click();
                    await Swal.fire({icon:'success',title:'Certificates ready',text:'Your certificate PDF has been prepared for download.'});
                }
                setTimeout(()=>URL.revokeObjectURL(url),60000);
            }catch(error){preview?.close();await Swal.fire({icon:'error',title:'Certificates not prepared',text:error.message});}
            finally{printing=false;}
        }));
    }
    const root=document.querySelector('[data-wmi-certificate-settings]');if(!root)return;
    setupWmiTemplatePreview(root);
    const year=root.querySelector('[data-certificate-year]');
    if(year){setupWmiYearPicker(year,'WMI Year','ti-calendar');year.addEventListener('change',()=>year.form.requestSubmit());}
    root.querySelectorAll('[data-certificate-template-form]').forEach(form=>{
        setupWmiTemplateUpload(form);
        let busy=false;
        form.addEventListener('submit',async event=>{
            event.preventDefault();if(busy||!form.reportValidity())return;
            busy=true;form.dataset.uploadBusy='1';const button=form.querySelector('[type=submit]');button.disabled=true;
            Swal.fire({title:'Saving certificate template',allowOutsideClick:false,allowEscapeKey:false,showConfirmButton:false,didOpen:()=>Swal.showLoading()});
            try{
                const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data=await response.json();
                if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to save template.');
                await Swal.fire({icon:'success',title:'Certificate template saved',text:data.message});location.reload();
            }catch(error){await Swal.fire({icon:'error',title:'Template not saved',text:error.message});}
            finally{busy=false;delete form.dataset.uploadBusy;button.disabled=false;}
        });
    });
}
