import '../../css/components/gep-photo-viewer.css';

export function setupGepPhotoViewer(root){
    const element=document.getElementById('gep-photo-viewer');if(!element)return;
    const modal=bootstrap.Modal.getOrCreateInstance(element),get=key=>element.querySelector(`[data-photo-${key}]`);
    const image=get('image'),stage=get('stage'),surface=get('surface'),minus=get('zoom-out'),plus=get('zoom-in'),fit=get('fit');
    let zoom=1,ready=false,drag=null;
    const layout=(next=zoom)=>{
        zoom=Math.max(1,Math.min(5,next));
        minus.disabled=!ready||zoom<=1;plus.disabled=!ready||zoom>=5;fit.disabled=!ready;
        get('zoom-value').textContent=`${Math.round(zoom*100)}%`;
        if(!ready)return;
        const scale=Math.min(1,(stage.clientWidth-32)/image.naturalWidth,(stage.clientHeight-32)/image.naturalHeight);
        const width=Math.max(1,image.naturalWidth*scale*zoom),height=Math.max(1,image.naturalHeight*scale*zoom);
        image.style.width=`${width}px`;image.style.height=`${height}px`;
        surface.style.width=`${Math.max(stage.clientWidth,width+32)}px`;surface.style.height=`${Math.max(stage.clientHeight,height+32)}px`;
        if(zoom===1){stage.scrollTop=0;stage.scrollLeft=0;}
    };
    root.addEventListener('click',event=>{
        const button=event.target.closest('[data-gep-photo]');if(!button)return;
        ready=false;zoom=1;image.hidden=true;image.removeAttribute('src');
        get('student').textContent=button.dataset.photoName;
        get('download-link').href=button.dataset.photoDownload;get('download-link').hidden=true;
        get('info').textContent='Loading photo...';layout();modal.show();image.src=button.dataset.gepPhoto;
    });
    image.addEventListener('load',()=>{ready=true;image.hidden=false;get('download-link').hidden=false;get('info').textContent=`${image.naturalWidth} × ${image.naturalHeight} pixels. JPG download uses the full stored resolution. Zoom in, then drag or scroll to move.`;layout(1);});
    image.addEventListener('error',()=>{ready=false;image.hidden=true;get('download-link').hidden=true;get('info').textContent='The photo could not be loaded. Close and try again.';layout();});
    minus.addEventListener('click',()=>layout(zoom-.25));plus.addEventListener('click',()=>layout(zoom+.25));fit.addEventListener('click',()=>layout(1));
    element.addEventListener('shown.bs.modal',()=>layout());
    element.addEventListener('hidden.bs.modal',()=>{ready=false;drag=null;image.removeAttribute('src');});
    window.addEventListener('resize',()=>{if(element.classList.contains('show'))layout();});
    stage.addEventListener('pointerdown',event=>{if(zoom<=1||event.button>0)return;drag={id:event.pointerId,x:event.clientX,y:event.clientY,left:stage.scrollLeft,top:stage.scrollTop};stage.setPointerCapture(event.pointerId);event.preventDefault();});
    stage.addEventListener('pointermove',event=>{if(!drag||drag.id!==event.pointerId)return;stage.scrollLeft=drag.left+drag.x-event.clientX;stage.scrollTop=drag.top+drag.y-event.clientY;});
    for(const type of ['pointerup','pointercancel','lostpointercapture'])stage.addEventListener(type,()=>{drag=null;});
}
