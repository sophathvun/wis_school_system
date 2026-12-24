import Swal from 'sweetalert2';
import {Modal} from 'bootstrap';
import {setupWmiYearPicker} from './wmiYearPicker.js';
import {findSheetCorners,alignSheet,validCorners} from './answerSheetAlignment.js';

export function setupWmiAnswerSheets(){
    const root=document.querySelector('[data-wmi-answer-sheets]');if(!root)return;
    const csrf=document.querySelector('meta[name=csrf-token]')?.content;
    const api=async(url,data)=>{
        const response=await fetch(url,{method:data?'POST':'GET',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf},body:data});
        const result=await response.json();if(!response.ok)throw Error(Object.values(result.errors||{}).flat().join('\n')||result.message||'This action could not be completed.');return result;
    };
    const error=e=>Swal.fire({icon:'error',title:'WMI Answer Sheets',text:e.message});
    const success=result=>Swal.fire({icon:'success',title:'Saved',text:result.message});
    const filterToggle=root.querySelector('[data-wmi-answer-filter-toggle]');
    filterToggle?.addEventListener('click',()=>{const content=document.getElementById('wmiAnswerFilters');content.hidden=!content.hidden;filterToggle.setAttribute('aria-expanded',String(!content.hidden));filterToggle.setAttribute('aria-label',`${content.hidden?'Expand':'Collapse'} answer sheet filters`);filterToggle.querySelector('i').className=`ti ti-chevron-${content.hidden?'down':'up'}`;});
    const list=root.querySelector('[data-wmi-answer-list]'),fullscreen=root.querySelector('[data-wmi-answer-fullscreen]');
    const setFullscreen=active=>{list.classList.toggle('is-fullscreen',active);document.body.classList.toggle('wmi-answer-fullscreen-open',active);fullscreen.setAttribute('aria-pressed',String(active));fullscreen.querySelector('span').textContent=active?'Exit Full Screen':'Full Screen';fullscreen.querySelector('i').className=`ti ti-${active?'minimize':'maximize'} me-1`;};
    fullscreen?.addEventListener('click',()=>setFullscreen(!list.classList.contains('is-fullscreen')));
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&list?.classList.contains('is-fullscreen')){setFullscreen(false);fullscreen.focus();}});
    root.querySelectorAll('[data-wmi-answer-preview]').forEach(button=>button.addEventListener('click',async()=>{button.disabled=true;try{const result=await api(button.dataset.wmiAnswerPreview);const preview=document.getElementById('wmiAnswerPreview');preview.querySelector('[data-wmi-answer-preview-title]').textContent=result.title;preview.querySelector('[data-wmi-answer-preview-image]').innerHTML=result.svg;Modal.getOrCreateInstance(preview).show();}catch(e){await error(e);}finally{button.disabled=false;}}));
    const panel=new URLSearchParams(location.search).get('panel'),autoModal=panel==='key'?'wmiAnswerKey':panel==='setup'?'wmiAnswerSetup':null;
    const keyModal=document.getElementById('wmiAnswerKey');
    let refreshKeyState=()=>{};
    if(keyModal){
        const points=[...keyModal.querySelectorAll('[name="points[]"]')],total=keyModal.querySelector('[data-wmi-key-total]'),fill=keyModal.querySelector('[data-wmi-key-fill-points]');
        const draft=keyModal.querySelector('#wmiAnswerKeyDraftForm'),approve=keyModal.querySelector('[form="wmiAnswerKeyApproveForm"]'),note=keyModal.querySelector('[data-wmi-key-save-state]');
        const signature=()=>JSON.stringify([...draft.querySelectorAll('[name="answers[]"],[name="points[]"]')].map(input=>input.value)),saved=signature();
        refreshKeyState=()=>{const dirty=signature()!==saved,complete=draft.dataset.keySavedComplete==='1',approved=draft.dataset.keyApproved==='1';if(approve){approve.disabled=dirty||!complete||approved;approve.title=dirty||!complete?'Save Draft Key before approving.':approved?'This saved key is already approved.':'';}note.textContent=dirty?'Unsaved changes. Click Save Draft Key, then approve the saved key.':!complete?'Enter every answer and score, then click Save Draft Key before approval.':approved?'This saved answer key is approved.':'Draft saved. You can now click Approve Saved Key.';note.classList.toggle('text-warning',dirty||!complete);};
        const update=()=>{const sum=points.reduce((value,input)=>value+Number(input.value||0),0);total.textContent=`Total: ${Number(sum.toFixed(2))} / 100 points maximum`;total.classList.toggle('text-danger',sum>100);refreshKeyState();};
        draft.addEventListener('input',update);draft.addEventListener('change',update);keyModal.querySelector('[data-wmi-key-fill]')?.addEventListener('click',()=>{if(!fill.reportValidity())return;points.forEach(input=>input.value=fill.value);update();});update();
    }
    if(autoModal&&document.getElementById(autoModal)){Modal.getOrCreateInstance(document.getElementById(autoModal)).show();const clean=new URL(location.href);clean.searchParams.delete('panel');history.replaceState(null,'',clean);}
    root.querySelectorAll('[data-answer-filter]').forEach(select=>{
        setupWmiYearPicker(select,select.dataset.answerFilter);
        select.addEventListener('change',()=>{
            const form=select.form;
            if(['wmi_year_id','grade'].includes(select.name))form.elements.paper_id.value='';
            if(select.name==='wmi_year_id'&&form.elements.wmi_exam_center_id)form.elements.wmi_exam_center_id.value='';
            if(select.name==='wmi_year_id'&&form.elements.grade)form.elements.grade.value='';
            if(select.name!=='room_no'&&form.elements.room_no)form.elements.room_no.value='';
            form.requestSubmit();
        });
    });
    const setup=document.querySelector('#wmiAnswerSetup [data-answer-setup]');
    setup?.querySelectorAll('[data-answer-setup-picker]').forEach(select=>setupWmiYearPicker(select,select.dataset.answerSetupPicker,select.name==='grade'?'ti-school':select.name==='set'?'ti-files':'ti-list-letters'));
    if(setup){const version=setup.elements.version.value;for(const name of ['grade','set'])setup.elements[name].addEventListener('change',()=>{
        setup.elements.version.value=['grade','set'].every(key=>setup.elements[key].value===setup.elements[key].dataset.original)?version:'0';
    });}
    document.querySelector('#wmiAnswerPrint [data-answer-select-all]')?.addEventListener('change',event=>document.querySelectorAll('#wmiAnswerPrint [name="candidate_ids[]"]:not(:disabled)').forEach(c=>c.checked=event.target.checked));
    const printScope=document.getElementById('wmiPrintScope');
    let printSelectionValid=()=>true;
    if(printScope){
        const sets=document.getElementById('wmiPrintSets'),multiple=document.querySelector('[data-wmi-multiple-papers]'),form=printScope.form,checkboxes=[...multiple.querySelectorAll('[name="paper_ids[]"]')],status=multiple.querySelector('[data-wmi-print-paper-status]'),summary=document.querySelector('[data-wmi-print-multiple-summary]'),original=document.querySelector('[data-wmi-print-original-summary]');
        let request=0,timer=null,summaryReady=false;
        const validation=()=>{const groups=new Map();checkboxes.filter(c=>c.checked).forEach(c=>{const group=groups.get(c.dataset.grade)||[];group.push(c.dataset.set);groups.set(c.dataset.grade,group);});if(!groups.size)return 'Select at least one paper.';if(new Set([...groups.values()].map(group=>group.sort().join(''))).size>1)return 'Select Set A and Set B for every grade, or the same single set for every grade.';return '';};
        printSelectionValid=()=>{if(sets.value!=='multiple')return true;const message=validation();if(message||!summaryReady){error(Error(message||'Wait for the matching student summary before printing.'));return false;}return true;};
        const refresh=async()=>{const token=++request;summaryReady=false;const message=validation();summary.replaceChildren();if(message){status.textContent=message;status.className='small mt-2 mb-0 text-warning';return;}status.textContent='Loading matching students…';try{const result=await api(multiple.dataset.summaryUrl,new FormData(form));if(token!==request||sets.value!=='multiple')return;const heading=document.createElement('div');heading.className='p-3 bg-blue-lt rounded-top fw-semibold';heading.textContent=`Matching Students · Number of Candidates: ${result.total}`;const overflow=document.createElement('div');overflow.className='table-responsive';const table=document.createElement('table');table.className='table table-sm mb-0';const head=table.createTHead().insertRow();for(const label of ['Exam Center','Room','Grade','Number of Candidates']){const th=document.createElement('th');th.textContent=label;if(label==='Number of Candidates')th.className='text-end';head.append(th);}const body=table.createTBody();for(const room of result.rooms){const row=body.insertRow();for(const value of [room.center,room.room,room.grade,room.count])row.insertCell().textContent=value;row.lastElementChild.className='text-end fw-semibold';}if(!result.rooms.length){const cell=body.insertRow().insertCell();cell.colSpan=4;cell.textContent='No candidates match the selected papers and filters.';}const footer=table.createTFoot().insertRow();footer.className='bg-blue-lt fw-bold';const totalLabel=footer.insertCell();totalLabel.colSpan=3;totalLabel.textContent='Total Candidates';const totalCount=footer.insertCell();totalCount.className='text-end';totalCount.textContent=result.total;overflow.append(table);summary.append(heading,overflow);summaryReady=true;status.textContent=`${checkboxes.filter(c=>c.checked).length} papers selected. Candidates are counted once per student.`;status.className='small mt-2 mb-0 text-secondary';}catch(e){if(token===request){status.textContent=e.message;status.className='small mt-2 mb-0 text-danger';}}};
        const queue=()=>{summaryReady=false;++request;clearTimeout(timer);timer=setTimeout(refresh,180);};
        const update=()=>{const custom=sets.value==='multiple';if(custom)printScope.value='all';printScope.querySelector('[value="selected"]').disabled=custom;multiple.hidden=!custom;original.hidden=custom;summary.hidden=!custom;const selected=printScope.value==='selected';document.querySelector('[data-wmi-print-students]').hidden=!selected;document.querySelector('[data-wmi-print-matching]').hidden=selected;const pagination=document.querySelector('#wmiAnswerPrint .premium-pagination');if(pagination)pagination.hidden=!selected;checkboxes.forEach(c=>c.disabled=!custom);multiple.querySelectorAll('[name^="paper_versions["]').forEach(c=>c.disabled=!custom);if(custom)queue();else{++request;clearTimeout(timer);}};
        checkboxes.forEach(c=>c.addEventListener('change',queue));multiple.querySelector('[data-wmi-print-paper-all]').addEventListener('click',()=>{checkboxes.forEach(c=>c.checked=true);queue();});multiple.querySelector('[data-wmi-print-paper-clear]').addEventListener('click',()=>{checkboxes.forEach(c=>c.checked=false);queue();});multiple.querySelector('[data-wmi-print-paper-search]').addEventListener('input',event=>{const term=event.target.value.trim().toLowerCase();multiple.querySelectorAll('[data-wmi-print-paper-option]').forEach(option=>option.hidden=!option.textContent.toLowerCase().includes(term));});printScope.addEventListener('change',update);sets.addEventListener('change',update);update();
    }
    [...root.querySelectorAll('[data-answer-api-form]'),...document.querySelectorAll('#wmiAnswerSetup [data-answer-api-form],#wmiAnswerKey [data-answer-api-form],#wmiAnswerPrint [data-answer-api-form]')].forEach(form=>form.addEventListener('submit',async event=>{
        event.preventDefault();const button=form.querySelector('[type=submit]')||(form.id&&document.querySelector(`[form="${form.id}"][type=submit]`));if(!button||button.disabled||!form.reportValidity())return;
        if(form.hasAttribute('data-answer-print')&&!printSelectionValid())return;
        if(form.hasAttribute('data-answer-print')&&form.elements.scope.value!=='all'&&!form.querySelector('[name="candidate_ids[]"]:checked'))return error(Error('Select at least one candidate.'));
        if(form.dataset.answerConfirm&&!(await Swal.fire({icon:'question',title:form.dataset.answerConfirmTitle||'Approve Answer Key',text:form.dataset.answerConfirm,showCancelButton:true})).isConfirmed)return;
        const popup=form.hasAttribute('data-answer-print')?window.open('about:blank','_blank'):null;if(popup)popup.opener=null;
        button.disabled=true;
        try{const data=new FormData(form);if(form.hasAttribute('data-answer-print')&&form.elements.scope.value==='all')data.delete('candidate_ids[]');const result=await api(form.action,data);if(result.url){if(popup)popup.location=result.url;else window.location.assign(result.url);}else{await success(result);const url=new URL(location.href);if(result.paper_id){url.searchParams.set('paper_id',result.paper_id);url.searchParams.delete('grade');}if(form.id==='wmiAnswerKeyDraftForm')url.searchParams.set('panel','key');location.assign(url);}}
        catch(e){popup?.close();await error(e);}finally{button.disabled=false;refreshKeyState();}
    }));

    const photo=root.querySelector('[data-answer-photo]');
    if(photo){
        const canvas=root.querySelector('[data-answer-align]'),status=root.querySelector('[data-answer-align-status]'),upload=root.querySelector('[data-answer-upload]'),reset=root.querySelector('[data-answer-reset-corners]');
        let source=null,aligned=null,points=[],busy=false,load=0;
        const draw=()=>{canvas.width=source.width;canvas.height=source.height;const ctx=canvas.getContext('2d');ctx.drawImage(source,0,0);ctx.fillStyle='#e63946';for(const [x,y] of points){ctx.beginPath();ctx.arc(x,y,9,0,Math.PI*2);ctx.fill();}canvas.hidden=false;};
        const align=()=>{if(!validCorners(points,source.width,source.height))throw Error('Select square centers clockwise: top-left, top-right, bottom-right, bottom-left.');aligned=alignSheet(source,points);canvas.width=aligned.width;canvas.height=aligned.height;canvas.getContext('2d').drawImage(aligned,0,0);upload.disabled=false;status.textContent='Aligned. Check the image, then upload for staff review.';};
        photo.addEventListener('change',async()=>{
            const token=++load;upload.disabled=true;reset.disabled=true;source=null;aligned=null;points=[];canvas.hidden=true;const file=photo.files[0];if(!file)return;
            try{
                if(file.size>10*1024*1024||!['image/jpeg','image/png','image/webp'].includes(file.type))throw Error('Choose a JPG, PNG or WebP up to 10 MB.');
                const bitmap=await createImageBitmap(file);
                if(token!==load){bitmap.close();return;}
                if(bitmap.width*bitmap.height>24000000){bitmap.close();throw Error('Choose an image up to 24 megapixels.');}
                source=document.createElement('canvas');const scale=Math.min(1,1600/Math.max(bitmap.width,bitmap.height));source.width=Math.round(bitmap.width*scale);source.height=Math.round(bitmap.height*scale);source.getContext('2d').drawImage(bitmap,0,0,source.width,source.height);bitmap.close();
                reset.disabled=false;draw();points=findSheetCorners(source.getContext('2d').getImageData(0,0,source.width,source.height).data,source.width,source.height)||[];
                if(points.length===4)align();else{points=[];status.textContent='Click the center of each corner square: top-left, top-right, bottom-right, bottom-left.';}
            }catch(e){status.textContent=e.message;}
        });
        reset.addEventListener('click',()=>{if(!source||busy)return;points=[];aligned=null;upload.disabled=true;draw();status.textContent='Select top-left, top-right, bottom-right, then bottom-left square centers.';});
        canvas.addEventListener('click',event=>{if(!source||aligned||busy)return;const rect=canvas.getBoundingClientRect();points.push([(event.clientX-rect.left)*source.width/rect.width,(event.clientY-rect.top)*source.height/rect.height]);draw();if(points.length===4){try{align();}catch(e){points=[];draw();status.textContent=e.message;}}});
        upload.addEventListener('click',async()=>{if(!aligned||busy)return;busy=true;upload.disabled=true;photo.disabled=true;reset.disabled=true;
            try{const blob=await new Promise(resolve=>aligned.toBlob(resolve,'image/png'));const data=new FormData();data.set('image',blob,'aligned.png');await success(await api(upload.dataset.answerUpload,data));location.reload();}
            catch(e){await error(e);}finally{busy=false;upload.disabled=false;photo.disabled=false;reset.disabled=false;}
        });
    }

    const element=document.getElementById('wmiAnswerReview'),modal=Modal.getOrCreateInstance(element),review=element.querySelector('form'),fields=element.querySelector('[data-answer-review-fields]'),accept=element.querySelector('[data-answer-accept]'),recheck=element.querySelector('[data-answer-recheck]');
    let active=null,reviewUrl='',busy=false;
    const open=async url=>{
        active=await api(url);reviewUrl=url;review.reset();
        element.querySelector('[data-answer-review-name]').textContent=`${active.name} · Grade ${active.grade} · Set ${active.set}`;
        element.querySelector('[data-answer-review-image]').src=active.image;element.querySelector('[data-answer-original]').href=active.image;
        element.querySelector('[data-answer-review-status]').textContent=active.status==='accepted'?'Accepted score. This scan is read-only.':active.stale?'The key or score changed. Recheck this scan before accepting.':`Check every response. Attendance detection: ${active.absence?.state||'unknown'}.`;
        const grid=element.querySelector('[data-answer-response-grid]');grid.replaceChildren();
        active.responses.forEach((answer,index)=>{const wrapper=document.createElement('label');wrapper.className='border rounded p-2';const title=document.createElement('span');title.textContent=`Q${index+1}${active.flags[index+1]?' · '+active.flags[index+1]:''}`;title.className=active.flags[index+1]?'text-warning small':'small';const select=document.createElement('select');select.className='form-select';select.name='responses[]';select.add(new Option('Blank / unmarked',''));for(const choice of active.choices)select.add(new Option(choice,choice));select.value=answer??'';wrapper.append(title,select);grid.append(wrapper);});
        review.elements.attendance.value=active.attendance||(active.absence?.state==='absent'?'absent':'present');review.elements.reason.value=active.reason||'';fields.disabled=active.status==='accepted';if(accept)accept.disabled=active.status==='accepted'||active.stale;recheck.hidden=active.status==='accepted';modal.show();
    };
    root.querySelectorAll('[data-answer-review]').forEach(button=>button.addEventListener('click',()=>open(button.dataset.answerReview).catch(error)));
    recheck.addEventListener('click',async()=>{if(!active||busy)return;busy=true;recheck.disabled=true;try{await api(active.recheck_url,new FormData());await open(reviewUrl);}catch(e){await error(e);}finally{busy=false;recheck.disabled=false;}});
    review.addEventListener('submit',async event=>{event.preventDefault();if(!active||busy||!accept||accept.disabled||!review.reportValidity())return;busy=true;accept.disabled=true;
        try{const data=new FormData(review);data.set('version',active.score_version);await success(await api(active.url,data));location.reload();}catch(e){await error(e);}finally{busy=false;accept.disabled=false;}
    });
}
