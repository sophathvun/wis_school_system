import Swal from 'sweetalert2';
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
            renderBirth();showSummary(result.student);refreshFieldErrors();verifiedCode=code.value;notify('Student found. Your information has been filled automatically.','success');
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
    const receipt=form.querySelector('#payment-slip');
    const receiptDrop=form.querySelector('[data-receipt-drop]');
    const receiptPreview=form.querySelector('[data-receipt-preview]');
    const receiptImage=form.querySelector('[data-receipt-image]');
    const receiptError=form.querySelector('#receipt-error');
    const checkPanel=form.querySelector('[data-receipt-check]');
    const checkMessage=form.querySelector('[data-receipt-check-message]');
    const checkActions=form.querySelector('[data-receipt-check-actions]');
    const manualValue=form.elements.receipt_manual_review;
    let receiptUrl,checkRequest,receiptVersion=0,checkingReceipt=false;
    const showReceiptReview=message=>{
        checkingReceipt=false;checkPanel.hidden=false;checkPanel.dataset.state='warning';checkMessage.textContent=message;checkActions.hidden=false;
        receipt.setCustomValidity('Upload a clearer receipt or choose Submit for accountant review.');
    };
    const checkReceipt=async(file,version)=>{
        checkingReceipt=true;checkPanel.hidden=false;checkPanel.dataset.state='loading';checkActions.hidden=true;
        checkMessage.textContent='Checking your payment receipt...';
        checkRequest=new AbortController();
        const body=new FormData();body.append('receipt',file);body.append('private_token',form.elements.private_token.value);
        try{
            const response=await fetch(form.dataset.receiptCheckUrl,{method:'POST',credentials:'same-origin',signal:checkRequest.signal,headers:{Accept:'application/json','X-CSRF-TOKEN':form.elements._token.value},body});
            const result=await response.json();if(version!==receiptVersion)return;
            if(!response.ok){showReceiptReview('We could not check this file. Upload another receipt or submit it for accountant review.');return;}
            checkingReceipt=false;checkMessage.textContent=result.message;
            if(result.status==='blocked_personal_photo'){
                receipt.value='';manualValue.value='0';receiptPreview.hidden=true;receiptImage.hidden=true;receiptImage.removeAttribute('src');
                if(receiptUrl){URL.revokeObjectURL(receiptUrl);receiptUrl=null;}
                checkPanel.dataset.state='warning';checkActions.hidden=true;
                receiptError.textContent='Please upload a bank transfer receipt instead of a personal photo.';receiptError.hidden=false;
                Swal.fire({icon:'error',title:'Bank Transfer Receipt Required',text:result.message,confirmButtonText:'Choose another image',confirmButtonColor:'#326bc3'}).then(answer=>{if(answer.isConfirmed)receipt.click();});
                return;
            }
            if(result.manual_review_required){showReceiptReview(result.message);return;}
            checkPanel.dataset.state='success';checkActions.hidden=true;receipt.setCustomValidity('');refreshFieldError(receipt);
        }catch(error){if(error.name!=='AbortError'&&version===receiptVersion)showReceiptReview('The receipt check is unavailable. Upload another receipt or submit it for accountant review.');}
    };
    form.querySelector('[data-receipt-replace]').addEventListener('click',()=>receipt.click());
    form.querySelector('[data-receipt-manual]').addEventListener('click',()=>{
        manualValue.value='1';receipt.setCustomValidity('');checkPanel.dataset.state='manual';checkActions.hidden=true;
        checkMessage.textContent='Selected for accountant review. Complete the form and submit your application below. Payment is not yet verified.';
    });
    const previewReceipt=()=>{
        checkRequest?.abort();receiptVersion++;checkingReceipt=false;manualValue.value='0';checkPanel.hidden=true;checkActions.hidden=true;
        if(receiptUrl){URL.revokeObjectURL(receiptUrl);receiptUrl=null;}
        receiptError.hidden=true;receiptPreview.hidden=true;receiptImage.hidden=true;receiptImage.removeAttribute('src');
        receipt.setCustomValidity('');receipt.setAttribute('aria-invalid','false');
        const file=receipt.files[0];if(!file)return;
        if(!['image/jpeg','image/png','image/webp','application/pdf'].includes(file.type)||file.size>10*1024*1024){
            receipt.value='';receiptError.textContent='Choose a JPG, PNG, WebP or PDF file up to 10 MB.';receiptError.hidden=false;receipt.setAttribute('aria-invalid','true');return;
        }
        form.querySelector('[data-receipt-name]').textContent=file.name;receiptPreview.hidden=false;
        if(file.type.startsWith('image/')){receiptUrl=URL.createObjectURL(file);receiptImage.src=receiptUrl;receiptImage.hidden=false;}
        checkReceipt(file,receiptVersion);
    };
    receipt.addEventListener('click',event=>event.stopPropagation());
    receiptDrop.addEventListener('click',()=>receipt.click());
    receiptDrop.addEventListener('keydown',event=>{if(['Enter',' '].includes(event.key)){event.preventDefault();receipt.click();}});
    receipt.addEventListener('invalid',()=>{if(!receipt.files.length){receiptError.textContent='Please upload your payment slip.';receiptError.hidden=false;receiptDrop.focus();}else checkPanel.scrollIntoView({block:'center',behavior:'smooth'});});
    document.addEventListener('paste',event=>{
        if(event.defaultPrevented||event.target.closest('input:not([type=file]),textarea,[contenteditable=true]')||!receiptDrop.getClientRects().length)return;
        const file=[...(event.clipboardData?.files||[])].find(file=>file.type.startsWith('image/'))
            ||[...(event.clipboardData?.items||[])].find(item=>item.kind==='file'&&item.type.startsWith('image/'))?.getAsFile();
        if(!file)return;event.preventDefault();const transfer=new DataTransfer();transfer.items.add(file);receipt.files=transfer.files;previewReceipt();
    });
    receipt.addEventListener('change',previewReceipt);
    for(const type of ['dragenter','dragover'])receiptDrop.addEventListener(type,event=>{event.preventDefault();receiptDrop.classList.add('is-dragging');});
    for(const type of ['dragleave','drop'])receiptDrop.addEventListener(type,event=>{event.preventDefault();receiptDrop.classList.remove('is-dragging');});
    receiptDrop.addEventListener('drop',event=>{const file=event.dataTransfer.files[0];if(!file)return;const transfer=new DataTransfer();transfer.items.add(file);receipt.files=transfer.files;previewReceipt();});
    const email=form.querySelector('#email');
    const emailError=form.querySelector('#email-error');
    const validateEmail=()=>{
        const value=email.value.trim();
        const valid=!value||(/^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/.test(value)&&!email.validity.typeMismatch);
        email.setCustomValidity(valid?'':'Enter a complete email address, for example name@example.com.');
        email.setAttribute('aria-invalid',valid?'false':'true');emailError.hidden=valid;
        form.querySelector('[data-email-valid]').hidden=!(valid&&value);
        return valid;
    };
    email.addEventListener('input',validateEmail);
    email.addEventListener('blur',()=>{email.value=email.value.trim();validateEmail();});
    email.addEventListener('invalid',()=>{validateEmail();});
    validateEmail();
    // Replace device-specific validation bubbles with one summary and inline errors.
    form.noValidate=true;
    let attemptedSubmit=false,errorCounter=0;
    const controls=()=>[...form.querySelectorAll('input,select,textarea')].filter(input=>!input.disabled&&input.type!=='hidden'&&!input.closest('[hidden]')&&!input.matches('[data-birth-calendar]'));
    const fieldLabel=input=>{
        if(input.name==='consent')return 'Information confirmation';
        return (form.querySelector(`label[for="${input.id}"]`)?.textContent||input.closest('.online-field')?.querySelector('label')?.textContent||input.name||'This field').replace(/\*/g,'').trim();
    };
    const fieldMessage=input=>{
        if(input.disabled||input.closest('[hidden]'))return '';
        const blank=input.type==='checkbox'?!input.checked:input.type==='file'?!input.files.length:!input.value.trim();
        if(input.required&&blank)return input.name==='consent'?'Please confirm that the information is correct.':`Please complete ${fieldLabel(input)}.`;
        return input.validity.valid?'':input.validationMessage||`Please check ${fieldLabel(input)}.`;
    };
    const renderFieldError=(input,message)=>{
        let box=input===email?emailError:input===receipt?receiptError:input._onlineFieldError;
        if(!box&&message){
            box=document.createElement('div');box.className='online-field-error';box.setAttribute('role','alert');box.id=`online-field-error-${++errorCounter}`;
            (input.closest('.online-field')||input.closest('.online-consent')||input.parentElement).append(box);input._onlineFieldError=box;
            input.setAttribute('aria-describedby',[input.getAttribute('aria-describedby'),box.id].filter(Boolean).join(' '));
        }
        if(box){if(message)box.textContent=message;box.hidden=!message;}
        input.classList.toggle('online-input-error',Boolean(message));
        input.setAttribute('aria-invalid',message?'true':'false');
        if(input===receipt)receiptDrop.classList.toggle('online-input-error',Boolean(message));
        if(input.name==='consent')input.closest('.online-consent').classList.toggle('online-consent-error',Boolean(message));
    };
    const refreshFieldError=input=>{if(attemptedSubmit)renderFieldError(input,fieldMessage(input));};
    const refreshFieldErrors=()=>{
        for(const input of form.querySelectorAll('input,select,textarea'))if(input.classList.contains('online-input-error'))refreshFieldError(input);
    };
    form.addEventListener('input',event=>{if(event.target.matches('input,select,textarea'))refreshFieldError(event.target);});
    form.addEventListener('change',()=>{refreshFieldErrors();if(attemptedSubmit)for(const input of controls())if(input.required)refreshFieldError(input);});
    form.addEventListener('click',event=>{if(event.target.closest('[data-receipt-manual]'))refreshFieldError(receipt);});
    const validateApplication=()=>{
        attemptedSubmit=true;const invalid=[];
        for(const input of controls()){
            const message=fieldMessage(input);renderFieldError(input,message);
            if(message)invalid.push({input,message,label:fieldLabel(input)});
        }
        if(!invalid.length)return true;
        const summary=document.createElement('div');summary.className='online-validation-summary';
        const description=document.createElement('p');description.textContent='Please complete or correct the following fields:';summary.append(description);
        const list=document.createElement('ul');
        for(const entry of invalid){const item=document.createElement('li');item.textContent=entry.label;list.append(item);}summary.append(list);
        Swal.fire({icon:'warning',title:'Please Complete Required Fields',html:summary,confirmButtonText:'Fill in the fields',confirmButtonColor:'#326bc3'}).then(()=>{
            const target=invalid[0].input===receipt?receiptDrop:invalid[0].input;
            target.scrollIntoView({block:'center',behavior:'smooth'});target.focus({preventScroll:true});
        });
        return false;
    };
    form.addEventListener('submit',event=>{if(!validateApplication()){event.preventDefault();return;}if(checkingReceipt){event.preventDefault();checkMessage.textContent='Please wait while we check your payment receipt.';checkPanel.scrollIntoView({block:'center',behavior:'smooth'});return;}if(source.value==='western'&&verifiedCode!==code.value){event.preventDefault();notify('Please enter a valid Student ID and wait for your information to load.','error');code.focus();return;}const button=form.querySelector('[type=submit]');button.disabled=true;button.textContent='Submitting…';});
    window.addEventListener('pageshow',()=>{const button=form.querySelector('[type=submit]');button.disabled=false;button.innerHTML=location.pathname.includes('/application/')?'Resubmit for Review →':'Submit Application →';});
}

const paymentDialog=document.querySelector('[data-payment-dialog]');
if(paymentDialog){
    document.querySelector('[data-payment-open]')?.addEventListener('click',()=>paymentDialog.showModal());
    paymentDialog.querySelector('[data-payment-close]').addEventListener('click',()=>paymentDialog.close());
    paymentDialog.addEventListener('click',event=>{if(event.target===paymentDialog){const rect=paymentDialog.getBoundingClientRect();if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)paymentDialog.close();}});
}
