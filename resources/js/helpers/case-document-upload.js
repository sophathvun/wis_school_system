import {showError} from './sweet-alert2.js';

export function setupCaseDocumentUpload(form){
    if(!form)return;
    const zone=form.querySelector('[data-case-document-dropzone]'),input=form.querySelector('[data-case-document-input]'),list=form.querySelector('[data-case-document-list]'),status=form.querySelector('[data-case-document-status]'),submit=form.querySelector('[data-case-document-submit]');
    let files=[];
    const size=bytes=>bytes<1048576?`${Math.max(1,Math.round(bytes/1024))} KB`:`${(bytes/1048576).toFixed(2)} MB`;
    const render=()=>{
        const transfer=new DataTransfer();files.forEach(file=>transfer.items.add(file));input.files=transfer.files;list.replaceChildren();
        files.forEach((file,index)=>{
            const item=document.createElement('div');item.className='premium-document-file-item';
            const icon=document.createElement('span');icon.className='document-file-icon';const glyph=document.createElement('i');glyph.className=`ti ${/\.pdf$/i.test(file.name)?'ti-file-type-pdf':'ti-photo'}`;glyph.setAttribute('aria-hidden','true');icon.append(glyph);
            const text=document.createElement('div');text.className='document-file-details';const name=document.createElement('div');name.className='document-file-name';name.textContent=file.name;name.title=file.name;
            const meta=document.createElement('div');meta.className='document-file-meta';meta.textContent=`${size(file.size)} · Ready to upload`;text.append(name,meta);
            const remove=document.createElement('button');remove.type='button';remove.className='document-file-remove';remove.setAttribute('aria-label',`Remove ${file.name}`);remove.innerHTML='<i class="ti ti-x" aria-hidden="true"></i>';
            remove.addEventListener('click',()=>{files.splice(index,1);render();zone.focus();});item.append(icon,text,remove);list.append(item);
        });
        submit.disabled=!files.length;zone.classList.toggle('has-file',Boolean(files.length));status.textContent=files.length?`${files.length} ${files.length===1?'file':'files'} selected · ${size(files.reduce((total,file)=>total+file.size,0))}`:'No files selected.';
    };
    const add=incoming=>{
        const added=[...incoming];if(!added.length)return;
        if(added.some(file=>! /\.(pdf|jpe?g|png|webp)$/i.test(file.name)||file.size>10485760||!file.size)){showError('Choose supported documents','Use PDF, JPG, PNG or WebP files, each up to 10 MB.');render();return;}
        const keys=new Set(files.map(file=>`${file.name}:${file.size}:${file.lastModified}`));const unique=added.filter(file=>{const key=`${file.name}:${file.size}:${file.lastModified}`;if(keys.has(key))return false;keys.add(key);return true;});
        if(files.length+unique.length>10){showError('Too many documents','Choose up to 10 files per upload.');render();return;}
        files.push(...unique);render();
    };
    zone.addEventListener('click',event=>{if(!event.target.closest('button'))input.click();});
    zone.addEventListener('keydown',event=>{if(event.target===zone&&['Enter',' '].includes(event.key)){event.preventDefault();input.click();}});
    zone.addEventListener('dragover',event=>{event.preventDefault();zone.classList.add('is-dragging');});
    zone.addEventListener('dragleave',event=>{if(!zone.contains(event.relatedTarget))zone.classList.remove('is-dragging');});
    zone.addEventListener('drop',event=>{event.preventDefault();zone.classList.remove('is-dragging');add(event.dataTransfer?.files||[]);});
    document.addEventListener('paste',event=>{
        if(form.closest('[data-case-panel]').hidden||event.defaultPrevented||event.target.closest('input,textarea,[contenteditable=true]'))return;
        const pasted=event.clipboardData?.files;if(pasted?.length){event.preventDefault();add(pasted);}
    });
    input.addEventListener('change',()=>add(input.files));
    form.addEventListener('submit',event=>{
        if(!files.length){event.preventDefault();zone.focus();return;}
        submit.disabled=true;submit.textContent='Uploading…';
    });
    window.addEventListener('pageshow',()=>{submit.textContent='Upload Documents';submit.disabled=!files.length;});
}
