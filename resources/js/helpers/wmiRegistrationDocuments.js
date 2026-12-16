export function setupWmiRegistrationDocuments(form) {
    const input=form.querySelector('#wmiRegDocuments');
    const drop=form.querySelector('[data-registration-document-drop]');
    const previews=form.querySelector('[data-registration-document-previews]');
    const error=form.querySelector('#wmiRegDocumentsError');
    const existingHint=form.querySelector('[data-registration-document-existing]');
    let files=[],existing=[],urls=[];
    const render=()=>{
        urls.forEach(url=>URL.revokeObjectURL(url));urls=[];previews.replaceChildren();
        const transfer=new DataTransfer();files.forEach(file=>transfer.items.add(file));input.files=transfer.files;
        input.required=!input.disabled&&!existing.length;
        existingHint.hidden=!existing.length;
        existingHint.textContent=files.length?'New uploads will replace the saved documents when you save.':`${existing.length} saved document(s) will be kept unless new files are uploaded.`;
        (files.length?files:existing).forEach((file,index)=>{
            const card=document.createElement('div');card.className='wmi-reference-file';
            if(file instanceof File){
                if(file.type.startsWith('image/')){const img=document.createElement('img');img.alt='Selected reference document';const url=URL.createObjectURL(file);urls.push(url);img.src=url;card.append(img);}
                const name=document.createElement('span');name.textContent=file.name;card.append(name);
                const remove=document.createElement('button');remove.type='button';remove.className='btn btn-sm btn-outline-danger';remove.textContent='Remove';remove.setAttribute('aria-label',`Remove ${file.name}`);
                remove.addEventListener('click',()=>{files.splice(index,1);render();});card.append(remove);
            }else{
                const link=document.createElement('a');link.textContent=file.name;link.href=file.url;link.target='_blank';link.rel='noopener';card.append(link);
            }
            previews.append(card);
        });
        input.dispatchEvent(new Event('wmi-documents-updated',{bubbles:true}));
    };
    const add=incoming=>{
        if(input.disabled)return;
        const selected=[...incoming];let message='';
        if(files.length+selected.length>5)message='Upload up to 5 reference documents.';
        else if(selected.some(file=>!['image/jpeg','image/png','image/webp','application/pdf'].includes(file.type)||file.size>10*1024*1024))message='Choose JPG, PNG, WebP or PDF files up to 10 MB each.';
        error.textContent=message;error.hidden=!message;
        if(!message)files.push(...selected);
        render();
    };
    input.addEventListener('click',event=>event.stopPropagation());
    input.addEventListener('change',()=>add(input.files));
    drop.addEventListener('click',()=>{if(!input.disabled)input.click();});
    drop.addEventListener('keydown',event=>{if(['Enter',' '].includes(event.key)){event.preventDefault();if(!input.disabled)input.click();}});
    for(const type of ['dragenter','dragover'])drop.addEventListener(type,event=>{event.preventDefault();drop.classList.add('is-dragging');});
    for(const type of ['dragleave','drop'])drop.addEventListener(type,event=>{event.preventDefault();drop.classList.remove('is-dragging');});
    drop.addEventListener('drop',event=>add(event.dataTransfer.files));
    drop.addEventListener('paste',event=>{const pasted=[...event.clipboardData.items].filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);if(pasted.length){event.preventDefault();add(pasted);}});
    return {
        reset(saved=[]){files=[];existing=saved;error.hidden=true;render();},
        setSource(other){input.disabled=!other;input.required=other&&!existing.length;},
        files(){return input.disabled?[]:files;},
        dispose(){urls.forEach(url=>URL.revokeObjectURL(url));urls=[];},
    };
}
