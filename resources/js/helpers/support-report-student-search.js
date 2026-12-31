export function createSupportReportStudentOption(student){
    const option=new Option(student.label,String(student.id));
    Object.assign(option.dataset,{student:'true',studentCode:student.student_id||'',studentKh:student.name_kh||'',studentEn:student.name_en||'',studentPhoto:student.photo_url||''});
    return option;
}

export function setupSupportReportStudentSearch(root){
    root.querySelectorAll('[data-report-student-search]').forEach(field=>{
        const form=field.closest('form'),input=field.querySelector('input'),menu=field.querySelector('.support-report-student-search-menu'),results=field.querySelector('[role=listbox]'),status=field.querySelector('[role=status]');
        const studentSelect=form.elements.report_student_id;
        let controller,timer,sequence=0,active=-1,rows=[];
        const close=()=>{clearTimeout(timer);controller?.abort();sequence++;menu.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');active=-1;};
        const activate=index=>{
            const options=[...results.querySelectorAll('[role=option]')];if(!options.length)return;
            active=(index+options.length)%options.length;
            options.forEach((option,i)=>{option.classList.toggle('is-active',i===active);option.setAttribute('aria-selected',String(i===active));});
            input.setAttribute('aria-activedescendant',options[active].id);options[active].scrollIntoView({block:'nearest'});
        };
        const choose=student=>{
            if(![...studentSelect.options].some(option=>option.value===String(student.id)))studentSelect.append(createSupportReportStudentOption(student));
            studentSelect.value=String(student.id);input.value='';close();studentSelect.dispatchEvent(new Event('change',{bubbles:true}));
        };
        const render=students=>{
            rows=students;active=-1;input.removeAttribute('aria-activedescendant');results.replaceChildren();
            students.forEach((student,index)=>{
                const option=document.createElement('button');option.type='button';option.className='support-report-student-result';option.id=`support-report-student-result-${index}`;option.setAttribute('role','option');option.setAttribute('aria-selected','false');option.tabIndex=-1;
                const photo=document.createElement('span');photo.className='support-report-student-result-photo';
                const fallback=()=>{const icon=document.createElement('i');icon.className='ti ti-user';icon.setAttribute('aria-hidden','true');photo.replaceChildren(icon);};fallback();
                if(student.photo_url){const image=document.createElement('img');image.src=student.photo_url;image.alt='';image.loading='lazy';image.addEventListener('error',fallback,{once:true});photo.replaceChildren(image);}
                const info=document.createElement('span');info.className='support-report-student-result-info';
                for(const [value,tag,language] of [[student.student_id,'small',''],[student.name_kh,'strong','km'],[student.name_en,'span','en'],[[student.academic_year,student.placement].filter(Boolean).join(' | '),'small','']]){
                    if(!value)continue;const line=document.createElement(tag);line.textContent=value;if(language)line.lang=language;info.append(line);
                }
                option.append(photo,info);option.addEventListener('click',()=>choose(student));results.append(option);
            });
            status.textContent=students.length?'Select a student to view their information.':'No matching students found.';
        };
        const load=async()=>{
            controller?.abort();controller=new AbortController();const current=++sequence;
            menu.hidden=false;input.setAttribute('aria-expanded','true');input.removeAttribute('aria-activedescendant');results.replaceChildren();rows=[];active=-1;status.textContent='Searching students…';
            const url=new URL(field.dataset.studentsUrl,location.origin);
            for(const name of ['program','academic_year_id','campus_id','report_grade'])if(form.elements[name]?.value)url.searchParams.set(name,form.elements[name].value);
            url.searchParams.set('student_q',input.value.trim());
            try{
                const response=await fetch(url,{headers:{Accept:'application/json'},signal:controller.signal});if(!response.ok)throw Error('Student search failed');
                const data=await response.json();if(current!==sequence)return;render(data.students);
            }catch(error){if(error.name!=='AbortError'&&current===sequence)status.textContent='Unable to load students. Please try again.';}
        };
        input.addEventListener('focus',()=>{if(menu.hidden)load();});
        input.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();sequence++;rows=[];active=-1;results.replaceChildren();input.removeAttribute('aria-activedescendant');menu.hidden=false;input.setAttribute('aria-expanded','true');status.textContent='Searching students…';timer=setTimeout(load,250);});
        input.addEventListener('keydown',event=>{
            if(event.key==='Escape'){close();return;}
            if(event.key==='Tab'){close();return;}
            if(event.key==='ArrowDown'||event.key==='ArrowUp'){event.preventDefault();if(menu.hidden)load();else activate(active+(event.key==='ArrowDown'?1:-1));}
            if(event.key==='Enter'){event.preventDefault();if(rows.length&&!menu.hidden)choose(rows[Math.max(0,active)]);else load();}
        });
        form.addEventListener('change',event=>{if(['academic_year_id','campus_id','report_grade','report_student_id'].includes(event.target.name)){input.value='';close();}});
        document.addEventListener('click',event=>{if(!field.contains(event.target))close();});
    });
}
