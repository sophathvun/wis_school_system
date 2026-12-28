export function setupWmiReceiptViewer(){
    document.querySelectorAll('[data-wmi-receipt-viewer]').forEach(modal=>{
    const image=modal.querySelector('[data-receipt-image]');
    const dialog=modal.querySelector('.modal-dialog'),fullscreen=modal.querySelector('[data-receipt-fullscreen]');
    const stage=modal.querySelector('[data-receipt-stage]'),label=modal.querySelector('[data-receipt-scale]');let zoom=1;
    const render=()=>{
        if(!image)return;
        const expanded=modal.classList.contains('wmi-receipt-fullscreen');
        const availableWidth=Math.max(240,window.innerWidth-32);
        const chrome=modal.querySelector('.modal-header').offsetHeight+modal.querySelector('.wmi-receipt-toolbar').offsetHeight;
        const availableHeight=Math.max(140,window.innerHeight-chrome-48);
        const ratio=(image.naturalHeight||1000)/(image.naturalWidth||700);
        const fitWidth=Math.max(1,Math.min(image.naturalWidth||700,expanded?window.innerWidth-32:608,availableWidth-32,availableHeight/ratio-32));
        const width=fitWidth*zoom;
        dialog.style.width=expanded?'':`${Math.min(availableWidth,Math.max(320,width+32))}px`;
        image.style.width=`${width}px`;
        stage.style.height=expanded?'':`${Math.min(availableHeight,width*ratio+32)}px`;
        label.textContent=`${Math.round(zoom*100)}%`;
        modal.querySelector('[data-receipt-zoom="out"]').disabled=zoom<=.5;
        modal.querySelector('[data-receipt-zoom="in"]').disabled=zoom>=4;
    };
    const setFullscreen=value=>{
        modal.classList.toggle('wmi-receipt-fullscreen',value);
        fullscreen.setAttribute('aria-pressed',String(value));
        fullscreen.setAttribute('aria-label',value?'Exit full screen preview':'Full screen preview');
        fullscreen.querySelector('i').className=`ti ti-${value?'minimize':'maximize'}`;
        fullscreen.querySelector('[data-receipt-fullscreen-label]').textContent=value?'Exit full screen':'Full screen';
        render();stage.scrollTo(0,0);
    };
    fullscreen.addEventListener('click',()=>setFullscreen(!modal.classList.contains('wmi-receipt-fullscreen')));
    image?.addEventListener('dblclick',()=>setFullscreen(!modal.classList.contains('wmi-receipt-fullscreen')));
    modal.querySelectorAll('[data-receipt-zoom]').forEach(button=>button.addEventListener('click',()=>{
        zoom=button.dataset.receiptZoom==='reset'?1:Math.max(.5,Math.min(4,zoom+(button.dataset.receiptZoom==='in'?.25:-.25)));render();
        if(button.dataset.receiptZoom==='reset')stage.scrollTo(0,0);
    }));
    modal.addEventListener('shown.bs.modal',()=>{zoom=1;setFullscreen(false);});
    modal.addEventListener('hidden.bs.modal',()=>{zoom=1;setFullscreen(false);});
    image?.addEventListener('load',()=>{if(modal.classList.contains('show'))render();});
    window.addEventListener('resize',()=>{if(modal.classList.contains('show'))render();});
    });
}
