export function setupAppointmentStudentSearch(root,picker,{urlFor,request,addAttendee}) {
    const form=picker.closest('form'),query=picker.querySelector('[data-student-query]'),value=picker.querySelector('[data-student-value]');
    const results=picker.querySelector('[data-student-results]'),status=picker.querySelector('[data-student-selected]'),card=form.querySelector('[data-appointment-student-card]');
    let timer,controller,contactsController,casesController,sequence=0;
    const caseSelect=form.elements.case_id,caseStatus=form.querySelector('[data-appointment-case-status]'),caseNumbers=card.querySelector('[data-appointment-case-numbers]');
    const node=(tag,cls,text)=>{const item=document.createElement(tag);item.className=cls;if(text!=null)item.textContent=text;return item;};
    const close=()=>{results.hidden=true;query.setAttribute('aria-expanded','false');};
    const photo=(container,url)=>{
        const fallback=()=>{container.replaceChildren(node('i','ti ti-user'));container.firstChild.setAttribute('aria-hidden','true');};
        if(!url){fallback();return;}
        const img=node('img','');img.src=url;img.alt='';img.loading='lazy';img.addEventListener('error',fallback,{once:true});container.replaceChildren(img);
    };
    const setCases=(rows=[],loading=false)=>{
        caseSelect.closest('.sr-related-case-field').hidden=rows.length===0;
        caseSelect.replaceChildren(new Option(loading?'Loading cases...':'Book without linking a case',''),...rows.map(row=>new Option(row.label,String(row.id))));caseSelect.disabled=loading;
        const toggle=caseSelect.closest('.sd-field').querySelector('.location-combobox-toggle');if(toggle)toggle.disabled=loading;
        caseSelect.dispatchEvent(new Event('change',{bubbles:true}));caseNumbers.replaceChildren();
        for(const row of rows)caseNumbers.append(node('span','badge bg-blue-lt','Case '+row.number));
    };
    const loadCases=async id=>{
        casesController?.abort();casesController=new AbortController();const signal=casesController.signal;setCases([],true);caseStatus.textContent='Loading available cases for this student...';
        try{
            const rows=await request(urlFor(picker.closest('.modal').dataset.casesUrl,{enrollment_id:id}),signal);if(signal.aborted)return;
            setCases(rows);caseStatus.textContent=rows.length?'Select a case number to link this appointment, or book without a case.':'No accessible open cases. You can book without linking a case.';
        }catch(error){if(error.name!=='AbortError'){setCases();caseStatus.textContent=error.message;}}
    };
    const clear=()=>{
        contactsController?.abort();casesController?.abort();setCases();caseStatus.textContent='Select a student to see available case numbers.';card.hidden=true;
        if(value.value){form.querySelector('[data-attendee-list]')?.replaceChildren();if(form.elements.case_id)form.elements.case_id.value='';}
        value.value='';form.querySelector('[data-family-contacts]')?.replaceChildren();
    };
    const select=async row=>{
        const parts=row.label.split(' | '),student=row.student||{student_code:parts[0],student_name:parts[1],academic_label:parts[2],class_label:parts[3],photo_url:row.photo_url};
        value.value=String(row.id);query.value=[student.student_code,student.student_name].filter(Boolean).join(' · ');query.closest('.sd-field').classList.add('has-value');close();
        status.textContent='Student selected. Check the academic year and class below.';
        card.querySelectorAll('[data-appointment-info]').forEach(el=>el.textContent=student[el.dataset.appointmentInfo]||'Not recorded');
        card.querySelector('[data-appointment-placement]').textContent=[student.academic_label,student.campus,student.class_label,student.group].filter(Boolean).join(' · ');
        photo(card.querySelector('[data-appointment-photo]'),student.photo_url);card.hidden=false;loadCases(row.id);
        const contacts=form.querySelector('[data-family-contacts]');if(!contacts)return;
        contactsController?.abort();contactsController=new AbortController();const signal=contactsController.signal;contacts.replaceChildren();
        try{
            const family=await request(urlFor(root.dataset.contactsUrl,{enrollment_id:row.id}),signal);if(signal.aborted)return;
            for(const person of family){const add=node('button','btn btn-sm btn-outline-secondary me-2 mb-2',`${person.name} (${person.relationship})`);add.type='button';add.addEventListener('click',()=>{addAttendee(form,person);add.disabled=true;});contacts.append(add);}
            if(!family.length)contacts.append(node('p','form-hint','No saved family contacts. Add an attendee below.'));
        }catch(error){if(error.name!=='AbortError')contacts.textContent=error.message;}
    };
    query.addEventListener('input',()=>{
        clearTimeout(timer);controller?.abort();sequence++;clear();close();results.replaceChildren();
        const term=query.value.trim();status.textContent='Enter at least 2 characters to search by Student ID, English name or Khmer name.';
        if(term.length<2)return;
        const current=sequence;
        timer=setTimeout(async()=>{
            controller=new AbortController();const signal=controller.signal;status.textContent='Searching students...';query.setAttribute('aria-busy','true');
            try{
                const rows=await request(urlFor(root.dataset.studentsUrl,{q:term}),signal);if(signal.aborted||current!==sequence)return;
                results.replaceChildren();results.hidden=false;query.setAttribute('aria-expanded','true');
                if(!rows.length)results.append(node('p','sd-student-empty','No matching students at this campus. Try another ID or name.'));
                for(const row of rows){
                    const parts=row.label.split(' | '),info=row.student;
                    const button=node('button','support-student-option sd-appointment-student-option');button.type='button';button.setAttribute('role','option');button.setAttribute('aria-selected','false');
                    const avatar=node('span','sd-student-option-icon');photo(avatar,row.photo_url||info?.photo_url);
                    const text=node('span','sd-student-option-text');text.append(node('strong','',info?.student_name||parts[1]||row.label));
                    text.append(node('small','',info?[info.student_code,info.student_name_kh,info.academic_label,info.campus,info.class_label,info.group].filter(Boolean).join(' · '):[parts[0],...parts.slice(2)].filter(Boolean).join(' · ')));
                    button.append(avatar,text);button.addEventListener('click',()=>select(row));results.append(button);
                }
                status.textContent=rows.length===20?'Showing 20 matches. Refine your search to find more.':`${rows.length} ${rows.length===1?'student':'students'} found. Select the correct academic year and class.`;
            }catch(error){if(error.name!=='AbortError'&&current===sequence)status.textContent=error.message;}
            finally{if(current===sequence)query.removeAttribute('aria-busy');}
        },250);
    });
    query.addEventListener('keydown',event=>{
        if(event.key==='Enter')event.preventDefault();
        if(event.key==='ArrowDown'){event.preventDefault();results.querySelector('button')?.focus();}
    });
    results.addEventListener('keydown',event=>{
        if(!['ArrowDown','ArrowUp','Home','End'].includes(event.key))return;
        event.preventDefault();const buttons=[...results.querySelectorAll('button')],index=buttons.indexOf(document.activeElement);
        buttons[event.key==='Home'?0:event.key==='End'?buttons.length-1:(index+(event.key==='ArrowDown'?1:-1)+buttons.length)%buttons.length]?.focus();
    });
    picker.addEventListener('keydown',event=>{if(event.key==='Escape'&&!results.hidden){event.preventDefault();event.stopPropagation();close();query.focus();}});
    picker.addEventListener('focusout',()=>setTimeout(()=>{if(!picker.contains(document.activeElement))close();},0));
    document.addEventListener('click',event=>{if(!picker.contains(event.target))close();});
    picker.closest('.modal').addEventListener('shown.bs.modal',()=>{if(!value.value)query.focus();});
    picker.closest('.modal').addEventListener('hide.bs.modal',()=>{clearTimeout(timer);controller?.abort();contactsController?.abort();sequence++;close();query.removeAttribute('aria-busy');});
    form.addEventListener('submit',event=>{if(!value.value){event.preventDefault();status.textContent='Select a student from the search results before booking.';query.focus();}});
}
