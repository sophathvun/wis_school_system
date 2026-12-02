import {setupStaffLocationSelect} from './helpers/staffBirthplaceSelect.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {Modal} from 'bootstrap';
import Swal from 'sweetalert2';

async function responseData(response){
    if(response.redirected||[401,419].includes(response.status))throw new Error('Your session expired. Refresh the page and sign in again.');
    const data=await response.json();
    if(!response.ok)throw new Error(Object.values(data.errors??{}).flat().join('\n')||data.message||'Unable to complete this action.');
    return data;
}
function initialize(root){
    const campusForm=root.querySelector('[data-signoff-campus-form]'),campus=campusForm.elements.campus_id;
    const saveForm=root.querySelector('[data-signoff-save]'),save=saveForm.querySelector('button[type="submit"],button:not([type])');
    const combos=new Map(),calendars=new Map();
    let busy=false,loadedCampus=campus.value;
    root.querySelectorAll('select').forEach(select=>{
        combos.set(select,setupStaffLocationSelect(select.form,select,{labelId:select.id+'Label',optionsId:select.id+'Options',locationLabel:select===campus?'Campus':'Staff'}));
        if(!select.dataset.signoffStaff)return;
        const role=select.dataset.signoffStaff;
        const sync=()=>{
            const option=select.selectedOptions[0];
            saveForm.elements[role+'_name'].value=option?.dataset.name??'';
            saveForm.elements[role+'_position'].value=option?.dataset.position??'';
        };
        select.addEventListener('change',sync);
        if(select.value)sync();
    });
    root.querySelectorAll('[data-premium-date-picker]').forEach(picker=>calendars.set(picker.querySelector('[data-premium-date-value]').name,initPremiumDatePicker(picker)));
    const lock=value=>{busy=value;save.disabled=value;root.setAttribute('aria-busy',String(value));combos.forEach(ui=>ui.toggle.disabled=value);};
    async function loadCampus(){
        if(busy)return;
        lock(true);calendars.forEach(calendar=>calendar.close());
        try{
            const url=new URL(root.dataset.loadUrl,location.href);url.search=new URLSearchParams(new FormData(campusForm)).toString();
            const data=await responseData(await fetch(url,{headers:{Accept:'application/json'}}));
            for(const role of ['prepared','approved']){
                const select=saveForm.elements[role+'_staff_id'];
                select.replaceChildren(new Option(data.settings[role+'_name']||'Select campus staff',''));
                data.staff.forEach(person=>{
                    const option=new Option(person.label,String(person.id));option.dataset.name=person.name;option.dataset.position=person.position??'';select.add(option);
                });
                combos.get(select).sync();
                saveForm.elements[role+'_name'].value=data.settings[role+'_name']??'';
                saveForm.elements[role+'_position'].value=data.settings[role+'_position']??'';
                calendars.get(role+'_date').setValue(data.settings[role+'_date']??'');
            }
            loadedCampus=String(data.campus_id);saveForm.elements.campus_id.value=loadedCampus;
        }catch(error){campus.value=loadedCampus;combos.get(campus).sync();await Swal.fire({icon:'error',title:'Unable to load settings',text:error.message});}
        finally{lock(false);}
    }
    campus.addEventListener('change',loadCampus);
    campusForm.addEventListener('submit',event=>{event.preventDefault();loadCampus();});
    saveForm.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;
        calendars.forEach(calendar=>calendar.sync());
        if(!saveForm.reportValidity())return;
        const payload=new FormData(saveForm);lock(true);
        try{
            const data=await responseData(await fetch(saveForm.action,{method:'POST',headers:{Accept:'application/json'},body:payload}));
            await Swal.fire({icon:'success',title:'Settings saved',text:data.message,confirmButtonText:'OK'});
            lock(false);
            const modal=root.closest('.modal');
            if(modal)Modal.getInstance(modal)?.hide();else location.assign(root.dataset.returnUrl);
        }catch(error){await Swal.fire({icon:'error',title:'Unable to save settings',text:error.message});}
        finally{lock(false);}
    });
    return {loadCampus,isBusy:()=>busy};
}
const standalone=document.querySelector('[data-signoff-settings]');
if(standalone)initialize(standalone);
let modalElement,settings,opening=false;
document.querySelectorAll('[data-signoff-open]').forEach(button=>button.addEventListener('click',async event=>{
    event.preventDefault();if(opening)return;opening=true;
    try{
        if(!modalElement){
            const url=new URL(button.href);url.searchParams.set('modal','1');
            const response=await fetch(url,{headers:{Accept:'text/html'}});
            if(!response.ok||response.redirected)throw new Error('Unable to open settings. Refresh the page and try again.');
            const html=await response.text();
            modalElement=document.createElement('div');modalElement.className='modal fade signoff-modal';modalElement.tabIndex=-1;modalElement.setAttribute('aria-label','Statistics Signature Settings');
            modalElement.innerHTML='<div class="modal-dialog modal-dialog-centered"><div class="modal-content"></div></div>';
            modalElement.querySelector('.modal-content').innerHTML=html;document.body.append(modalElement);
            settings=initialize(modalElement.querySelector('[data-signoff-settings]'));
            modalElement.addEventListener('hide.bs.modal',event=>{if(settings.isBusy())event.preventDefault();});
        }else await settings.loadCampus();
        Modal.getOrCreateInstance(modalElement,{focus:false}).show();
    }catch(error){await Swal.fire({icon:'error',title:'Statistics settings',text:error.message});}
    finally{opening=false;}
}));
