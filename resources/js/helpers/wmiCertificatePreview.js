import {Modal} from 'bootstrap';

let renderer;
async function loadRenderer(){
    // Bundle the worker as JavaScript. PHP's development server serves raw .mjs
    // assets with a non-JavaScript MIME type, which module workers reject.
    if(!renderer)renderer=Promise.all([import('pdfjs-dist'),import('pdfjs-dist/build/pdf.worker.min.mjs?worker&url')]).then(([pdfjs,worker])=>{
        pdfjs.GlobalWorkerOptions.workerSrc=worker.default;
        return pdfjs;
    });
    return renderer;
}

async function loadCertificate(url){
    const response=await fetch(url,{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
    if(!response.ok){
        const data=await response.json().catch(()=>({}));
        throw Error(Object.values(data.errors||{}).flat().join('\n')||data.message||'Unable to load certificate.');
    }
    return new Uint8Array(await response.arrayBuffer());
}

async function renderCertificate(bytes,scale){
    const pdfjs=await loadRenderer();
    const task=pdfjs.getDocument({data:bytes.slice(),isEvalSupported:false});
    try{
        const document=await task.promise;
        const page=await document.getPage(1),viewport=page.getViewport({scale});
        const canvas=window.document.createElement('canvas');canvas.width=Math.ceil(viewport.width);canvas.height=Math.ceil(viewport.height);
        await page.render({canvasContext:canvas.getContext('2d'),viewport,background:'#fff'}).promise;
        return canvas;
    }finally{await task.destroy();}
}

async function jpgAt300Dpi(canvas){
    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',1));
    if(!blob)throw Error('Unable to create the JPG. Please try again.');
    const bytes=new Uint8Array(await blob.arrayBuffer());
    // Canvas exports omit print density. Add the JFIF 300 DPI metadata so the
    // downloaded image retains the certificate's physical page dimensions.
    if(bytes[2]===0xff&&bytes[3]===0xe0&&String.fromCharCode(...bytes.slice(6,11))==='JFIF\0'){
        bytes[13]=1;bytes[14]=1;bytes[15]=44;bytes[16]=1;bytes[17]=44;
        return new Blob([bytes],{type:'image/jpeg'});
    }
    const density=new Uint8Array([0xff,0xe0,0,16,74,70,73,70,0,1,1,1,1,44,1,44,0,0]);
    return new Blob([bytes.slice(0,2),density,bytes.slice(2)],{type:'image/jpeg'});
}

export {loadCertificate,renderCertificate,jpgAt300Dpi};

export function setupWmiCertificatePreview(root){
    const element=document.getElementById('wmiCertificateViewer');if(!element)return;
    const modal=Modal.getOrCreateInstance(element),image=element.querySelector('[data-certificate-image]'),status=element.querySelector('[data-certificate-status]');
    const print=element.querySelector('[data-certificate-popup-print]'),jpg=element.querySelector('[data-certificate-popup-jpg]');
    let active=null,generation=0,ready=false,downloading=false;
    const setReady=value=>{ready=value;if(print)print.disabled=!value;if(jpg)jpg.disabled=!value;};
    const buttons=[...root.querySelectorAll('[data-certificate-preview]')];
    const queue=[];let running=0;
    async function drain(){
        if(running>=2||!queue.length)return;
        running++;const button=queue.shift();
        try{
            const bytes=await loadCertificate(button.dataset.certificatePreview),canvas=await renderCertificate(bytes,.32);
            const thumbnail=button.querySelector('img');thumbnail.src=canvas.toDataURL('image/jpeg',.85);thumbnail.hidden=false;
            button.querySelector('[data-thumbnail-status]').hidden=true;
        }catch(error){
            button.querySelector('[data-thumbnail-status]').textContent='Click to preview';
            button.title=error.message;
        }finally{running--;drain();}
    }
    const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
        if(entry.isIntersecting){observer.unobserve(entry.target);queue.push(entry.target);drain();}
    }),{rootMargin:'150px'});
    buttons.forEach(button=>{
        observer.observe(button);
        button.addEventListener('click',async()=>{
            active=button;const token=++generation;setReady(false);image.hidden=true;image.removeAttribute('src');
            element.querySelector('[data-certificate-student]').textContent=button.dataset.certificateName;
            status.textContent='Loading certificate…';modal.show();
            try{
                const bytes=await loadCertificate(button.dataset.certificatePreview);
                if(token!==generation)return;
                const canvas=await renderCertificate(bytes,1.5);
                if(token!==generation)return;
                image.src=canvas.toDataURL('image/jpeg',.95);image.hidden=false;setReady(true);
                status.textContent='Print the certificate or download a high-quality JPG.';
            }catch(error){if(token===generation)status.textContent=error.message;}
        });
    });
    element.addEventListener('hidden.bs.modal',()=>{generation++;active=null;setReady(false);image.hidden=true;image.removeAttribute('src');});
    print?.addEventListener('click',()=>{
        if(!ready||!active)return;
        const popup=window.open(active.dataset.certificatePrint,'_blank');if(popup)popup.opener=null;
    });
    jpg?.addEventListener('click',async()=>{
        if(!ready||!active||downloading)return;
        const button=active,token=generation;downloading=true;jpg.disabled=true;status.textContent='Preparing 300 DPI JPG…';
        try{
            // Recheck download permission on the server, then render at 300 pixels per inch.
            const bytes=await loadCertificate(button.dataset.certificateDownload);
            const canvas=await renderCertificate(bytes,300/72);
            const blob=await jpgAt300Dpi(canvas);
            const url=URL.createObjectURL(blob),link=document.createElement('a');link.href=url;link.download=button.dataset.certificateFilename+'.jpg';
            document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
            if(token===generation)status.textContent=`JPG downloaded (${canvas.width} × ${canvas.height} pixels).`;
        }catch(error){if(token===generation)status.textContent=error.message;}
        finally{downloading=false;if(token===generation)jpg.disabled=!ready;}
    });
}
