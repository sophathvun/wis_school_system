export function setupWmiTimePickers(form) {
    if(!form)return;
    const pad=value=>String(value).padStart(2,'0');
    const display=minutes=>`${pad(Math.floor(minutes/60)%12||12)}:${pad(minutes%60)} ${minutes<720?'AM':'PM'}`;
    const parse=raw=>{
        const match=/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)?$/i.exec(raw.trim());
        if(!match)return null;
        let hour=Number(match[1]),minute=Number(match[2]||0);const period=match[3]?.toUpperCase();
        if(minute>59||hour>(period?12:23)||(period&&hour<1)||(!period&&!match[2]))return null;
        if(period)hour=hour%12+(period==='PM'?12:0);
        return hour*60+minute;
    };
    const fields=[];
    const summary=form.querySelector('[data-wmi-exam-duration]');
    const range=()=>{
        const start=fields.find(field=>field.value.name==='exam_start'),end=fields.find(field=>field.value.name==='exam_end');
        if(!start||!end)return;
        const a=start.value.value?parse(start.value.value):null,b=end.value.value?parse(end.value.value):null;
        const invalid=a!==null&&b!==null&&b<=a;
        end.rangeError=invalid?'End time must be later than start time.':'';
        end.validate();
        if(summary){
            summary.classList.toggle('is-invalid',invalid);
            summary.textContent=invalid?'End time must be later than start time.':a!==null&&b!==null?`Exam duration: ${Math.floor((b-a)/60)?`${Math.floor((b-a)/60)}h `:''}${(b-a)%60?`${(b-a)%60}min`:''} · ${display(a)} – ${display(b)}`:'Choose start and end times to see the exam duration.';
        }
    };
    form.querySelectorAll('[data-wmi-time-picker]').forEach(root=>{
        const input=root.querySelector('[data-time-display]'),value=root.querySelector('[data-time-value]'),toggle=root.querySelector('[data-time-toggle]');
        const panel=root.querySelector('.wmi-time-popover');
        const hour=root.querySelector('[data-time-hour]'),minute=root.querySelector('[data-time-minute]'),preview=root.querySelector('[data-time-preview]'),error=root.querySelector('[data-time-error]');
        let period='AM';
        const state={input,value,rangeError:'',validate:()=>{
            const message=(input.value.trim()&&parse(input.value)===null?'Enter a valid time, such as 09:00 AM or 14:30.':'')||state.rangeError;
            input.setCustomValidity(message);input.setAttribute('aria-invalid',String(Boolean(message)));error.textContent=message;error.hidden=!message;
        }};
        fields.push(state);
        const initial=parse(value.value);input.value=initial===null?'':display(initial);
        const close=(focus=false)=>{panel.hidden=true;toggle.setAttribute('aria-expanded','false');if(focus)toggle.focus();};
        const position=()=>{
            const rect=root.querySelector('.wmi-time-control').getBoundingClientRect(),width=Math.min(320,innerWidth-24);
            panel.style.width=`${width}px`;panel.style.left=`${Math.max(12,Math.min(rect.left,innerWidth-width-12))}px`;
            panel.style.top=`${Math.max(12,Math.min(rect.bottom+8,innerHeight-panel.offsetHeight-12))}px`;
        };
        const draft=()=>Number(hour.value)%12*60+Number(minute.value)+(period==='PM'?720:0);
        const refresh=()=>{preview.textContent=display(draft());root.querySelectorAll('[data-time-period]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.timePeriod===period)));};
        toggle.addEventListener('click',()=>{
            if(input.matches(':disabled'))return;
            if(!panel.hidden){close();return;}
            form.querySelectorAll('[data-time-toggle][aria-expanded="true"]').forEach(button=>button.click());
            const current=parse(input.value)??(value.name==='exam_end'?600:540);
            hour.value=String(Math.floor(current/60)%12||12);minute.value=String(current%60);period=current<720?'AM':'PM';refresh();
            panel.hidden=false;toggle.setAttribute('aria-expanded','true');position();hour.focus();
        });
        hour.addEventListener('change',refresh);minute.addEventListener('change',refresh);
        root.querySelectorAll('[data-time-period]').forEach(button=>button.addEventListener('click',()=>{period=button.dataset.timePeriod;refresh();}));
        root.querySelector('[data-time-cancel]').addEventListener('click',()=>close(true));
        root.querySelector('[data-time-apply]').addEventListener('click',()=>{
            const selected=draft();input.value=display(selected);value.value=`${pad(Math.floor(selected/60))}:${pad(selected%60)}`;
            state.validate();range();value.dispatchEvent(new Event('change',{bubbles:true}));close(true);
        });
        const sync=(normalize=false)=>{
            const selected=parse(input.value);value.value=selected===null?'':`${pad(Math.floor(selected/60))}:${pad(selected%60)}`;
            if(normalize&&selected!==null)input.value=display(selected);state.validate();range();
        };
        input.addEventListener('focus',()=>close());
        input.addEventListener('input',()=>sync());input.addEventListener('change',()=>sync(true));input.addEventListener('blur',()=>sync(true));
        root.addEventListener('keydown',event=>{if(event.key==='Escape'&&!panel.hidden){event.preventDefault();close(true);}if(event.key==='ArrowDown'&&event.altKey&&event.target===input){event.preventDefault();toggle.click();}});
        root.addEventListener('focusout',event=>{if(event.relatedTarget&&!root.contains(event.relatedTarget))close();});
        document.addEventListener('pointerdown',event=>{if(!root.contains(event.target))close();});
        window.addEventListener('resize',()=>{if(!panel.hidden)position();});window.addEventListener('scroll',()=>{if(!panel.hidden)position();},true);
    });
    range();
}
