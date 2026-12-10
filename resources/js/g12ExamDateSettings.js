import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {Modal} from 'bootstrap';
import Swal from 'sweetalert2';

async function responseData(response){
    if(response.redirected||[401,419].includes(response.status))throw new Error('Your session expired. Refresh the page and sign in again.');
    if(!response.headers.get('content-type')?.includes('application/json'))throw new Error('Unable to load exam date settings. Please try again.');
    const data=await response.json();
    if(!response.ok)throw new Error(Object.values(data.errors??{}).flat().join('\n')||data.message||'Unable to complete this action.');
    return data;
}

function initialize(root){
    const yearForm=root.querySelector('[data-exam-date-year-form]');
    const year=yearForm.elements.academic_year_id;
    const yearUi=setupStaffLocationSelect(yearForm,year,{labelId:'examDateYearLabel',optionsId:'examDateYearOptions',locationLabel:'Academic Year'});
    const form=root.querySelector('[data-exam-date-save]'),save=form.querySelector('[type="submit"]');
    const picker=initPremiumDatePicker(root.querySelector('[data-premium-date-picker]'));
    const error=root.querySelector('[data-exam-date-error]');
    let busy=false,loadedYear=year.value;
    const showError=message=>{error.textContent=message;error.classList.toggle('d-none',!message);};
    const lock=value=>{busy=value;save.disabled=value;yearUi.toggle.disabled=value;root.setAttribute('aria-busy',String(value));};
    async function loadYear(id=year.value){
        if(busy)return;
        lock(true);showError('');picker.close();yearUi.close();
        try{
            const url=new URL(root.dataset.loadUrl,location.href);url.searchParams.set('academic_year_id',id);
            const data=await responseData(await fetch(url,{headers:{Accept:'application/json'}}));
            loadedYear=String(data.academic_year_id);year.value=loadedYear;yearUi.sync();
            form.elements.academic_year_id.value=loadedYear;form.elements.version.value=data.version;
            root.querySelector('[data-exam-date-year-label]').textContent=data.academic_year;
            picker.setValue(data.exam_date);
        }catch(error){year.value=loadedYear;yearUi.sync();throw error;}
        finally{lock(false);}
    }
    const changeYear=async()=>{try{await loadYear();}catch(error){showError(error.message);}};
    year.addEventListener('change',changeYear);
    yearForm.addEventListener('submit',event=>{event.preventDefault();changeYear();});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;
        picker.sync();if(!form.reportValidity())return;
        const payload=new FormData(form);lock(true);showError('');picker.close();yearUi.close();
        try{
            const data=await responseData(await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:payload}));
            form.elements.version.value=data.version;
            lock(false);
            const modal=root.closest('.modal');if(modal)Modal.getInstance(modal)?.hide();
            await Swal.fire({icon:'success',title:'Exam date saved',text:data.message});
        }catch(error){showError(error.message);}
        finally{lock(false);}
    });
    return {loadYear,isBusy:()=>busy};
}

const standalone=document.querySelector('[data-g12-exam-date-settings]');
if(standalone)initialize(standalone);

let modalElement,settings,opening=false;
document.querySelectorAll('[data-exam-date-open]').forEach(button=>button.addEventListener('click',async event=>{
    event.preventDefault();if(opening)return;opening=true;button.setAttribute('aria-busy','true');
    try{
        const url=new URL(button.href,location.href);
        if(!modalElement){
            url.searchParams.set('modal','1');
            const response=await fetch(url,{headers:{Accept:'text/html'}});
            if(!response.ok||response.redirected)throw new Error('Unable to open exam date settings. Refresh the page and try again.');
            const html=await response.text();
            modalElement=document.createElement('div');modalElement.className='modal fade exam-date-modal';modalElement.tabIndex=-1;
            modalElement.setAttribute('aria-labelledby','g12ExamDateSettingsTitle');
            modalElement.innerHTML='<div class="modal-dialog modal-dialog-centered"><div class="modal-content"></div></div>';
            modalElement.querySelector('.modal-content').innerHTML=html;document.body.append(modalElement);
            settings=initialize(modalElement.querySelector('[data-g12-exam-date-settings]'));
            modalElement.addEventListener('hide.bs.modal',event=>{if(settings.isBusy())event.preventDefault();});
        }else await settings.loadYear(url.searchParams.get('academic_year_id'));
        Modal.getOrCreateInstance(modalElement).show();
    }catch(error){await Swal.fire({icon:'error',title:'Exam Date Settings',text:error.message});}
    finally{opening=false;button.removeAttribute('aria-busy');}
}));
