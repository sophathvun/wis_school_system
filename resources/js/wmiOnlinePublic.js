import Swal from 'sweetalert2';
import {setupWmiContestEligibility} from './helpers/wmiContestEligibility.js';
import {setupWmiInvitationDownload} from './helpers/wmiInvitationDownload.js';
setupWmiInvitationDownload();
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
    const premiumSelects=new Map();
    const setupPremiumSelect=(select,label,icon,description,{searchable=false,allowed=()=>true}={})=>{
        const picker=document.createElement('div');picker.className='online-category-picker';
        const toggle=document.createElement('button');toggle.type='button';toggle.id=`${select.id}-toggle`;toggle.className='online-category-toggle';
        toggle.setAttribute('aria-haspopup','listbox');toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-controls',`${select.id}-options`);
        const menu=document.createElement('div');menu.id=`${select.id}-options`;menu.className='online-category-menu';menu.hidden=true;menu.setAttribute('role','listbox');menu.setAttribute('aria-label',label);
        const options=[];
        const search=searchable?document.createElement('input'):null;
        const empty=document.createElement('p');empty.className='online-select-empty';empty.textContent='No matching schools. Please contact the WMI team.';empty.hidden=true;
        if(search){search.type='search';search.placeholder='Search school name...';search.className='online-select-search';search.setAttribute('aria-label','Search school name');menu.append(search);}
        const filter=()=>{
            const term=(search?.value||'').trim().toLocaleLowerCase();
            for(const item of options)item.button.hidden=item.option.disabled||item.option.hidden||!allowed(item.option)||Boolean(term&&!item.option.hasAttribute('data-other-school-option')&&!`${item.option.textContent} ${item.option.dataset.schoolKh||''}`.toLocaleLowerCase().includes(term));
            empty.hidden=options.some(item=>!item.button.hidden);
        };
        search?.addEventListener('input',filter);
        const sync=()=>{
            const selected=select.selectedOptions[0];
            toggle.innerHTML=`<span class="online-category-icon">${icon(select.value)}</span><span class="online-category-label"></span><svg class="online-category-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>`;
            toggle.querySelector('.online-category-label').textContent=selected?.textContent||`Select ${label}`;
            for(const item of options){const active=item.value===select.value;item.button.setAttribute('aria-selected',String(active));item.button.classList.toggle('is-selected',active);item.button.querySelector('strong').textContent=item.option.dataset.centerName||item.option.textContent;}
        };
        const close=()=>{menu.hidden=true;toggle.setAttribute('aria-expanded','false');};
        const open=()=>{if(search)search.value='';filter();menu.hidden=false;toggle.setAttribute('aria-expanded','true');if(search)search.focus();else (options.find(item=>!item.button.hidden&&item.value===select.value)||options.find(item=>!item.button.hidden))?.button.focus();};
        for(const option of select.options){
            if(!option.value)continue;
            const button=document.createElement('button');button.type='button';button.className='online-category-option';button.setAttribute('role','option');button.tabIndex=-1;
            button.innerHTML=`<span class="online-category-icon">${icon(option.value)}</span><span class="online-category-option-text"><strong></strong><small></small></span><span class="online-category-check" aria-hidden="true">&#10003;</span>`;
            button.querySelector('strong').textContent=option.dataset.centerName||option.textContent;
            button.querySelector('small').textContent=description(option);
            button.addEventListener('click',()=>{if(select.value!==option.value){select.value=option.value;select.dispatchEvent(new Event('change',{bubbles:true}));}sync();close();toggle.focus();});
            menu.append(button);options.push({button,value:option.value,option});
        }
        menu.append(empty);
        select.after(picker);picker.append(toggle,menu);select.hidden=true;select.dataset.premiumSelect='true';premiumSelects.set(select,toggle);
        form.querySelector(`label[for="${select.id}"]`).htmlFor=toggle.id;
        toggle.addEventListener('click',()=>menu.hidden?open():close());
        toggle.addEventListener('keydown',event=>{if(['ArrowDown','ArrowUp'].includes(event.key)){event.preventDefault();open();}});
        menu.addEventListener('keydown',event=>{
            const visible=options.filter(item=>!item.button.hidden);
            const index=visible.findIndex(item=>item.button===document.activeElement);
            if(['ArrowDown','ArrowUp','Home','End'].includes(event.key)&&visible.length){event.preventDefault();const next=event.key==='Home'?0:event.key==='End'?visible.length-1:(index+(event.key==='ArrowDown'?1:-1)+visible.length)%visible.length;visible[next].button.focus();}
            if(event.key==='Escape'){event.preventDefault();close();toggle.focus();}
        });
        picker.addEventListener('focusout',event=>{if(!picker.contains(event.relatedTarget))close();});
        document.addEventListener('click',event=>{if(!picker.contains(event.target))close();});
        select.addEventListener('change',sync);select.addEventListener('premium-select-sync',()=>{sync();filter();});sync();filter();
    };
    const categoryIcon=value=>value==='western'?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m2 9 10-5 10 5-10 5L2 9Zm4 2v6c4 3 8 3 12 0v-6M22 9v7"/></svg>':'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M4 21V7l8-4 8 4v14M2 21h20M9 21v-5h6v5M8 8h2m4 0h2M8 12h2m4 0h2"/></svg>';
    setupPremiumSelect(source,'Student Category',categoryIcon,option=>option.value==='western'?'Find your details using your WIS Student ID':'Register with your school and student details');
    const locationIcon=()=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>';
    setupPremiumSelect(form.querySelector('#exam-center'),'Exam At / Exam Center',locationIcon,option=>option.dataset.location||'');
    setupPremiumSelect(form.querySelector('#contest-grade'),'Contest Grade',()=>categoryIcon('western'),option=>option.value==='K'?'Kindergarten / Grade 0':'Contest Grade '+option.value);
    setupPremiumSelect(form.querySelector('#campus-id'),'Campus Study',locationIcon,()=> 'Western International School');
    setupPremiumSelect(form.querySelector('#school-type'),'School Type',()=>categoryIcon('other'),option=>option.value==='Private'?'Private school':'Public school');
    const schoolType=form.querySelector('#school-type'),schoolName=form.querySelector('#school-name');
    setupPremiumSelect(schoolName,'School Name',()=>categoryIcon('other'),option=>option.value==='__other__'?'Enter a school that is not listed':[option.dataset.schoolKh,option.dataset.schoolType].filter(Boolean).join(' | '),{searchable:true,allowed:option=>option.value==='__other__'||option.dataset.schoolType===schoolType.value});
    const filterSchools=()=>{
        for(const option of schoolName.options)option.disabled=Boolean(option.value)&&option.value!=='__other__'&&option.dataset.schoolType!==schoolType.value;
        if(schoolName.selectedOptions[0]?.disabled)schoolName.value='';
        schoolName.dispatchEvent(new Event('premium-select-sync'));
    };
    schoolType.addEventListener('change',()=>{filterSchools();schoolName.dispatchEvent(new Event('change',{bubbles:true}));});filterSchools();

    const customSchoolField=form.querySelector('[data-custom-school]');
    const customSchoolInput=form.querySelector('#school-name-other');
    const syncCustomSchool=()=>{
        const active=source.value==='other'&&schoolName.value==='__other__';
        customSchoolField.hidden=!active;customSchoolInput.disabled=!active;customSchoolInput.required=active;
    };
    customSchoolInput.addEventListener('input',()=>{
        const cursor=customSchoolInput.selectionStart;customSchoolInput.value=customSchoolInput.value.toUpperCase();customSchoolInput.setSelectionRange(cursor,cursor);
        const value=customSchoolInput.value.trim();
        customSchoolInput.setCustomValidity(!value||(/^[A-Za-z0-9 .,'\u2019&()/#:+\u2013\u2014-]+$/u.test(value)&&/[A-Za-z]/.test(value))?'':'Enter the school name in English letters.');
    });
    customSchoolInput.value=customSchoolInput.value.toUpperCase();
    schoolName.addEventListener('change',syncCustomSchool);source.addEventListener('change',syncCustomSchool);syncCustomSchool();

    const personIcon=()=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg>';
    setupPremiumSelect(form.querySelector('#gender'),'Gender',personIcon,()=> '');
    const eligibility=setupWmiContestEligibility({form,select:form.elements.grade_contest,birth:birthValue,current:form.elements.current_grade,
        anchor:()=>form.dataset.gradeZeroFrom,sync:()=>form.elements.grade_contest.dispatchEvent(new Event('premium-select-sync')),
        focus:()=>premiumSelects.get(form.elements.grade_contest).click(),preserveInitial:true});
    birthDisplay.addEventListener('change',()=>eligibility.refresh({notify:true}));
    birthCalendar.addEventListener('change',()=>eligibility.refresh({notify:true}));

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
        for(const name of profileFields){form.elements[name].value='';form.elements[name].dispatchEvent(new Event('premium-select-sync'));}renderBirth();
        eligibility.reset();eligibility.refresh();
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
            for(const name of profileFields){form.elements[name].value=result.student[name]??'';form.elements[name].dispatchEvent(new Event('premium-select-sync'));}
            renderBirth();showSummary(result.student);eligibility.reset();eligibility.refresh({notify:true});refreshFieldErrors();verifiedCode=code.value;notify('Student found. Your information has been filled automatically.','success');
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
    const referenceSection=form.querySelector('[data-reference-section]');
    const referenceInput=form.querySelector('#reference-documents');
    const referenceDrop=form.querySelector('[data-reference-drop]');
    const referencePreviews=form.querySelector('[data-reference-previews]');
    const referenceError=form.querySelector('#reference-documents-error');
    let referenceFiles=[],referenceUrls=[];
    const syncReferenceSection=()=>{
        const other=source.value==='other';referenceSection.hidden=!other;referenceInput.disabled=!other;referenceInput.required=other&&!Number(referenceInput.dataset.existingDocuments);
        form.querySelector('[data-payment-step]').textContent=other?'04':'03';
    };
    source.addEventListener('change',syncReferenceSection);syncReferenceSection();
    const renderReferences=()=>{
        referenceInput.classList.remove('online-input-error');referenceInput.setAttribute('aria-invalid','false');
        referenceUrls.forEach(url=>URL.revokeObjectURL(url));referenceUrls=[];referencePreviews.replaceChildren();
        const transfer=new DataTransfer();referenceFiles.forEach(file=>transfer.items.add(file));referenceInput.files=transfer.files;
        refreshFieldError(referenceInput);
        referenceFiles.forEach((file,index)=>{
            const card=document.createElement('div');card.className='online-reference-file';
            if(file.type.startsWith('image/')){const img=document.createElement('img');img.alt='Selected reference document';const url=URL.createObjectURL(file);referenceUrls.push(url);img.src=url;card.append(img);}
            const name=document.createElement('span');name.textContent=file.name;card.append(name);
            const remove=document.createElement('button');remove.type='button';remove.textContent='Remove';remove.setAttribute('aria-label',`Remove ${file.name}`);
            remove.addEventListener('click',()=>{referenceFiles.splice(index,1);renderReferences();});card.append(remove);referencePreviews.append(card);
        });
    };
    const addReferences=files=>{
        const incoming=[...files];let message='';
        if(referenceFiles.length+incoming.length>5)message='Upload up to 5 reference documents.';
        else if(incoming.some(file=>!['image/jpeg','image/png','image/webp','application/pdf'].includes(file.type)||file.size>10*1024*1024))message='Choose JPG, PNG, WebP or PDF files up to 10 MB each.';
        referenceError.textContent=message;referenceError.hidden=!message;referenceDrop.classList.toggle('online-input-error',Boolean(message));
        if(message){renderReferences();Swal.fire({icon:'error',title:'Check Reference Documents',text:message,confirmButtonColor:'#326bc3'});return;}
        referenceFiles.push(...incoming);renderReferences();
    };
    referenceInput.addEventListener('click',event=>event.stopPropagation());
    referenceInput.addEventListener('change',()=>addReferences(referenceInput.files));
    referenceDrop.addEventListener('click',()=>referenceInput.click());
    referenceDrop.addEventListener('keydown',event=>{if(['Enter',' '].includes(event.key)){event.preventDefault();referenceInput.click();}});
    for(const type of ['dragenter','dragover'])referenceDrop.addEventListener(type,event=>{event.preventDefault();referenceDrop.classList.add('is-dragging');});
    for(const type of ['dragleave','drop'])referenceDrop.addEventListener(type,event=>{event.preventDefault();referenceDrop.classList.remove('is-dragging');});
    referenceDrop.addEventListener('drop',event=>addReferences(event.dataTransfer.files));
    referenceDrop.addEventListener('paste',event=>{const files=[...event.clipboardData.items].filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);if(files.length){event.preventDefault();addReferences(files);}});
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
    const controls=()=>[...form.querySelectorAll('input,select,textarea')].filter(input=>!input.disabled&&input.type!=='hidden'&&(!input.closest('[hidden]')||input.dataset.premiumSelect==='true')&&!input.matches('[data-birth-calendar]'));
    const fieldLabel=input=>{
        if(input.name==='consent')return 'Information confirmation';
        return (form.querySelector(`label[for="${input.id}"]`)?.textContent||input.closest('.online-field')?.querySelector('label')?.textContent||input.name||'This field').replace(/\*/g,'').trim();
    };
    const fieldMessage=input=>{
        if(input.disabled||(input.closest('[hidden]')&&!premiumSelects.has(input)))return '';
        const blank=input.type==='checkbox'?!input.checked:input.type==='file'?!input.files.length:!input.value.trim();
        if(input.required&&blank)return input.name==='consent'?'Please confirm that the information is correct.':`Please complete ${fieldLabel(input)}.`;
        return input.validity.valid?'':input.validationMessage||`Please check ${fieldLabel(input)}.`;
    };
    const renderFieldError=(input,message)=>{
        let box=input===email?emailError:input===receipt?receiptError:input===referenceInput?referenceError:input._onlineFieldError;
        if(!box&&message){
            box=document.createElement('div');box.className='online-field-error';box.setAttribute('role','alert');box.id=`online-field-error-${++errorCounter}`;
            (input.closest('.online-field')||input.closest('.online-consent')||input.parentElement).append(box);input._onlineFieldError=box;
            input.setAttribute('aria-describedby',[input.getAttribute('aria-describedby'),box.id].filter(Boolean).join(' '));
        }
        if(box){if(message)box.textContent=message;box.hidden=!message;}
        input.classList.toggle('online-input-error',Boolean(message));
        const proxy=premiumSelects.get(input);if(proxy){proxy.classList.toggle('online-input-error',Boolean(message));proxy.setAttribute('aria-invalid',message?'true':'false');if(box)proxy.setAttribute('aria-describedby',box.id);}
        input.setAttribute('aria-invalid',message?'true':'false');
        if(input===receipt)receiptDrop.classList.toggle('online-input-error',Boolean(message));
        if(input===referenceInput)referenceDrop.classList.toggle('online-input-error',Boolean(message));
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
            const target=invalid[0].input===receipt?receiptDrop:invalid[0].input===referenceInput?referenceDrop:(premiumSelects.get(invalid[0].input)||invalid[0].input);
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
