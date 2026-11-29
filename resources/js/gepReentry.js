import Swal from 'sweetalert2';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
import {renderPagination} from './helpers/pagination.js';

const page=document.querySelector('.gep-reentry');
if(page){
    const modalElement=page.querySelector('#gep-reentry-modal');
    const modal=bootstrap.Modal.getOrCreateInstance(modalElement);
    const form=page.querySelector('[data-reentry-form]');
    const source=form.elements.source_enrollment_id;
    const list=page.querySelector('[data-list-filters]');
    const pickers=new Map();
    const syncLabels=()=>page.querySelectorAll('.scholarship-field,.transfer-floating-field').forEach(field=>{
        const input=[...field.children].find(child=>child.matches('input:not([type=hidden]),select,textarea'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    page.querySelectorAll('.scholarship-field select').forEach(select=>{
        select.dataset.placeholder='';
        const picker=createSeatPicker(select);pickers.set(select,picker);
        const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
        search.removeAttribute('placeholder');search.id=select.id+'-search';
        const wrapper=document.createElement('div');wrapper.className='transfer-floating-field';
        const label=document.createElement('label');label.htmlFor=search.id;label.textContent=select===source?'Search ID or name':'Search';
        search.before(wrapper);wrapper.append(label,search);
        search.setAttribute('aria-label',select===source?'Search student ID, English name or Khmer name':'Search options');
    });
    const calendar=initPremiumDatePicker(page.querySelector('[data-premium-date-picker]'));
    page.querySelectorAll('[data-reentry-pagination]').forEach(container=>{
        const id=container.dataset.reentryPagination;
        const history=id==='return-history';
        const metadata=JSON.parse(page.querySelector(`[data-pagination-for="${id}"]`).textContent);
        renderPagination(metadata,container.id,id+'-per-page',(pageNumber,size)=>{
            const url=new URL(location.href);
            url.searchParams.set(history?'history_page':'page',String(pageNumber));
            url.searchParams.set(history?'historyPerPage':'perPage',String(size));
            url.searchParams.delete('open_reentry');
            if(!history){url.searchParams.set('target_term',list.elements.target_term.value);url.searchParams.set('campus_id',list.elements.campus_id.value);url.searchParams.set('search',list.elements.search.value.trim());}
            window.location.assign(url);
        },['all',15,25,50,75,100]);
    });
    const syncStatus=()=>{page.querySelector('[data-enrollment-status]').textContent=form.elements.term_assignment_id.selectedOptions[0]?.dataset.status==='started'
        ?'This return creates an Active enrollment. The student keeps their existing ID and family details.'
        :'This return creates a Pending enrollment until the term starts. The student keeps their existing ID and family details.';};
    const syncStudent=(prefill=false)=>{
        const selected=source.selectedOptions[0];const card=page.querySelector('[data-student-card]');
        card.hidden=!selected?.dataset.student;
        form.elements.version.value='';
        if(!selected?.dataset.student){syncLabels();return;}
        const student=JSON.parse(selected.dataset.student);
        form.elements.version.value=student.version;
        for(const [selector,value] of [['id',student.identifier],['name',student.name],['khmer',student.khmer],['info',student.info]])page.querySelector(`[data-student-${selector}]`).textContent=value;
        const photo=page.querySelector('[data-student-photo]');photo.replaceChildren();
        if(student.photo){const img=document.createElement('img');img.src=student.photo;img.alt='';img.className='promotion-history-photo';photo.append(img);}
        else{const icon=document.createElement('i');icon.className='ti ti-user';photo.append(icon);}
        if(prefill)for(const [field,key] of [['campus_id','campus'],['level_id','level'],['class_id','class'],['class_type_id','type'],['group_id','group']]){
            const select=form.elements[field];select.value=student[key];pickers.get(select)?.refresh();
        }
        syncLabels();
    };
    const open=(id='')=>{
        source.value=id;pickers.get(source).refresh();syncStudent(Boolean(id));modal.show();
    };
    page.querySelector('[data-new-reentry]').addEventListener('click',()=>open());
    page.querySelectorAll('[data-return-student]').forEach(button=>button.addEventListener('click',()=>open(button.dataset.returnStudent)));
    source.addEventListener('change',()=>syncStudent(true));
    list.addEventListener('change',event=>{if(event.target.matches('select'))list.requestSubmit();});
    const search=list.elements.search;
    const popup=page.querySelector('#return-search-popup');
    const results=page.querySelector('#return-search-results');
    const summary=popup.querySelector('.reentry-search-summary');
    const clearSearch=page.querySelector('.reentry-search-clear');
    const searchStudents=JSON.parse(page.querySelector('[data-return-search-students]').textContent);
    const normalize=value=>String(value??'').normalize('NFKC').toLocaleLowerCase().replace(/\s+/g,' ').trim();
    let activeResult=-1;
    const closeResults=()=>{popup.hidden=true;search.setAttribute('aria-expanded','false');search.removeAttribute('aria-activedescendant');activeResult=-1;};
    const selectStudent=student=>{
        closeResults();
        if(student.can_reenter)open(String(student.id));
        else{search.value=student.identifier;syncLabels();list.requestSubmit();}
    };
    const renderResults=()=>{
        const query=normalize(search.value);clearSearch.hidden=!query;results.replaceChildren();activeResult=-1;search.removeAttribute('aria-activedescendant');
        if(!query){closeResults();return;}
        const matches=searchStudents.filter(student=>normalize([student.identifier,student.name,student.khmer].join(' ')).includes(query));
        summary.textContent=matches.length?`${matches.length} matching student${matches.length===1?'':'s'}${matches.length>8?' · Showing first 8':''}`:'No matching returning students';
        matches.slice(0,8).forEach((student,index)=>{
            const button=document.createElement('button');button.type='button';button.className='promotion-search-student';button.id='return-search-option-'+index;
            button.setAttribute('role','option');button.setAttribute('aria-selected','false');button.tabIndex=-1;
            const avatar=document.createElement(student.photo?'img':'span');avatar.className='promotion-search-avatar';
            if(student.photo){avatar.src=student.photo;avatar.alt='';avatar.loading='lazy';}
            else{const icon=document.createElement('i');icon.className='ti ti-user';icon.setAttribute('aria-hidden','true');avatar.append(icon);}
            const info=document.createElement('span');info.className='reentry-search-person';
            const name=document.createElement('strong');name.textContent=student.name;
            const id=document.createElement('small');id.className='reentry-search-identifier';id.textContent=student.identifier+' · '+student.return_type;
            info.append(name,id);
            if(student.khmer){const khmer=document.createElement('small');khmer.className='school-profile-khmer';khmer.textContent=student.khmer;info.append(khmer);}
            const detail=document.createElement('small');detail.textContent=student.detail;info.append(detail);
            const action=document.createElement('span');action.className='reentry-search-action';action.textContent=student.can_reenter?'Re-Entry':'View';
            button.append(avatar,info,action);button.addEventListener('click',()=>selectStudent(student));results.append(button);
        });
        if(!matches.length){const empty=document.createElement('div');empty.className='promotion-search-message';empty.textContent='Try another student ID, English name or Khmer name within the selected term and campus.';results.append(empty);}
        popup.hidden=false;search.setAttribute('aria-expanded','true');
    };
    search.addEventListener('input',renderResults);search.addEventListener('focus',renderResults);
    search.addEventListener('keydown',event=>{
        if(event.isComposing||event.keyCode===229)return;
        if(event.key==='Escape'){event.preventDefault();closeResults();return;}
        if(['ArrowDown','ArrowUp'].includes(event.key)){
            event.preventDefault();if(popup.hidden)renderResults();
            const buttons=[...results.querySelectorAll('button')];if(!buttons.length)return;
            activeResult=(activeResult+(event.key==='ArrowDown'?1:-1)+buttons.length)%buttons.length;
            buttons.forEach((button,index)=>button.setAttribute('aria-selected',String(index===activeResult)));
            search.setAttribute('aria-activedescendant',buttons[activeResult].id);buttons[activeResult].scrollIntoView({block:'nearest'});
        }
        if(event.key==='Enter'&&!popup.hidden){const buttons=results.querySelectorAll('button');if(buttons.length){event.preventDefault();buttons[Math.max(0,activeResult)].click();}}
    });
    clearSearch.addEventListener('click',()=>{search.value='';closeResults();clearSearch.hidden=true;syncLabels();search.focus();});
    document.addEventListener('pointerdown',event=>{if(!search.closest('.reentry-student-search').contains(event.target))closeResults();});
    list.addEventListener('focusout',()=>requestAnimationFrame(()=>{if(!search.closest('.reentry-student-search').contains(document.activeElement))closeResults();}));
    clearSearch.hidden=!search.value;
    form.elements.term_assignment_id.addEventListener('change',()=>{
        const url=new URL(window.location.href);url.search='';url.searchParams.set('target_term',form.elements.term_assignment_id.value);url.searchParams.set('open_reentry','1');window.location.assign(url);
    });
    ['input','change','focusin','focusout'].forEach(type=>page.addEventListener(type,syncLabels,true));
    let submitting=false;
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(submitting)return;
        calendar.sync();
        const invalid=[...form.querySelectorAll('select[required],input[required],textarea')].find(input=>!input.checkValidity());
        if(invalid){
            const label=invalid.closest('.scholarship-field')?.querySelector('label')?.textContent.replace(' *','')||'Required field';
            await Swal.fire({target:modalElement,icon:'warning',title:'Check re-entry details',text:invalid.validationMessage||`Choose ${label}.`,confirmButtonText:'Review'});
            (pickers.get(invalid)?.button??invalid).focus();return;
        }
        const student=JSON.parse(source.selectedOptions[0].dataset.student);
        const content=document.createElement('div');content.className='text-start';
        for(const [label,value] of [['Student',student.identifier+' / '+student.name],['Return term',form.elements.term_assignment_id.selectedOptions[0].textContent],['Campus',form.elements.campus_id.selectedOptions[0].textContent],['Level / Class / Type / Group',['level_id','class_id','class_type_id','group_id'].map(key=>form.elements[key].selectedOptions[0].textContent).join(' / ')],['Re-entry date',page.querySelector('#reentry-date').value]]){
            const line=document.createElement('p'),strong=document.createElement('strong');strong.textContent=label+': ';line.append(strong,document.createTextNode(value));content.append(line);
        }
        const confirm=await Swal.fire({target:modalElement,title:'Confirm student re-entry?',html:content,icon:'question',showCancelButton:true,confirmButtonText:'Confirm Re-Entry',cancelButtonText:'Keep editing'});
        if(!confirm.isConfirmed)return;
        submitting=true;form.querySelectorAll('button').forEach(button=>button.disabled=true);
        Swal.fire({target:modalElement,title:'Saving re-entry',text:'Creating the enrollment and recording the return history.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
        HTMLFormElement.prototype.submit.call(form);
    });
    form.noValidate=true;
    syncStudent();syncStatus();syncLabels();
    if(modalElement.dataset.open==='true'||new URLSearchParams(location.search).get('open_reentry')==='1')modal.show();
    if(page.dataset.success)Swal.fire({icon:'success',title:'Student re-entry completed',text:page.dataset.success});
    window.addEventListener('pageshow',event=>{if(event.persisted){submitting=false;form.querySelectorAll('button').forEach(button=>button.disabled=false);Swal.close();}});
}
