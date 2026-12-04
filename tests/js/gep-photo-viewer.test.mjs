import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';

test('opens the stored photo, zooms, fits and sets the protected JPG download',async()=>{
    const source=(await fs.readFile(new URL('../../resources/js/helpers/gepPhotoViewer.js',import.meta.url),'utf8')).replace(/^import .*;\r?\n/,'');
    const {setupGepPhotoViewer}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
    const node=()=>Object.assign(new EventTarget(),{style:{},hidden:false,disabled:false,removeAttribute(key){delete this[key];}});
    const controls=Object.fromEntries(['image','stage','surface','zoom-out','zoom-in','fit','zoom-value','student','download-link','info'].map(key=>[key,node()]));
    Object.assign(controls.stage,{clientWidth:450,clientHeight:600,scrollTop:0,scrollLeft:0});
    Object.assign(controls.image,{naturalWidth:900,naturalHeight:1200});
    const modal=node();modal.querySelector=selector=>controls[selector.slice(12,-1)];modal.classList={contains:()=>true};
    const root=node();let opened=false;
    globalThis.document={getElementById:()=>modal};globalThis.window=new EventTarget();globalThis.bootstrap={Modal:{getOrCreateInstance:()=>({show(){opened=true;}})}};
    try{
        setupGepPhotoViewer(root);
        const event=new Event('click');Object.defineProperty(event,'target',{value:{closest:()=>({dataset:{gepPhoto:'/storage/full.webp',photoName:'Test Student',photoDownload:'/gep/students/enrollment/1/photo/download'}})}});root.dispatchEvent(event);
        assert.equal(opened,true);assert.equal(controls.image.src,'/storage/full.webp');
        assert.equal(controls['download-link'].href,'/gep/students/enrollment/1/photo/download');
        controls.image.dispatchEvent(new Event('load'));
        const fitWidth=parseFloat(controls.image.style.width);
        assert.ok(fitWidth<=450);assert.equal(controls['download-link'].hidden,false);
        controls['zoom-in'].dispatchEvent(new Event('click'));
        assert.equal(controls['zoom-value'].textContent,'125%');assert.ok(parseFloat(controls.image.style.width)>fitWidth);
        controls.fit.dispatchEvent(new Event('click'));assert.equal(parseFloat(controls.image.style.width),fitWidth);
        controls.image.dispatchEvent(new Event('error'));assert.equal(controls['download-link'].hidden,true);assert.equal(controls['zoom-in'].disabled,true);
    }finally{delete globalThis.document;delete globalThis.window;delete globalThis.bootstrap;}
});
