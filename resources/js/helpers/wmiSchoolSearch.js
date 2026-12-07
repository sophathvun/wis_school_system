export function setupWmiSchoolSearch(root,filter,onUpdated) {
    const search=root.querySelector('[data-wmi-school-search]'),clear=root.querySelector('[data-wmi-school-search-clear]');
    const form=search.form,status=root.querySelector('[data-wmi-school-search-status]');
    let timer,controller,version=0;
    const cancel=()=>{clearTimeout(timer);controller?.abort();version++;};
    const update=async()=>{
        cancel();if(!form.reportValidity())return;
        const current=version;controller=new AbortController();
        const url=new URL(form.action,location.href);url.search=new URLSearchParams(new FormData(form)).toString();
        root.querySelector('[data-wmi-school-results]').setAttribute('aria-busy','true');status.hidden=false;status.textContent='Searching schools...';
        try{
            const response=await fetch(url,{headers:{Accept:'text/html'},signal:controller.signal});
            if(!response.ok)throw Error('Search failed');
            const html=await response.text();if(current!==version)return;
            const documentResult=new DOMParser().parseFromString(html,'text/html'),results=documentResult.querySelector('[data-wmi-school-results]');
            if(!results)throw Error('Search results unavailable');
            root.querySelector('[data-wmi-school-results]').replaceWith(results);
            history.replaceState(history.state,'',url);status.hidden=true;onUpdated();
        }catch(error){
            if(error.name!=='AbortError'&&current===version){status.hidden=false;status.textContent='Unable to update schools. Press Enter in the search box to retry.';}
        }finally{if(current===version)root.querySelector('[data-wmi-school-results]').removeAttribute('aria-busy');}
    };
    search.addEventListener('input',event=>{clear.hidden=!search.value;cancel();if(!event.isComposing)timer=setTimeout(update,400);});
    search.addEventListener('compositionend',()=>{cancel();timer=setTimeout(update,400);});
    search.addEventListener('search',()=>{if(!search.value)update();});
    filter.addEventListener('change',update);
    clear.addEventListener('click',()=>{search.value='';clear.hidden=true;search.focus();update();});
    form.addEventListener('submit',event=>{event.preventDefault();update();});
}
