/** Compact document ribbon, with top-layer menus that stay inside the modal's focus scope. */
export function setupReferralRibbon(field,editor,{command,restore,remember,save}) {
    const triggers=[...field.querySelectorAll('[data-editor-popup]')];
    const close=()=>field.querySelectorAll('.sr-editor-popup:popover-open').forEach(menu=>menu.hidePopover());
    field.addEventListener('keydown',event=>{
        const open=field.querySelector('.sr-editor-popup:popover-open');
        if(event.key==='Escape'&&open){
            event.preventDefault();event.stopPropagation();close();
            triggers.find(button=>button.dataset.editorPopup===open.id)?.focus();
        }
    },true);
    triggers.forEach(button=>{
        const menu=field.querySelector(`[id="${button.dataset.editorPopup}"]`);
        menu.addEventListener('toggle',event=>button.setAttribute('aria-expanded',String(event.newState==='open')));
        button.addEventListener('click',event=>{
            if(menu.matches(':popover-open')){menu.hidePopover();return;}
            close();menu.showPopover();const bounds=button.getBoundingClientRect(),width=menu.offsetWidth,height=menu.offsetHeight;
            menu.style.left=`${Math.max(8,Math.min(bounds.left,innerWidth-width-8))}px`;
            menu.style.top=`${Math.max(8,Math.min(bounds.bottom+6,innerHeight-height-8))}px`;
            if(event.detail===0)menu.querySelector('button,input')?.focus();
        });
    });
    window.addEventListener('resize',close);
    field.closest('.modal-body')?.addEventListener('scroll',event=>{if(!event.target.closest('.sr-editor-popup'))close();},true);
    const chooseColor=(kind,value)=>{
        command(kind==='highlight'?'hiliteColor':'foreColor',value);
        field.querySelector(`[data-color-control="${kind}"]`).style.setProperty('--sr-chosen-color',value);
    };
    field.querySelectorAll('[data-editor-swatch]').forEach(button=>{
        button.addEventListener('mousedown',event=>event.preventDefault());
        button.addEventListener('click',()=>{chooseColor(button.dataset.colorKind,button.dataset.editorSwatch);close();});
    });
    for(const [attribute,kind] of [['data-editor-color','text'],['data-editor-highlight','highlight']]){
        const input=field.querySelector(`[${attribute}]`);
        input.addEventListener('input',event=>chooseColor(kind,event.target.value));input.addEventListener('change',close);
    }
    const size=field.querySelector('[data-editor-size]');
    field.querySelectorAll('[data-editor-size-step]').forEach(button=>{
        button.addEventListener('mousedown',event=>event.preventDefault());
        button.addEventListener('click',()=>{size.value=String(Math.max(6,Math.min(60,(Number(size.value)||10.5)+Number(button.dataset.editorSizeStep))));size.dispatchEvent(new Event('change'));});
    });
    const list=field.querySelector('[data-editor-list]');
    const setList=value=>{list.value=value;list.dispatchEvent(new Event('change'));};
    field.querySelectorAll('[data-editor-list-apply]').forEach(button=>{
        button.addEventListener('mousedown',event=>event.preventDefault());
        button.addEventListener('click',()=>{
            const value=button.dataset.editorListApply;
            setList(button.closest('.sr-editor-popup')?value:(list.value===value?'':value));close();
        });
    });
    field.querySelectorAll('button[data-editor-outline]').forEach(button=>{
        button.addEventListener('mousedown',event=>event.preventDefault());
        button.addEventListener('click',()=>{
            setList(button.dataset.editorOutline==='decimal-alpha'?'decimal':'upper-alpha');restore();
            const node=getSelection().anchorNode,element=node?.nodeType===Node.ELEMENT_NODE?node:node?.parentElement;
            let root=element?.closest('ol');while(root?.parentElement.closest('ol')&&editor.contains(root.parentElement.closest('ol')))root=root.parentElement.closest('ol');
            if(root)root.dataset.editorOutline=button.dataset.editorOutline;
            remember();save();close();
        });
    });
    const sync=()=>{
        field.querySelectorAll('.sr-list-split>[data-editor-list-apply]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.editorListApply===list.value)));
    };
    ['mouseup','keyup','input'].forEach(event=>editor.addEventListener(event,sync));list.addEventListener('change',sync);
}
