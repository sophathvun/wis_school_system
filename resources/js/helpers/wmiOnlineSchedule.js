import {initPremiumDatePicker} from '../premiumDatePicker.js';
import {setupWmiTimePickers} from './wmiTimePicker.js';

export function setupWmiOnlineSchedule() {
    const form=document.querySelector('[data-wmi-online-settings]');
    if(!form)return;
    form.querySelectorAll('[data-premium-date-picker]').forEach(initPremiumDatePicker);
    setupWmiTimePickers(form);
    const sync=()=>{
        form.querySelectorAll('[data-online-schedule]').forEach(root=>{
            const date=root.querySelector('[data-premium-date-value]');
            const dateInput=root.querySelector('[data-premium-date-input]');
            const time=root.querySelector('[data-time-value]');
            const timeInput=root.querySelector('[data-time-display]');
            dateInput.required=Boolean(timeInput.value.trim());
            timeInput.required=Boolean(dateInput.value.trim());
            root.querySelector('[data-online-datetime]').value=date.value&&time.value?`${date.value}T${time.value}`:'';
        });
    };
    form.addEventListener('input',sync);
    form.addEventListener('change',sync);
    form.addEventListener('submit',event=>{
        sync();
        if(!form.reportValidity())event.preventDefault();
    });
    const drop=form.querySelector('[data-payment-drop]');
    if(drop){
        const input=drop.querySelector('[data-payment-file]');
        const image=drop.querySelector('[data-payment-image]');
        const preview=drop.querySelector('[data-payment-preview]');
        const error=drop.querySelector('[data-payment-error]');
        const savedUrl=image.getAttribute('src');let objectUrl;
        const showFile=()=>{
            if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}
            const file=input.files[0];error.hidden=true;input.setCustomValidity('');
            if(!file){preview.hidden=!savedUrl;if(savedUrl)image.src=savedUrl;return;}
            if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024){
                error.textContent='Choose a JPG, PNG or WebP image up to 5 MB.';error.hidden=false;
                input.value='';preview.hidden=!savedUrl;if(savedUrl)image.src=savedUrl;return;
            }
            objectUrl=URL.createObjectURL(file);image.src=objectUrl;preview.hidden=false;
            drop.querySelector('[data-payment-filename]').textContent=file.name;
        };
        input.addEventListener('change',showFile);
        for(const event of ['dragenter','dragover'])drop.addEventListener(event,e=>{e.preventDefault();if(!input.disabled&&!input.closest('fieldset')?.disabled)drop.classList.add('is-dragging');});
        for(const event of ['dragleave','drop'])drop.addEventListener(event,e=>{e.preventDefault();drop.classList.remove('is-dragging');});
        drop.addEventListener('drop',event=>{
            if(input.disabled||input.closest('fieldset')?.disabled)return;
            const file=event.dataTransfer.files[0];if(!file)return;
            const transfer=new DataTransfer();transfer.items.add(file);input.files=transfer.files;showFile();
        });
    }
    sync();
}
