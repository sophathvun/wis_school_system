const form=document.querySelector('[data-online-form]');
if(form){
    const source=form.querySelector('[name=student_source]');
    const sync=()=>{
        for(const kind of ['western','other'])form.querySelectorAll(`[data-${kind}]`).forEach(field=>{
            field.hidden=source.value!==kind;
            field.querySelectorAll('input,select').forEach(input=>{input.disabled=field.hidden;input.required=!field.hidden&&input.hasAttribute('data-required');});
        });
    };
    source.addEventListener('change',sync);sync();
    form.addEventListener('submit',()=>{const button=form.querySelector('[type=submit]');button.disabled=true;button.textContent='Submitting…';});
    window.addEventListener('pageshow',()=>{const button=form.querySelector('[type=submit]');button.disabled=false;button.innerHTML=location.pathname.includes('/application/')?'Resubmit for Review →':'Submit Application →';});
}
