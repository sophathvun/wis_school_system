export function bindChatFullscreen(panel,{buttons,bodyClass,mobile=false,initialExpanded=false,resetOnHide=false}={}) {
    if(!panel)return;
    const controls=[...buttons];
    const media=window.matchMedia('(max-width: 767px)');
    let expanded=initialExpanded;
    const sync=()=>{
        const visible=!panel.classList.contains('d-none');
        if(!visible&&resetOnHide)expanded=false;
        if(panel.classList.contains('is-chat-fullscreen')!==expanded)panel.classList.toggle('is-chat-fullscreen',expanded);
        document.body.classList.toggle(bodyClass,visible&&(expanded||(mobile&&media.matches)));
        controls.forEach(button=>{
            button.setAttribute('aria-pressed',String(expanded));
            button.setAttribute('aria-label',expanded?'Exit full screen':'Full screen chat');
            button.title=expanded?'Exit full screen':'Full screen chat';
            const icon=button.querySelector('i');
            if(icon){icon.classList.toggle('ti-maximize',!expanded);icon.classList.toggle('ti-minimize',expanded);}
        });
        const viewport=window.visualViewport;
        panel.style.setProperty('--chat-viewport-height',`${viewport?.height??window.innerHeight}px`);
        panel.style.setProperty('--chat-viewport-top',`${viewport?.offsetTop??0}px`);
    };
    controls.forEach(button=>button.addEventListener('click',()=>{expanded=!expanded;sync();}));
    document.addEventListener('keydown',event=>{
        if(event.key==='Escape'&&expanded&&!panel.classList.contains('d-none')&&!document.querySelector('.modal.show')){expanded=false;sync();}
    });
    new MutationObserver(sync).observe(panel,{attributes:true,attributeFilter:['class']});
    window.addEventListener('resize',sync);window.visualViewport?.addEventListener('resize',sync);window.visualViewport?.addEventListener('scroll',sync);
    sync();
}
