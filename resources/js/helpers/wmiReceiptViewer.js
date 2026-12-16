export function setupWmiReceiptViewer(){
    const modal=document.querySelector('[data-wmi-receipt-viewer]');if(!modal)return;
    const image=modal.querySelector('[data-receipt-image]');if(!image)return;
    const stage=modal.querySelector('[data-receipt-stage]'),label=modal.querySelector('[data-receipt-scale]');let zoom=1;
    const render=()=>{
        image.style.width=`${Math.min(image.naturalWidth||800,Math.max(1,stage.clientWidth-32))*zoom}px`;
        label.textContent=`${Math.round(zoom*100)}%`;
        modal.querySelector('[data-receipt-zoom="out"]').disabled=zoom<=.5;
        modal.querySelector('[data-receipt-zoom="in"]').disabled=zoom>=4;
    };
    modal.querySelectorAll('[data-receipt-zoom]').forEach(button=>button.addEventListener('click',()=>{
        zoom=button.dataset.receiptZoom==='reset'?1:Math.max(.5,Math.min(4,zoom+(button.dataset.receiptZoom==='in'?.25:-.25)));render();
        if(button.dataset.receiptZoom==='reset')stage.scrollTo(0,0);
    }));
    modal.addEventListener('shown.bs.modal',()=>{zoom=1;render();stage.scrollTo(0,0);});image.addEventListener('load',render);
    window.addEventListener('resize',()=>{if(modal.classList.contains('show'))render();});
}
