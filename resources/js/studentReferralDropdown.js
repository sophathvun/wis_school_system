export function setupReferralStudentDropdown(root,picker) {
    const form=picker.closest('form'),modal=picker.closest('.modal');
    const toggle=picker.querySelector('[data-student-dropdown-toggle]'),display=picker.querySelector('[data-student-display]');
    const menu=picker.querySelector('[data-student-menu]'),query=picker.querySelector('[data-student-query]');
    const value=picker.querySelector('[data-student-value]'),results=picker.querySelector('[data-student-results]'),status=picker.querySelector('[data-student-selected]');
    let timer,controller,sequence=0;
    const close=(focus=false)=>{menu.hidden=true;toggle.setAttribute('aria-expanded','false');if(focus)toggle.focus();};
    const message=text=>{const node=document.createElement('p');node.className='sd-student-empty';node.textContent=text;results.replaceChildren(node);};
    const load=async()=>{
        clearTimeout(timer);controller?.abort();const current=++sequence;
        if(query.disabled)return;
        const term=query.value.trim();
        if(term.length===1){message('Type at least 2 characters to search.');status.textContent='Search by student ID, English name or Khmer name.';return;}
        controller=new AbortController();const signal=controller.signal;
        results.setAttribute('aria-busy','true');message('Loading students...');status.textContent='Searching within the selected filters.';
        try{
            const url=new URL(root.dataset.studentsUrl,location.origin);
            url.searchParams.set('program',root.dataset.program);url.searchParams.set('referral_lookup','1');
            for(const name of ['academic_year_id','campus_id','grade_id','group_filter'])if(form.elements[name].value)url.searchParams.set(name,form.elements[name].value);
            if(term)url.searchParams.set('q',term);
            const response=await fetch(url,{headers:{Accept:'application/json'},signal});const rows=await response.json();
            if(!response.ok)throw Error(rows.message||'Unable to load students. Please try again.');
            if(signal.aborted||current!==sequence)return;
            results.replaceChildren();
            for(const row of rows){
                const option=document.createElement('button');option.type='button';option.className='location-combobox-option sd-student-option';option.setAttribute('role','option');option.setAttribute('aria-selected',String(value.value===String(row.id)));
                const avatar=document.createElement('span');avatar.className='sd-student-option-icon';
                const fallback=()=>{const icon=document.createElement('i');icon.className='ti ti-user';icon.setAttribute('aria-hidden','true');avatar.replaceChildren(icon);};
                if(row.photo_url){const image=document.createElement('img');image.src=row.photo_url;image.alt='';image.loading='lazy';image.decoding='async';image.addEventListener('error',fallback,{once:true});avatar.append(image);}else fallback();
                const text=document.createElement('span');text.className='sd-student-option-text';
                const parts=row.label.split(' | '),name=document.createElement('strong'),details=document.createElement('small');
                name.textContent=parts[1]||row.label;details.textContent=[parts[0],...parts.slice(2)].filter(Boolean).join(' · ');text.append(name,details);
                const check=document.createElement('i');check.className='ti ti-check sd-student-option-check';check.setAttribute('aria-hidden','true');
                option.append(avatar,text,check);
                option.addEventListener('click',()=>{
                    value.value=String(row.id);display.textContent=[parts[0],parts[1]].filter(Boolean).join(' · ')||row.label;display.title=row.label;
                    picker.classList.add('has-value');status.textContent='Student selected.';
                    for(const button of results.querySelectorAll('[role=option]'))button.setAttribute('aria-selected',String(button===option));
                    close(true);form.dispatchEvent(new CustomEvent('student-referral-selected',{detail:{enrollment_id:row.id}}));
                });results.append(option);
            }
            if(!rows.length)message('No matching students. Try another name or adjust the filters.');
            status.textContent=rows.length===20?'Showing 20 students. Search to find more.':`${rows.length} ${rows.length===1?'student':'students'} found.`;
        }catch(error){if(error.name!=='AbortError'&&current===sequence){message(error.message);status.textContent='Change your search or reopen the dropdown to retry.';}}
        finally{if(current===sequence)results.removeAttribute('aria-busy');}
    };
    const open=()=>{
        if(toggle.disabled)return;
        menu.hidden=false;toggle.setAttribute('aria-expanded','true');query.focus();load();
    };
    toggle.addEventListener('click',()=>menu.hidden?open():close());
    toggle.addEventListener('keydown',event=>{if(event.key==='ArrowDown'){event.preventDefault();open();}});
    query.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();sequence++;timer=setTimeout(load,250);});
    query.addEventListener('keydown',event=>{if(event.key==='ArrowDown'){event.preventDefault();results.querySelector('button')?.focus();}if(event.key==='Enter')event.preventDefault();});
    results.addEventListener('keydown',event=>{
        if(!['ArrowDown','ArrowUp','Home','End'].includes(event.key))return;
        event.preventDefault();const buttons=[...results.querySelectorAll('button')],index=buttons.indexOf(document.activeElement);
        const next=event.key==='Home'?0:event.key==='End'?buttons.length-1:(index+(event.key==='ArrowDown'?1:-1)+buttons.length)%buttons.length;buttons[next]?.focus();
    });
    picker.addEventListener('keydown',event=>{if(event.key==='Escape'&&!menu.hidden){event.stopPropagation();event.preventDefault();close(true);}});
    picker.addEventListener('focusout',()=>setTimeout(()=>{if(!picker.contains(document.activeElement))close();},0));
    document.addEventListener('click',event=>{if(!picker.contains(event.target))close();});
    modal.addEventListener('hide.bs.modal',()=>{clearTimeout(timer);controller?.abort();sequence++;close();});
    form.addEventListener('referral-filters-changing',()=>{
        clearTimeout(timer);controller?.abort();sequence++;close();value.value='';query.value='';display.textContent='Select a student';display.removeAttribute('title');picker.classList.remove('has-value');results.replaceChildren();
    });
    new MutationObserver(()=>{toggle.disabled=query.disabled;if(query.disabled)close();}).observe(query,{attributes:true,attributeFilter:['disabled']});
    form.addEventListener('submit',event=>{if(!value.value){event.preventDefault();toggle.focus();open();status.textContent='Select a student before submitting.';}});
}
