import {Modal} from 'bootstrap';
import Swal from 'sweetalert2';

export function setupDisciplineRelationships(settings) {
    const element=settings?.querySelector('#disciplineRelationshipModal');
    if(!element)return;
    const form=element.querySelector('form'),modal=Modal.getOrCreateInstance(element);
    const open=relationship=>{
        form.reset();
        for(const field of ['option_id','version','code','name_en','name_kh'])form.elements[field].value=relationship?.[field==='option_id'?'id':field]??'';
        if(!relationship)form.elements.code.value='REL-'+crypto.randomUUID().replaceAll('-','').toUpperCase();
        else form.elements.sort_order.value=relationship.sort_order;
        form.elements.active.checked=relationship?Boolean(Number(relationship.active)):true;
        element.querySelector('.modal-title').textContent=relationship?'Edit Relationship':'Add Relationship';
        modal.show();
    };
    settings.querySelector('[data-relationship-add]')?.addEventListener('click',()=>open(null));
    settings.querySelectorAll('[data-relationship-edit]').forEach(button=>button.addEventListener('click',()=>open(JSON.parse(button.dataset.relationship))));
    form.addEventListener('formdata',event=>event.formData.set('active',form.elements.active.checked?'1':'0'));
    settings.addEventListener('submit',async event=>{
        const deleting=event.target.closest('[data-relationship-delete]');
        if(!deleting||deleting.dataset.confirmed==='true')return;
        event.preventDefault();event.stopPropagation();
        const result=await Swal.fire({icon:'warning',title:'Delete relationship?',text:'This will remove the relationship from settings.',showCancelButton:true,confirmButtonText:'Delete',confirmButtonColor:'#d63939'});
        if(result.isConfirmed){deleting.dataset.confirmed='true';deleting.requestSubmit();delete deleting.dataset.confirmed;}
    },true);
}
