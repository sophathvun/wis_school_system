import Swal from 'sweetalert2';

export function setupWmiInvitationDownload(){
    const button=document.querySelector('[data-invitation-save]');if(!button)return;
    button.addEventListener('click',async()=>{
        if(button.disabled)return;button.disabled=true;
        const label=button.textContent;button.textContent='Preparing JPG…';
        try{
            const {toCanvas}=await import('html-to-image');
            await document.fonts.ready;
            const page=document.querySelector('.online-invitation-page .online-shell');
            await Promise.all([...page.querySelectorAll('img')].map(img=>img.decode()));
            const width=page.scrollWidth,height=page.scrollHeight;
            // Render the complete page, including content outside the viewport.
            // Limit pixel allocation on phones while preserving a sharp QR code.
            const pixelRatio=Math.max(1,Math.min(6,4096/width,Math.sqrt(16000000/(width*height))));
            const canvas=await toCanvas(page,{
                pixelRatio,backgroundColor:'#f2f5fa',quality:1,
                width,height,style:{boxSizing:'border-box',margin:'0'},
                filter:node=>!node.hasAttribute?.('data-invitation-actions'),
            });
            const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',1));
            if(!blob)throw Error('Unable to create the image. Please try again.');
            const url=URL.createObjectURL(blob),link=document.createElement('a');
            link.href=url;link.download=button.dataset.downloadName+'.jpg';document.body.append(link);link.click();link.remove();
            setTimeout(()=>URL.revokeObjectURL(url),60000);
            await Swal.fire({icon:'success',title:'Your JPG is ready',text:'Save the image to your device, then share it with your parent or family so they can scan the Telegram QR code.',confirmButtonText:'OK'});
        }catch(error){
            await Swal.fire({icon:'error',title:'Image could not be saved',text:'Please check your connection and try again. Your application is already saved.'});
        }finally{button.disabled=false;button.textContent=label;}
    });
}
