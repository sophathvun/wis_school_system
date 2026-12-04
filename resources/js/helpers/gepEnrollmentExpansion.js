import '../../css/components/gep-enrollment-expansion.css';

const esc=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const date=value=>value?esc(new Intl.DateTimeFormat('en-GB',{day:'2-digit',month:'short',year:'numeric'}).format(new Date(value+'T00:00:00'))):'—';
const badge=(label,color)=>`<span class="badge bg-${color}-lt">${esc(label||'—')}</span>`;
export function gepEnrollmentTermsMarkup(records,currentId){
    return `<div class="table-responsive"><table class="table table-vcenter mb-0"><thead><tr><th>Academic Year / Term</th><th>Campus</th><th>Level / Class</th><th>Class Type</th><th>Group</th><th>Type</th><th>Status</th><th>Payment</th><th>Enrolled On</th><th>Withdrawn On</th></tr></thead><tbody>${records.map(record=>`<tr class="${record.id===currentId?'gep-enrollment-current':''}"><td><strong>${esc(record.academic_year)}</strong><div>${esc(record.term)}</div>${record.id===currentId?'<small class="text-primary">Selected enrollment</small>':''}</td><td>${esc(record.campus)}</td><td>${esc(record.level)} - ${esc(record.class)}</td><td>${esc(record.class_type)}</td><td>${esc(record.group)}${record.group_code?` (${esc(record.group_code)})`:''}</td><td>${badge(record.student_type==='new'?'New':'Old',record.student_type==='new'?'green':'blue')}</td><td>${badge(record.status,({active:'green',pending:'orange',completed:'azure',withdrawn:'red',graduated:'purple'})[record.status]||'secondary')}</td><td>${badge(record.payment_status==='paid'?'Paid':record.payment_status==='unpaid'?'Unpaid':'Not Recorded',record.payment_status==='paid'?'green':record.payment_status==='unpaid'?'orange':'secondary')}</td><td>${date(record.enrolled_on)}</td><td>${date(record.withdrawn_on)}</td></tr>`).join('')||'<tr><td colspan="10" class="text-center text-secondary py-4">No enrollment records found.</td></tr>'}</tbody></table></div>`;
}
export function setupGepEnrollmentExpansion(root){
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-gep-enrollments-toggle]');if(!button)return;
        const id=Number(button.dataset.gepEnrollmentsToggle),detailId=`gep-student-enrollments-${id}`;
        let detail=document.getElementById(detailId);
        const expanded=button.getAttribute('aria-expanded')!=='true';
        button.setAttribute('aria-expanded',String(expanded));button.title=expanded?'Hide all term enrollments':'Show all term enrollments';
        if(detail){if(!expanded&&detail.dataset.failed)detail.remove();else detail.hidden=!expanded;return;}
        if(!expanded)return;
        detail=document.createElement('tr');detail.id=detailId;detail.className='gep-enrollment-expanded-row';
        detail.innerHTML='<td colspan="8"><section class="gep-enrollment-expanded-card"><header><div><strong>All Term Enrollments</strong><small>Latest academic year and term first</small></div></header><div data-term-enrollment-content role="status" aria-live="polite">Loading all term enrollments...</div></section></td>';
        button.closest('tr').after(detail);
        const content=detail.querySelector('[data-term-enrollment-content]');
        try{
            const response=await fetch(`${root.dataset.url}/${id}/enrollments`,{headers:{Accept:'application/json'}});
            const data=await response.json().catch(()=>({}));
            if(!response.ok)throw Error(data.message||'Could not load enrollment records. Close and reopen to try again.');
            if(!detail.isConnected)return;
            content.innerHTML=gepEnrollmentTermsMarkup(data.data||[],id);
            const count=document.createElement('span');count.className='badge bg-primary-lt';count.textContent=`${data.data.length} record(s)`;detail.querySelector('header').append(count);
        }catch(error){if(!detail.isConnected)return;content.textContent=error.message;content.classList.add('text-danger');
            detail.dataset.failed='true';
        }
    });
}
