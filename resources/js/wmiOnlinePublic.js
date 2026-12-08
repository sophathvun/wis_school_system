const form=document.querySelector('[data-online-form]');
if(form){
    const birthDisplay=form.querySelector('#birth-date');
    const birthValue=form.elements.date_of_birth;
    const birthCalendar=form.querySelector('[data-birth-calendar]');
    const birthToggle=form.querySelector('[data-birth-calendar-toggle]');
    const months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const renderBirth=()=>{
        const match=/^(\d{4})-(\d{2})-(\d{2})$/.exec(birthValue.value);
        birthDisplay.value=match?`${match[3]}-${months[Number(match[2])-1]}-${match[1]}`:'';
        birthCalendar.value=birthValue.value;birthDisplay.setCustomValidity('');
    };
    const parseBirth=()=>{
        const match=/^(\d{1,2})-([a-z]{3})-(\d{4})$/i.exec(birthDisplay.value.trim());
        const month=match?months.findIndex(value=>value.toLowerCase()===match[2].toLowerCase()):-1;
        const iso=match&&month>=0?`${match[3]}-${String(month+1).padStart(2,'0')}-${match[1].padStart(2,'0')}`:'';
        const date=iso?new Date(`${iso}T12:00:00`):null;
        const valid=date&&date.getFullYear()===Number(match[3])&&date.getMonth()===month&&date.getDate()===Number(match[1])&&iso<=birthCalendar.max;
        birthValue.value=valid?iso:'';birthCalendar.value=birthValue.value;
        birthDisplay.setCustomValidity(!birthDisplay.value?'':valid?'':'Enter a valid birth date as DD-MMM-YYYY, for example 12-Sep-2020.');
    };
    birthDisplay.addEventListener('input',parseBirth);
    birthDisplay.addEventListener('change',()=>{parseBirth();if(birthValue.value)renderBirth();});
    birthCalendar.addEventListener('change',()=>{birthValue.value=birthCalendar.value;renderBirth();});
    birthToggle.addEventListener('click',()=>{if(birthCalendar.disabled)return;if(birthCalendar.showPicker)birthCalendar.showPicker();else birthCalendar.focus();});
    renderBirth();
    const source=form.querySelector('[name=student_source]');
    const code=form.querySelector('#student-code');
    const message=form.querySelector('#student-lookup-message');
    const summary=form.querySelector('#student-summary');
    const photo=summary.querySelector('[data-student-photo]');
    const placeholder=summary.querySelector('[data-student-placeholder]');
    const fitSummary=()=>{
        if(summary.hidden)return;
        for(const [selector,size] of [['[data-student-name]',13],['[data-student-placement]',11]]){
            const line=summary.querySelector(selector);line.style.fontSize=`${size}px`;
            if(line.scrollWidth>line.clientWidth&&line.clientWidth)line.style.fontSize=`${size*line.clientWidth/line.scrollWidth}px`;
        }
    };
    new ResizeObserver(fitSummary).observe(summary);
    photo.addEventListener('error',()=>{photo.hidden=true;placeholder.hidden=false;});
    const showSummary=student=>{
        summary.querySelector('[data-student-id]').textContent=`Student ID: ${student.student_code}`;
        summary.querySelector('[data-student-name]').textContent=student.student_name||'-';
        summary.querySelector('[data-student-placement]').textContent=[student.academic_year||'-',student.campus_study||'-',student.grade_group||student.current_grade||'-'].join(' | ');
        photo.hidden=!student.photo_url;placeholder.hidden=Boolean(student.photo_url);
        if(student.photo_url)photo.src=student.photo_url;else photo.removeAttribute('src');
        summary.hidden=false;fitSummary();
    };
    const profileFields=['campus_id','student_name','student_name_kh','date_of_birth','gender','current_grade'];
    let timer,request,version=0,verifiedCode='';
    const notify=(text,state='')=>{
        message.textContent=text;message.hidden=!text;
        message.dataset.state=state;
        code.setAttribute('aria-invalid',state==='error'?'true':'false');
    };
    const clearProfile=()=>{
        verifiedCode='';summary.hidden=true;photo.removeAttribute('src');
        for(const name of profileFields)form.elements[name].value='';renderBirth();
    };
    const lookup=async()=>{
        clearTimeout(timer);request?.abort();const current=++version;
        if(source.value!=='western'||!code.value){notify('');return;}
        clearProfile();notify('Looking up student...','loading');
        request=new AbortController();
        try{
            const response=await fetch(form.dataset.lookupUrl,{
                method:'POST',credentials:'same-origin',signal:request.signal,
                headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value},
                body:JSON.stringify({student_code:code.value,private_token:form.elements.private_token.value}),
            });
            const result=await response.json();
            if(current!==version||source.value!=='western')return;
            if(!response.ok){
                notify(response.status===429?'Too many lookups. Please wait one minute and try again.':response.status===422?'No matching student found. Please check your Student ID or contact the WMI team.':result.message||'Unable to look up this student. Please try again.','error');return;
            }
            for(const name of profileFields)form.elements[name].value=result.student[name]??'';
            renderBirth();showSummary(result.student);verifiedCode=code.value;notify('Student found. Your information has been filled automatically.','success');
        }catch(error){if(error.name!=='AbortError'&&current===version)notify('Unable to look up this student. Please check your connection and try again.','error');}
    };
    const sync=()=>{
        for(const kind of ['western','other'])form.querySelectorAll(`[data-${kind}]`).forEach(field=>{
            field.hidden=source.value!==kind;
            field.querySelectorAll('input,select').forEach(input=>{input.disabled=field.hidden;input.required=!field.hidden&&input.hasAttribute('data-required');});
        });
        // Canonical Western details are submitted and checked again by the server.
        for(const name of ['student_name','student_name_kh','current_grade','date_of_birth'])form.elements[name].readOnly=source.value==='western';
        for(const name of ['campus_id','gender']){
            const select=form.elements[name];select.classList.toggle('online-auto-filled',source.value==='western');
            select.setAttribute('aria-readonly',source.value==='western'?'true':'false');
        }
        birthDisplay.readOnly=source.value==='western';birthCalendar.disabled=source.value==='western';birthToggle.hidden=source.value==='western';
        notify('');
    };
    source.addEventListener('change',()=>{request?.abort();clearTimeout(timer);version++;clearProfile();sync();if(source.value==='western')lookup();});sync();
    code.addEventListener('input',()=>{
        code.value=code.value.replace(/[^0-9]/g,'');clearTimeout(timer);request?.abort();version++;clearProfile();notify('');
        if(code.value)timer=setTimeout(lookup,650);
    });
    code.addEventListener('change',()=>{if(code.value!==verifiedCode)lookup();});
    if(source.value==='western'&&code.value)lookup();
    const phone=form.querySelector('#phone');
    const telegram=form.querySelector('#telegram');
    const samePhone=form.querySelector('#telegram-same');
    const formatPhone=value=>{
        let digits=value.replace(/\D/g,'');
        if(digits.startsWith('00855'))digits='0'+digits.slice(5);
        else if(digits.startsWith('855'))digits='0'+digits.slice(3);
        digits=digits.slice(0,10);
        return [digits.slice(0,3),digits.slice(3,6),digits.slice(6)].filter(Boolean).join(' ');
    };
    const syncTelegram=()=>{
        telegram.readOnly=samePhone.checked;
        if(samePhone.checked)telegram.value=phone.value;
    };
    for(const input of [phone,telegram]){
        input.value=formatPhone(input.value);
        input.addEventListener('input',()=>{
            const digitsBefore=input.value.slice(0,input.selectionStart).replace(/\D/g,'').length;
            input.value=formatPhone(input.value);
            let cursor=0,count=0;
            while(cursor<input.value.length&&count<digitsBefore){if(/\d/.test(input.value[cursor]))count++;cursor++;}
            input.setSelectionRange(cursor,cursor);
            if(input===phone)syncTelegram();
        });
    }
    samePhone.checked=Boolean(phone.value)&&phone.value===telegram.value;
    samePhone.addEventListener('change',syncTelegram);syncTelegram();
    form.addEventListener('submit',event=>{if(source.value==='western'&&verifiedCode!==code.value){event.preventDefault();notify('Please enter a valid Student ID and wait for your information to load.','error');code.focus();return;}const button=form.querySelector('[type=submit]');button.disabled=true;button.textContent='Submitting…';});
    window.addEventListener('pageshow',()=>{const button=form.querySelector('[type=submit]');button.disabled=false;button.innerHTML=location.pathname.includes('/application/')?'Resubmit for Review →':'Submit Application →';});
}

const paymentDialog=document.querySelector('[data-payment-dialog]');
if(paymentDialog){
    document.querySelector('[data-payment-open]')?.addEventListener('click',()=>paymentDialog.showModal());
    paymentDialog.querySelector('[data-payment-close]').addEventListener('click',()=>paymentDialog.close());
    paymentDialog.addEventListener('click',event=>{if(event.target===paymentDialog){const rect=paymentDialog.getBoundingClientRect();if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)paymentDialog.close();}});
}
