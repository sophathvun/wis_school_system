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
    sync();
}
