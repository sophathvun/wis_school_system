import {Modal} from 'bootstrap';
import {loadCertificate,renderCertificate,jpgAt300Dpi} from './wmiCertificatePreview.js';

async function imageCanvas(bytes,mime,maxWidth){
    const url=URL.createObjectURL(new Blob([bytes],{type:mime})),image=new Image();
    try{
        image.src=url;await image.decode();
        if(image.naturalWidth*image.naturalHeight>50000000)throw Error('Choose an image up to 50 megapixels.');
        const ratio=maxWidth?Math.min(1,maxWidth/image.naturalWidth):1;
        const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(image.naturalWidth*ratio));canvas.height=Math.max(1,Math.round(image.naturalHeight*ratio));
        const context=canvas.getContext('2d');context.fillStyle='#fff';context.fillRect(0,0,canvas.width,canvas.height);context.drawImage(image,0,0,canvas.width,canvas.height);return canvas;
    }finally{URL.revokeObjectURL(url);}
}
export function setupWmiTemplatePreview(root){
    const element=document.getElementById('wmiTemplateViewer');if(!element)return;
    const modal=Modal.getOrCreateInstance(element),stage=element.querySelector('[data-template-viewer-stage]'),image=element.querySelector('[data-template-viewer-image]'),status=element.querySelector('[data-template-viewer-status]'),jpg=element.querySelector('[data-template-jpg]'),zoomLabel=element.querySelector('[data-template-zoom-label]'),zoomButtons=[...element.querySelectorAll('[data-template-zoom]')];
    let active=null,generation=0,zoom=1,ready=false,downloading=false;
    const queue=[];let running=0;
    const source=state=>state.file?{file:state.file,mime:/\.pdf$/i.test(state.file.name)?'application/pdf':({png:'image/png',jpg:'image/jpeg',jpeg:'image/jpeg',webp:'image/webp'}[state.file.name.split('.').pop().toLowerCase()])}:{url:state.wrapper.dataset.templateSavedUrl,mime:state.wrapper.dataset.templateSavedMime};
    const bytes=async src=>src.file?new Uint8Array(await src.file.arrayBuffer()):loadCertificate(src.url);
    const canvasFor=async(src,scale)=>{const data=await bytes(src);return src.mime==='application/pdf'?renderCertificate(data,scale):imageCanvas(data,src.mime,scale<1?700:scale<2?2200:null);};
    const setReady=value=>{ready=value;jpg.disabled=!value||downloading;zoomButtons.forEach(button=>button.disabled=!value);};
    const renderZoom=()=>{
        if(!ready)return;
        image.style.width=`${Math.max(1,Math.min(image.naturalWidth,stage.clientWidth-32))*zoom}px`;zoomLabel.textContent=`${Math.round(zoom*100)}%`;
        zoomButtons.find(button=>button.dataset.templateZoom==='out').disabled=zoom<=.5;zoomButtons.find(button=>button.dataset.templateZoom==='in').disabled=zoom>=4;
    };
    const open=async state=>{
        const src=source(state);if(!src.file&&!src.url)return;
        active={state,src};const token=++generation;zoom=1;setReady(false);image.hidden=true;image.removeAttribute('src');status.textContent='Loading template…';element.querySelector('[data-template-viewer-title]').textContent=state.file?state.file.name:state.wrapper.dataset.templateName;modal.show();
        try{
            const canvas=await canvasFor(src,1.5);if(token!==generation)return;
            image.src=canvas.toDataURL('image/jpeg',.95);await image.decode();if(token!==generation)return;
            image.hidden=false;setReady(true);renderZoom();stage.scrollTo(0,0);status.textContent=src.mime==='application/pdf'?'Zoom to inspect the template. JPG download renders the PDF at 300 DPI.':'Zoom to inspect the template. JPG download preserves the original image dimensions.';
        }catch(error){if(token===generation)status.textContent=error.message||'Unable to preview this template.';}
    };
    async function drain(){
        if(running>=2||!queue.length)return;running++;const [state,token]=queue.shift(),src=source(state);
        if(token!==state.token){running--;drain();return;}
        try{
            const canvas=await canvasFor(src,.4);if(token!==state.token)return;
            const thumbnail=document.createElement('canvas'),ratio=Math.min(1,700/canvas.width,500/canvas.height);thumbnail.width=Math.max(1,Math.round(canvas.width*ratio));thumbnail.height=Math.max(1,Math.round(canvas.height*ratio));thumbnail.getContext('2d').drawImage(canvas,0,0,thumbnail.width,thumbnail.height);
            state.image.src=thumbnail.toDataURL('image/jpeg',.9);state.image.hidden=false;state.status.hidden=true;
        }catch(error){if(token===state.token){state.status.textContent='Click to retry preview';state.button.title=error.message;}}
        finally{running--;drain();}
    }
    const update=state=>{
        const src=source(state);state.token++;state.image.hidden=true;state.image.removeAttribute('src');state.status.hidden=false;state.status.textContent='Loading template preview…';state.button.hidden=!src.file&&!src.url;
        state.wrapper.classList.toggle('has-template-preview',!state.button.hidden);
        if(!state.button.hidden){queue.push([state,state.token]);drain();}
    };
    root.querySelectorAll('[data-template-upload]').forEach(wrapper=>{
        const state={wrapper,button:wrapper.querySelector('[data-template-preview]'),image:wrapper.querySelector('[data-template-preview-image]'),status:wrapper.querySelector('[data-template-preview-status]'),file:null,token:0};
        state.button.addEventListener('click',event=>{event.stopPropagation();open(state);});
        wrapper.closest('article')?.querySelector('[data-template-open]')?.addEventListener('click',event=>{event.preventDefault();open(state);});
        wrapper.addEventListener('wmi-template-selected',event=>{state.file=event.detail.file;update(state);});update(state);
    });
    zoomButtons.forEach(button=>button.addEventListener('click',()=>{zoom=button.dataset.templateZoom==='reset'?1:Math.max(.5,Math.min(4,zoom+(button.dataset.templateZoom==='in'?.25:-.25)));renderZoom();if(button.dataset.templateZoom==='reset')stage.scrollTo(0,0);}));
    jpg.addEventListener('click',async()=>{
        if(!ready||!active||downloading)return;const {state,src}=active,token=generation;downloading=true;jpg.disabled=true;status.textContent='Preparing high-quality JPG…';
        try{
            const canvas=await canvasFor(src,300/72),blob=await jpgAt300Dpi(canvas),url=URL.createObjectURL(blob),link=document.createElement('a');link.href=url;link.download=(state.file?state.file.name.replace(/\.[^.]+$/,''):state.wrapper.dataset.templateFilename)+'.jpg';document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
            if(token===generation)status.textContent=`JPG downloaded (${canvas.width} × ${canvas.height} pixels).`;
        }catch(error){if(token===generation)status.textContent=error.message||'Unable to download the JPG.';}
        finally{downloading=false;jpg.disabled=!ready;}
    });
    element.addEventListener('hidden.bs.modal',()=>{generation++;active=null;setReady(false);image.hidden=true;image.removeAttribute('src');});
    element.addEventListener('shown.bs.modal',renderZoom);window.addEventListener('resize',()=>{if(element.classList.contains('show'))renderZoom();});
}
