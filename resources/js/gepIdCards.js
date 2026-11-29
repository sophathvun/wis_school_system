import Swal from 'sweetalert2';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {initStudentIdCardEditor} from './studentIdCardEditor.js';

const page=document.querySelector('.gep-id-cards');
if(page){
    const filters=page.querySelector('[data-card-filters]');
    const chain=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','enrollment_id'];
    const editor=page.querySelector('[data-id-template-editor]');
    // Keep the WIS editor behavior with labels inside each GEP field.
    editor?.querySelectorAll('.student-id-editor-tools>label:not(.student-id-editor-check)').forEach((label,index)=>{
        const control=label.querySelector('input,select,textarea');if(!control)return;
        const field=document.createElement('div');field.className='scholarship-field '+label.className;
        const caption=document.createElement('label');caption.textContent=[...label.childNodes].filter(node=>node.nodeType===Node.TEXT_NODE).map(node=>node.textContent).join('').trim();
        control.id='gep-id-editor-'+index;caption.htmlFor=control.id;label.before(field);field.append(caption,control);
        if(label.hasAttribute('data-id-text-tool'))field.setAttribute('data-id-text-tool','');label.remove();
    });
    const syncLabels=()=>page.querySelectorAll('.scholarship-field,.transfer-floating-field').forEach(field=>{
        const input=[...field.children].find(child=>child.matches('input:not([type=hidden]),select,textarea'));
        field.classList.toggle('has-value',Boolean(input?.value));
    });
    filters.querySelectorAll('select').forEach(select=>{
        select.dataset.placeholder='';createSeatPicker(select);
        const search=select.closest('.scholarship-field').querySelector('.scholarship-select-menu>input');
        search.removeAttribute('placeholder');search.id=select.id+'-search';
        const wrapper=document.createElement('div');wrapper.className='transfer-floating-field';
        const label=document.createElement('label');label.htmlFor=search.id;label.textContent=select.name==='enrollment_id'?'Search ID or name':'Search';
        search.before(wrapper);wrapper.append(label,search);
    });
    initStudentIdCardEditor();
    ['input','change','focusin','focusout'].forEach(type=>page.addEventListener(type,syncLabels,true));
    page.addEventListener('click',()=>setTimeout(syncLabels,0));
    filters.addEventListener('change',event=>{
        if(!event.target.matches('select'))return;
        const index=chain.indexOf(event.target.name);
        if(index>=0)chain.slice(index+1).forEach(name=>filters.elements[name].value='');
        filters.requestSubmit();
    });
    const showLoading=title=>Swal.fire({title,text:'Please wait while the action is completed.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
    const generate=page.querySelector('[data-card-generate]');let generating=false;
    generate?.addEventListener('submit',async event=>{
        event.preventDefault();if(generating)return;
        const scope=filters.elements.print_scope.value;
        const confirm=await Swal.fire({title:scope==='class'?'Prepare QR codes for this class?':'Prepare student QR code?',text:'Existing QR codes are kept so previously printed cards continue to work.',icon:'question',showCancelButton:true,confirmButtonText:'Generate QR'});
        if(!confirm.isConfirmed)return;
        generating=true;generate.querySelector('button').disabled=true;showLoading('Preparing QR codes');HTMLFormElement.prototype.submit.call(generate);
    });
    const generateAll=page.querySelector('[data-card-generate-all]');let generatingAll=false;
    generateAll?.addEventListener('submit',async event=>{
        event.preventDefault();if(generatingAll)return;
        const confirm=await Swal.fire({title:'Generate all missing student QR codes?',text:`Prepare ${Number(generateAll.dataset.missingCount).toLocaleString()} students across your permitted campuses, regardless of the current filters. Existing QR codes stay unchanged. New enrollments receive QR codes automatically.`,icon:'question',showCancelButton:true,confirmButtonText:'Generate All QR Codes'});
        if(!confirm.isConfirmed)return;
        generatingAll=true;generateAll.querySelector('button').disabled=true;showLoading('Generating all student QR codes');HTMLFormElement.prototype.submit.call(generateAll);
    });
    editor?.addEventListener('submit',event=>{if(!event.defaultPrevented)showLoading('Saving GEP card template');});
    const copy=page.querySelector('[data-card-copy]');
    copy?.addEventListener('click',async()=>{
        if(!copy.dataset.cardCopy)return;
        try{await navigator.clipboard.writeText(copy.dataset.cardCopy);Swal.fire({icon:'success',title:'QR link copied',timer:1600,showConfirmButton:false});}
        catch{const input=document.createElement('input');input.className='form-control';input.readOnly=true;input.value=copy.dataset.cardCopy;
            await Swal.fire({title:'Copy QR link',html:input,didOpen:()=>{input.focus();input.select();}});}
    });
    const previewElement=page.querySelector('#gep-id-preview-modal');
    const preview=bootstrap.Modal.getOrCreateInstance(previewElement);
    page.querySelector('[data-card-preview]').addEventListener('click',()=>{
        if(editor?.dataset.dirty==='true'){Swal.fire({icon:'info',title:'Save the template first',text:'Save or discard template changes before opening the full preview.'});return;}
        const source=page.querySelector('[data-id-editor-preview] [data-id-card]');
        const card=source.cloneNode(true);card.classList.remove('student-id-is-editing');
        card.querySelectorAll('.student-id-editor-resize').forEach(node=>node.remove());
        card.querySelectorAll('[data-id-field]').forEach(node=>{node.classList.remove('student-id-block-selected','student-id-editor-hidden');node.removeAttribute('contenteditable');node.tabIndex=-1;});
        const saved=JSON.parse(editor?.dataset.idLayout??'null');
        if(saved)card.querySelectorAll('[data-id-field]').forEach(node=>{node.hidden=!saved.fields[node.dataset.idField]?.visible;});
        if(saved&&!Object.values(saved.fields).some(field=>field.type==='qr'&&field.visible))card.querySelector('[data-id-field="scan"]')?.setAttribute('hidden','');
        page.querySelector('[data-full-card-preview]').replaceChildren(card);preview.show();
    });
    previewElement.addEventListener('shown.bs.modal',()=>{
        const card=previewElement.querySelector('[data-id-card]');if(card?.clientWidth)card.style.setProperty('--id-card-scale',card.clientWidth/(54*96/25.4));
    });
    syncLabels();
    if(page.dataset.idSuccess)Swal.fire({icon:'success',title:'GEP Student ID Cards',text:page.dataset.idSuccess});
}
