import {showError} from './helpers/sweet-alert2.js';
import {setupReferralDocumentTools} from './helpers/referralDocumentTools.js';
import {setupReferralRibbon} from './helpers/referralRibbon.js';

export function setupReferralIntake(root,combos,sync) {
    const modal=root.querySelector('#supportReferralModal');if(!modal)return;
    const form=modal.querySelector('form'),editor=form.querySelector('[data-referral-editor]');if(!editor)return;
    const card=form.querySelector('[data-referral-student-card]');
    let profileRequest,profileReady=false,profileLoaded=false,parents={};
    form.addEventListener('referral-filters-changing',()=>{profileRequest?.abort();card.hidden=true;profileReady=false;parents={};form.querySelectorAll('[name="parent_selection[]"]').forEach(input=>{if(profileLoaded)input.checked=false;input.disabled=true;});});
    form.addEventListener('student-referral-selected',async event=>{
        profileRequest?.abort();profileRequest=new AbortController();const signal=profileRequest.signal;profileReady=false;card.hidden=true;
        const url=new URL(modal.dataset.referralStudentUrl,location.origin);url.searchParams.set('program',root.dataset.program);url.searchParams.set('campus_id',form.elements.campus_id.value);url.searchParams.set('enrollment_id',event.detail.enrollment_id);
        try{
            const response=await fetch(url,{headers:{Accept:'application/json'},signal}),data=await response.json();if(!response.ok)throw Error(data.message||'Unable to load student information.');if(signal.aborted)return;
            card.querySelectorAll('[data-student-info]').forEach(node=>node.textContent=data.student[node.dataset.studentInfo]||'Not recorded');
            card.querySelector('[data-referral-placement]').textContent=[data.student.academic_label,data.student.campus,data.student.class_label,data.student.group].filter(Boolean).join(' · ');
            const photo=card.querySelector('[data-referral-photo]');photo.replaceChildren();
            if(data.student.photo_url){const img=document.createElement('img');img.src=data.student.photo_url;img.alt=data.student.student_name||'Student photo';img.addEventListener('error',()=>{photo.textContent='No photo';},{once:true});photo.append(img);}else photo.textContent='No photo';
            parents=data.parents||{};
            form.querySelectorAll('[data-referral-parent]').forEach(block=>block.querySelectorAll('[data-parent-info]').forEach(node=>node.textContent=parents[block.dataset.referralParent]?.[node.dataset.parentInfo]||'Not recorded'));
            card.hidden=false;profileReady=true;profileLoaded=true;
            refresh();
            const picker=form.querySelector('[data-premium-student-field]');
            if(picker){const display=picker.querySelector('[data-student-display]');display.textContent=[data.student.student_code,data.student.student_name].filter(Boolean).join(' · ');display.title=display.textContent;picker.classList.add('has-value');picker.querySelector('[data-student-selected]').textContent='Student selected.';}
        }catch(error){if(error.name!=='AbortError')showError('Student information',error.message);}
    });
    const selected=name=>form.elements[name],issue=selected('specific_ids[]'),category=selected('category_id'),level=selected('level_id'),consequence=selected('consequence_id');
    const people=form.querySelector('[data-referral-people]');
    const refreshHomeroom=()=>{
        const enabled=[...people.selectedOptions].some(option=>option.value==='homeroom'),block=form.querySelector('[data-referral-homeroom]');
        block.hidden=!enabled;block.querySelectorAll('input').forEach(input=>{input.disabled=!enabled;input.required=enabled;});
    };
    people.addEventListener('change',refreshHomeroom);refreshHomeroom();
    const refresh=()=>{
        [...issue.options].forEach(option=>{option.disabled=option.hidden=option.dataset.parent!==category.value;if(option.disabled)option.selected=false;});combos.get(issue).sync();sync(issue.closest('.sd-field'));
        const discipline=selected('kind').value==='discipline';
        [...consequence.options].forEach(option=>{const levels=JSON.parse(option.dataset.levels||'[]');option.disabled=option.hidden=Boolean(option.value)&&(!discipline||(level.value&&levels.length&&!levels.includes(Number(level.value))));if(option.disabled)option.selected=false;});
        combos.get(consequence).sync();sync(consequence.closest('.sd-field'));
        const option=consequence.selectedOptions[0],available=[...consequence.options].some(item=>item.value&&!item.disabled);
        const hint=!discipline?'Consequences are available for discipline cases.':!available?'No active consequences match this level. Check Consequence Settings.':'Select an issue level for the proposed consequence. Consequences are not applied automatically.';
        form.querySelector('[data-referral-consequence]').textContent=consequence.value?`${option.dataset.description||''} This consequence is a proposal and requires review. ${!level.value?'Select an issue level. ':''}${option.dataset.document==='1'?'A supporting document is required.':''}`:hint;
        const audience=selected('meeting_audience').value;
        const guardian=['guardian','student_guardian'].includes(audience),withParent=['parent','student_parent'].includes(audience);
        form.querySelector('[data-referral-parent-selection]').hidden=!withParent;
        form.querySelectorAll('[name="parent_selection[]"]').forEach(input=>{
            const contact=parents[input.value],available=profileReady&&Boolean(contact?.name_en||contact?.name_kh||contact?.phone);
            input.disabled=!withParent||!available;input.closest('[data-referral-parent]').classList.toggle('is-unavailable',!available);
        });
        form.querySelectorAll('[data-referral-guardian]').forEach(field=>{
            field.hidden=!guardian;field.querySelectorAll('input[name],select[name]').forEach(input=>{
                input.disabled=!guardian;
                if(input.matches('select')){input.dataset.disciplineRequired=String(guardian);const api=combos.get(input);if(api)api.toggle.disabled=!guardian;}
                else input.required=guardian;
            });
        });
        const manager=form.querySelector(`[data-referral-manage-${selected('kind').value}]`).value==='1';
        [...selected('intake_status').options].forEach(option=>{option.hidden=false;option.disabled=Boolean(option.value)&&!manager;});
        if(!manager)selected('intake_status').value='';combos.get(selected('intake_status')).sync();sync(selected('intake_status').closest('.sd-field'));
        form.querySelector('[data-referral-status-permission]').hidden=manager;
        const closed=selected('intake_status').value==='closed';form.querySelector('[data-referral-closure]').hidden=!closed;selected('closure_summary').required=closed;
    };
    for(const name of ['category_id','level_id','consequence_id','meeting_audience','kind','intake_status'])selected(name).addEventListener('change',refresh);
    refresh();
    const images=[],objectUrls=[],imageInput=form.querySelector('[data-editor-image-files]');
    const assignFiles=(input,files)=>{const transfer=new DataTransfer();files.forEach(file=>transfer.items.add(file));input.files=transfer.files;};
    const editors=[...form.querySelectorAll('[data-referral-editor-field]')].map(field=>{
        const editor=field.querySelector('[data-referral-editor]'),html=field.querySelector('[data-referral-html]'),picker=field.querySelector('[data-editor-image-picker]');
        editor.replaceChildren(field.querySelector('[data-referral-editor-initial]').content.cloneNode(true));
        const save=()=>{html.value=editor.innerHTML;};save();
        let range;
        const styles=[...field.querySelectorAll('[data-editor-command]')];
        const remember=()=>{
            const selection=window.getSelection();
            if(selection.rangeCount&&editor.contains(selection.anchorNode)&&editor.contains(selection.focusNode)){
                range=selection.getRangeAt(0).cloneRange();
                styles.forEach(button=>button.setAttribute('aria-pressed',String(document.queryCommandState(button.dataset.editorCommand))));
            }
        };
        const restore=()=>{editor.focus();if(range&&editor.contains(range.commonAncestorContainer)){const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);}};
        const command=(name,value)=>{restore();document.execCommand(name,false,value);remember();save();};
        editor.addEventListener('keyup',remember);editor.addEventListener('mouseup',remember);editor.addEventListener('input',()=>{remember();save();});editor.addEventListener('blur',remember);
        styles.forEach(button=>{button.addEventListener('mousedown',event=>event.preventDefault());button.addEventListener('click',()=>command(button.dataset.editorCommand));});
        field.querySelector('[data-editor-font]').addEventListener('change',event=>command('fontName',event.target.value));
        field.querySelector('[data-editor-size]').addEventListener('change',event=>{
            if(!event.target.checkValidity())return;
            command('fontSize','7');
            editor.querySelectorAll('font[size="7"]').forEach(node=>{node.removeAttribute('size');node.style.fontSize=`${event.target.value}pt`;});save();
        });
        const insertImage=file=>{
            if(images.length>=5||file.size>10*1024*1024||!['image/jpeg','image/png','image/webp'].includes(file.type)){showError('Choose an image','Use up to 5 JPG, PNG or WebP images across both editors, each under 10 MB.');return;}
            const index=images.length;images.push(file);assignFiles(imageInput,images);const url=URL.createObjectURL(file);objectUrls.push(url);
            restore();const image=document.createElement('img');image.src=url;image.alt='Meeting attachment';image.dataset.imageIndex=String(index);
            const selection=window.getSelection();if(selection.rangeCount&&editor.contains(selection.anchorNode)){const r=selection.getRangeAt(0);r.deleteContents();r.insertNode(image);r.setStartAfter(image);r.collapse(true);selection.removeAllRanges();selection.addRange(r);}else editor.append(image);
            remember();save();
        };
        field.querySelector('[data-editor-image-button]').addEventListener('click',()=>{remember();picker.click();});picker.addEventListener('change',()=>{if(picker.files[0])insertImage(picker.files[0]);picker.value='';});
        editor.addEventListener('paste',event=>{event.preventDefault();const files=[...event.clipboardData.items].filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);if(files.length)files.forEach(insertImage);else command('insertText',event.clipboardData.getData('text/plain'));});
        editor.addEventListener('dragover',event=>event.preventDefault());editor.addEventListener('drop',event=>{event.preventDefault();[...event.dataTransfer.files].forEach(insertImage);});
        setupReferralDocumentTools(field,editor,{restore,remember,command,save});
        setupReferralRibbon(field,editor,{restore,remember,command,save});
        return {editor,save};
    });
    const zone=form.querySelector('[data-referral-drop]'),filesInput=form.querySelector('[data-referral-files]'),fileList=form.querySelector('[data-referral-file-list]');let files=[];
    const renderFiles=()=>{assignFiles(filesInput,files);fileList.replaceChildren();files.forEach((file,index)=>{const item=document.createElement('li'),text=document.createElement('span'),remove=document.createElement('button');text.textContent=`${file.name} · ${Math.ceil(file.size/1024)} KB`;remove.type='button';remove.textContent='Remove';remove.className='btn btn-sm btn-ghost-danger';remove.addEventListener('click',()=>{files.splice(index,1);renderFiles();});item.append(text,remove);fileList.append(item);});};
    const addFiles=added=>{const valid=added.every(file=>file.size<=10*1024*1024&&['image/jpeg','image/png','image/webp','application/pdf'].includes(file.type));if(!valid||files.length+added.length>10){showError('Choose supporting files','Use up to 10 images or PDFs, each under 10 MB.');renderFiles();return;}files.push(...added);renderFiles();};
    form.querySelector('[data-referral-browse]').addEventListener('click',()=>filesInput.click());filesInput.addEventListener('change',()=>addFiles([...filesInput.files]));
    zone.addEventListener('dragover',event=>{event.preventDefault();zone.classList.add('is-dragging');});zone.addEventListener('dragleave',()=>zone.classList.remove('is-dragging'));zone.addEventListener('drop',event=>{event.preventDefault();zone.classList.remove('is-dragging');addFiles([...event.dataTransfer.files]);});
    form.addEventListener('submit',event=>{
        editors.forEach(item=>item.save());
        if(!profileReady||!selected('enrollment_id').value){event.preventDefault();showError('Select a student','Choose a student and wait for their information card to load.');return;}
        if(['parent','student_parent'].includes(selected('meeting_audience').value)&&!form.querySelector('[name="parent_selection[]"]:checked:not(:disabled)')){event.preventDefault();showError('Select a parent','Select Mother, Father, or both to attend the meeting.');form.querySelector('[data-referral-parent-selection]').scrollIntoView({block:'center',behavior:'smooth'});return;}
        if(!editor.textContent.trim()||editor.textContent.length>8000){event.preventDefault();showError('Purpose of the Meeting','Enter the purpose of the meeting, up to 8,000 characters.');editor.focus();return;}
        const comment=editors[1].editor;if(comment.textContent.length>4000){event.preventDefault();showError('Additional Comment','Enter up to 4,000 characters.');comment.focus();return;}
        if(consequence.value&&!level.value){event.preventDefault();showError('Issue level required','Select an issue level for the proposed consequence.');combos.get(level).toggle.focus();return;}
        if(consequence.value&&consequence.selectedOptions[0].dataset.document==='1'&&!files.length&&!images.length){event.preventDefault();showError('Supporting document required','Attach a supporting image or PDF for this consequence.');}
    });
    window.addEventListener('pagehide',()=>objectUrls.forEach(url=>URL.revokeObjectURL(url)),{once:true});
}
