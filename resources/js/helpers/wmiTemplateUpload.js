export function setupWmiTemplateUpload(form){
    const wrapper=form.querySelector('[data-template-upload]');if(!wrapper)return;
    const input=wrapper.querySelector('[data-template-file]'),zone=wrapper.querySelector('[data-template-dropzone]'),list=wrapper.querySelector('[data-template-file-list]'),status=wrapper.querySelector('[data-template-status]');
    const emptyText=status.textContent;let selected=null,preview=null;
    const editable=()=>!input.matches(':disabled')&&!form.dataset.uploadBusy;
    const element=(tag,className,text)=>{const node=document.createElement(tag);if(className)node.className=className;if(text!==undefined)node.textContent=text;return node;};
    const release=()=>{if(preview)URL.revokeObjectURL(preview);preview=null;};
    const render=()=>{
        release();list.replaceChildren();zone.classList.toggle('has-file',Boolean(selected));zone.classList.remove('is-invalid');input.setCustomValidity('');
        status.classList.remove('text-danger');status.textContent=selected?'File ready to upload. Save the template to apply it.':emptyText;
        wrapper.dispatchEvent(new CustomEvent('wmi-template-selected',{detail:{file:selected}}));
        if(!selected)return;
        const pdf=/\.pdf$/i.test(selected.name),type=pdf?'application/pdf':({png:'image/png',jpg:'image/jpeg',jpeg:'image/jpeg',webp:'image/webp'}[selected.name.split('.').pop().toLowerCase()]);
        preview=URL.createObjectURL(new Blob([selected],{type}));
        const item=element('div','premium-document-file-item'),icon=element('span','document-file-icon');
        if(pdf){const glyph=element('i','ti ti-file-type-pdf');glyph.setAttribute('aria-hidden','true');icon.append(glyph);}else{const image=element('img','wmi-template-thumbnail');image.src=preview;image.alt='Selected certificate template';icon.append(image);}
        const details=element('div','document-file-details'),name=element('div','document-file-name',selected.name),meta=element('div','document-file-meta',`${selected.size<1048576?Math.max(1,Math.ceil(selected.size/1024))+' KB':(selected.size/1048576).toFixed(2)+' MB'} · Ready to upload`);name.title=selected.name;details.append(name,meta);
        const view=element('a','btn btn-sm btn-outline-primary','View');view.href=preview;view.target='_blank';view.rel='noopener';view.setAttribute('aria-label',`Preview ${selected.name}`);
        view.addEventListener('click',event=>{event.preventDefault();wrapper.querySelector('[data-template-preview]')?.click();});
        const remove=element('button','document-file-remove');remove.type='button';remove.setAttribute('aria-label',`Remove ${selected.name}`);remove.innerHTML='<i class="ti ti-x" aria-hidden="true"></i>';remove.addEventListener('click',()=>{if(!editable())return;selected=null;input.value='';render();zone.focus();});
        item.append(icon,details,view,remove);list.append(item);
    };
    const error=message=>{zone.classList.add('is-invalid');status.classList.add('text-danger');status.textContent=message;input.setCustomValidity(message);};
    const choose=files=>{
        if(!editable()||!files?.length)return;
        const file=files[0];
        if(files.length>1||!file.size||file.size>15*1024*1024||!/\.(pdf|png|jpe?g|webp)$/i.test(file.name)){
            selected=null;input.value='';render();error('Choose one single-page PDF, JPG, PNG or WebP file, up to 15 MB.');return;
        }
        selected=file;const transfer=new DataTransfer();transfer.items.add(file);input.files=transfer.files;render();
    };
    zone.addEventListener('click',event=>{if(!event.target.closest('[data-template-preview]')&&editable())input.click();});
    zone.addEventListener('keydown',event=>{if(event.target===zone&&['Enter',' '].includes(event.key)){event.preventDefault();if(editable())input.click();}});
    zone.addEventListener('dragover',event=>{event.preventDefault();if(editable())zone.classList.add('is-dragging');});
    zone.addEventListener('dragleave',event=>{if(!zone.contains(event.relatedTarget))zone.classList.remove('is-dragging');});
    zone.addEventListener('drop',event=>{event.preventDefault();zone.classList.remove('is-dragging');choose(event.dataTransfer?.files||[]);});
    zone.addEventListener('paste',event=>{
        const clipboard=event.clipboardData,direct=[...(clipboard?.files||[])],files=direct.length?direct:[...(clipboard?.items||[])].filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);
        if(files.length){event.preventDefault();choose(files);}
    });
    input.addEventListener('change',()=>{if(input.files.length)choose([...input.files]);else{selected=null;render();}});
    input.addEventListener('invalid',event=>{event.preventDefault();if(!input.validationMessage||input.validity.valueMissing)error('Select a certificate template before saving.');zone.focus();});
    window.addEventListener('pagehide',release);
    window.addEventListener('pageshow',event=>{if(event.persisted)render();});
}
