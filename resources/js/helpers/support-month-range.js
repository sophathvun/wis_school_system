const months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const label=value=>`${months[Number(value.slice(5))-1]} ${value.slice(0,4)}`;

export function setupSupportMonthRange(field) {
    if(!field)return;
    const from=field.querySelector('[name=month_from]'),to=field.querySelector('[name=month_to]'),trigger=field.querySelector('button'),popup=field.querySelector('[role=dialog]'),grid=field.querySelector('[data-month-grid]');
    let year,first,last,choosingEnd=false;
    const display=()=>{field.querySelector('[data-month-range-label]').textContent=from.value?`${label(from.value)} – ${label(to.value)}`:'All months';};
    const render=()=>{
        field.querySelector('[data-month-year]').textContent=year;
        grid.replaceChildren();
        months.forEach((month,index)=>{
            const value=`${year}-${String(index+1).padStart(2,'0')}`,button=document.createElement('button');
            button.type='button';button.textContent=month;button.setAttribute('aria-label',`${month} ${year}`);
            button.className=first&&value>=first&&value<=(last||first)?'is-selected':'';
            button.setAttribute('aria-pressed',String(Boolean(first&&value>=first&&value<=(last||first))));
            button.addEventListener('click',()=>{
                if(!choosingEnd){first=value;last='';choosingEnd=true;}
                else{last=value;if(last<first)[first,last]=[last,first];choosingEnd=false;}
                render();grid.children[index]?.focus();
            });grid.append(button);
        });
        field.querySelector('[data-month-range-summary]').textContent=first?`${label(first)}${last?` – ${label(last)}`:' — choose an end month'}`:'Choose a start month, then an end month.';
        field.querySelector('[data-month-apply]').disabled=!first;
    };
    const position=()=>{if(!popup.matches(':popover-open'))return;const r=trigger.getBoundingClientRect(),width=Math.min(360,window.innerWidth-24);Object.assign(popup.style,{width:`${width}px`,left:`${Math.max(12,Math.min(r.left,window.innerWidth-width-12))}px`,top:`${Math.min(r.bottom+8,Math.max(12,window.innerHeight-popup.offsetHeight-12))}px`});};
    const close=()=>{if(popup.matches(':popover-open'))popup.hidePopover();trigger.setAttribute('aria-expanded','false');};
    const commit=(start,end)=>{from.value=start;to.value=end;display();close();field.closest('form').requestSubmit();};
    trigger.addEventListener('click',()=>{
        if(popup.matches(':popover-open')){close();return;}
        first=from.value;last=to.value;choosingEnd=false;year=Number(first?.slice(0,4))||new Date().getFullYear();render();popup.showPopover();position();trigger.setAttribute('aria-expanded','true');grid.querySelector('button')?.focus();
    });
    field.querySelector('[data-month-year-prev]').addEventListener('click',()=>{year=Math.max(1900,year-1);render();});
    field.querySelector('[data-month-year-next]').addEventListener('click',()=>{year=Math.min(2200,year+1);render();});
    field.querySelector('[data-month-apply]').addEventListener('click',()=>commit(first,last||first));
    field.querySelector('[data-month-clear]').addEventListener('click',()=>commit('',''));
    field.querySelector('[data-month-cancel]').addEventListener('click',()=>{close();trigger.focus();});
    popup.addEventListener('keydown',event=>{if(event.key==='Escape'){event.preventDefault();event.stopPropagation();close();trigger.focus();}});
    document.addEventListener('click',event=>{if(!event.composedPath().includes(field))close();});
    window.addEventListener('resize',position);window.addEventListener('scroll',position,true);display();
}
