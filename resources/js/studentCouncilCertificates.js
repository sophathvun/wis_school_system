import {initG9CertificateEditor} from './g9CertificateEditor.js';
import {curveTitle} from './g9CertificateTitle.js';
import {initPremiumDatePicker} from './premiumDatePicker.js';
function applyFieldStyle(field) {
    field.style.left = `${field.dataset.g9X}%`;
    field.style.top = `${field.dataset.g9Y}%`;
    field.style.width = `${field.dataset.g9Width}%`;
    if (!field.dataset.g9FontKey) {
        if (field.dataset.g9Height) field.style.height = `${field.dataset.g9Height}%`;
        return;
    }
    field.style.fontFamily = field.dataset.g9FontFamily;
    field.style.fontSize = `${field.dataset.g9FontSize}pt`;
    field.style.color = field.dataset.g9FontColor;
    field.style.textAlign = field.dataset.g9Align;
    field.style.fontWeight = field.dataset.g9Bold === '1' ? 'bold' : 'normal';
}

function fitText(root = document) {
    const context = document.createElement('canvas').getContext('2d');
    if (!context) return;
    root.querySelectorAll('[data-g9-font-key]').forEach((field) => {
        if (field.isContentEditable) return;
        const size = Number(field.dataset.g9FontSize);
        field.style.fontSize = `${size}pt`;
        const style = getComputedStyle(field);
        // Measure the unscaled printed field, using the widest line.
        const lines = [...field.querySelectorAll('.g9-certificate-line')];
        const width = Math.max(0,...lines.map((line) => {
            const lineStyle = getComputedStyle(line);
            context.font = `${lineStyle.fontStyle} ${lineStyle.fontWeight} ${style.fontSize} ${style.fontFamily}`;
            return context.measureText(line.textContent).width;
        }));
        const available = field.clientWidth - 4;
        if (available > 0 && width > available) field.style.fontSize = `${size * available / width}pt`;
        if (field.dataset.g9FontKey === 'title') curveTitle(field, context);
    });
}

async function loadFontsAndFit(root = document) {
    const families = new Set([...root.querySelectorAll('[data-g9-font-key]')].map((field) => field.dataset.g9FontFamily));
    // A failed font request should retain the browser's fallback font and print action.
    await Promise.allSettled([...families].map((family) => document.fonts.load(`12px ${family}`)));
    fitText(root);
}

function init(){
    document.querySelectorAll('[data-g9-layout-key]').forEach(applyFieldStyle);
    document.querySelectorAll('.council-certificate-preview').forEach(preview=>{
        const page=preview.querySelector('.council-certificate-page');if(!page)return;
        const fit=()=>{page.style.transform=`scale(${preview.clientWidth/page.offsetWidth})`;};new ResizeObserver(fit).observe(preview);fit();
    });
    initG9CertificateEditor({applyFieldStyle,loadFontsAndFit});loadFontsAndFit();
    document.querySelector('[data-council-certificate-print]')?.addEventListener('click',async()=>{await loadFontsAndFit();window.print();});
    window.addEventListener('beforeprint',()=>fitText());
    const settings=document.querySelector('[data-council-certificate-settings]');
    if(settings){const picker=settings.querySelector('[data-council-date]'),calendar=initPremiumDatePicker(picker);calendar.setValue(settings.querySelector('[data-council-initial-given-date]').dataset.councilInitialGivenDate);}
    document.querySelector('[data-council-certificate-frame]')?.addEventListener('change',event=>{
        document.querySelectorAll('[data-council-certificate-report]').forEach(link=>{const url=new URL(link.href);url.searchParams.set('include_frame',event.target.checked?'1':'0');link.href=url;});
    });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();