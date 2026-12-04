import {createSeatPicker} from './scholarshipSeatPicker.js';
const form=document.querySelector('[data-custom-filters]');
if(form){
    const pickers=new Map();
    form.querySelectorAll('select').forEach(select=>{select.dataset.placeholder??=select.options[0]?.textContent??'';pickers.set(select,createSeatPicker(select,{selectionCountLabel:select.matches('[data-custom-column-picker]')?'columns selected':null}));});
    const holder=form.querySelector('[data-custom-order]'),columns=[...form.querySelectorAll('[data-custom-column]')];
    let order=[...holder.querySelectorAll('input')].map(input=>input.value),dragged;
    const render=()=>{
        columns.forEach(option=>option.selected=order.includes(option.value));
        form.querySelectorAll('[data-custom-column-picker]').forEach(select=>pickers.get(select).refresh());
        holder.replaceChildren();
        if(!order.length){const empty=document.createElement('span');empty.className='text-secondary small';empty.textContent='No columns selected.';holder.append(empty);}
        order.forEach((key,index)=>{
            const column=columns.find(item=>item.value===key),chip=document.createElement('div');chip.className='gep-custom-chip';chip.draggable=true;chip.tabIndex=0;
            chip.setAttribute('aria-label',`${column.dataset.label}, position ${index+1}. Use Alt and arrow keys to reorder.`);
            const input=document.createElement('input');input.type='hidden';input.name='selected_columns[]';input.value=key;
            const number=document.createElement('span');number.className='gep-custom-number';number.textContent=index+1;
            const grip=document.createElement('i');grip.className='ti ti-grip-vertical';grip.setAttribute('aria-hidden','true');
            const label=document.createElement('span');label.textContent=column.dataset.label;chip.append(input,number,grip,label);
            const remove=document.createElement('button');remove.type='button';remove.className='gep-custom-remove';remove.textContent='\u00d7';remove.setAttribute('aria-label',`Remove column: ${column.dataset.label}`);
            remove.addEventListener('click',()=>{order=order.filter(value=>value!==key);render();});chip.append(remove);
            chip.addEventListener('keydown',event=>{if(event.altKey&&['ArrowLeft','ArrowRight'].includes(event.key)){event.preventDefault();move(key,event.key==='ArrowLeft'?-1:1);[...holder.children].find(item=>item.querySelector('input')?.value===key)?.focus();}});
            chip.addEventListener('dragstart',event=>{dragged=key;chip.classList.add('is-dragging');event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('text/plain',key);});
            chip.addEventListener('dragover',event=>{event.preventDefault();if(dragged!==key)chip.classList.add('is-drop-target');event.dataTransfer.dropEffect='move';});
            chip.addEventListener('dragleave',()=>chip.classList.remove('is-drop-target'));
            chip.addEventListener('drop',event=>{event.preventDefault();if(!dragged||dragged===key)return;const target=order.indexOf(key);order=order.filter(value=>value!==dragged);order.splice(target,0,dragged);dragged=null;render();});
            chip.addEventListener('dragend',()=>{dragged=null;holder.querySelectorAll('.gep-custom-chip').forEach(item=>item.classList.remove('is-dragging','is-drop-target'));});holder.append(chip);
        });
    };
    const move=(key,offset)=>{const from=order.indexOf(key),to=from+offset;if(to<0||to>=order.length)return;[order[from],order[to]]=[order[to],order[from]];render();};
    let saving=false;
    form.addEventListener('submit',async event=>{
        if(saving){event.preventDefault();return;}
        if(!event.submitter?.matches('[data-custom-apply]'))return;
        event.preventDefault();saving=true;
        const button=event.submitter,error=form.querySelector('[data-custom-save-error]');
        button.disabled=true;error.hidden=true;form.setAttribute('aria-busy','true');
        try{
            const response=await fetch(form.dataset.preferenceUrl,{
                method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||''},
                body:JSON.stringify({selected_columns:order}),
            });
            if(!response.ok){const data=await response.json().catch(()=>({}));throw Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Could not save your GEP columns. Please try again.');}
            HTMLFormElement.prototype.submit.call(form);
        }catch(problem){saving=false;button.disabled=false;form.removeAttribute('aria-busy');error.textContent=problem.message;error.hidden=false;}
    });
    form.querySelectorAll('[data-custom-column-picker]').forEach(select=>select.addEventListener('change',()=>{
        const selected=new Set(columns.filter(option=>option.selected).map(option=>option.value));
        order=order.filter(key=>selected.has(key));
        selected.forEach(key=>{if(!order.includes(key))order.push(key);});
        render();
    }));
    form.querySelector('[data-custom-clear]').addEventListener('click',()=>{order=[];render();form.requestSubmit();});
    form.addEventListener('change',event=>{const chain=['term_assignment_id','campus_id','level_class','group_id'],index=chain.indexOf(event.target.name);if(index<0)return;chain.slice(index+1).forEach(name=>form.elements[name].value='');form.requestSubmit();});
    document.querySelectorAll('[data-custom-sort]').forEach(button=>button.addEventListener('click',()=>{form.elements.sort_dir.value=form.elements.sort_by.value===button.dataset.customSort&&form.elements.sort_dir.value==='asc'?'desc':'asc';form.elements.sort_by.value=button.dataset.customSort;form.requestSubmit();}));
    document.querySelector('[data-custom-page-size]')?.addEventListener('change',event=>{const url=new URL(location.href);url.searchParams.set('perPage',event.target.value);url.searchParams.delete('page');location.assign(url);});
    render();
}
