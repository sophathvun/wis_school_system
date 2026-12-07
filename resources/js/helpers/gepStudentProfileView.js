import {studentProfileMarkup,studentFamilyMarkup,printStudentProfile} from './studentProfileView.js';
import {gepEnrollmentTermsMarkup} from './gepEnrollmentExpansion.js';
import '../../css/components/gep-student-profile.css';
import '../../css/components/student-profile-birthplace.css';

const esc=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));

export function setupGepStudentProfileView(root,request,onError){
    const element=document.getElementById('gep-student-profile-modal'),content=element.querySelector('[data-profile-content]');
    const modal=bootstrap.Modal.getOrCreateInstance(element),buttons=element.querySelectorAll('[data-profile-print]');
    let version=0,current=null,logo='';
    element.addEventListener('hidden.bs.modal',()=>{version++;current=null;});
    buttons.forEach(button=>button.addEventListener('click',()=>printStudentProfile(content,current,modal,logo)));
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-action="profile"]');if(!button)return;
        const id=button.dataset.id,token=++version;
        current=null;buttons.forEach(button=>button.disabled=true);
        content.innerHTML='<div class="text-center text-secondary py-5" role="status">Loading student profile…</div>';modal.show();
        try{
            const [result,terms]=await Promise.all([request(`/${id}/student-profile`),request(`/${id}/enrollments`)]);
            if(token!==version)return;
            current=result.student;logo=result.logo||'';
            const source=document.createElement('div');source.innerHTML=studentProfileMarkup(current);
            const grid=source.querySelector(':scope > .row.g-4'),columns=grid.querySelectorAll(':scope > .col-md-6');
            const khmer=columns[0].querySelectorAll(':scope > div > .d-flex'),english=columns[1].querySelectorAll(':scope > div > .d-flex');
            const paired=document.createElement('div');paired.className='student-profile-paired-rows';
            khmer.forEach((row,index)=>{const pair=document.createElement('div');pair.className='student-profile-paired-row';row.classList.add('school-profile-khmer');pair.append(row,english[index]);paired.append(pair);});grid.replaceWith(paired);
            const heading=source.querySelector('.student-profile-section-header'),photo=source.querySelector(':scope > .text-center');
            const siblings=(result.siblings||[]).map(s=>`<div class="student-sibling-card">${s.photo_url?`<img class="student-sibling-photo" src="${esc(s.photo_url)}" alt="" loading="lazy">`:''}<div class="student-sibling-info"><strong>${esc(s.name_en)}</strong><div class="school-profile-khmer">${esc(s.name_kh)}</div><small>${esc(s.student_id)}</small></div></div>`).join('');
            photo.classList.replace('text-center','text-start');
            const photoRow=document.createElement('div');photoRow.className='student-photo-siblings-row';photoRow.append(photo);
            const siblingSection=document.createElement('div');siblingSection.className='student-siblings-section';siblingSection.innerHTML=`<div class="student-siblings-section-title"><span class="badge bg-blue-lt">Siblings: ${(result.siblings||[]).length}</span></div><div class="student-sibling-list">${siblings||'<span class="text-secondary">No siblings in permitted GEP campuses.</span>'}</div>`;photoRow.append(siblingSection);
            const card=document.createElement('section');card.className='student-profile-section-card';
            const header=document.createElement('div');header.className='student-profile-section-card-header';header.append(heading);
            const body=document.createElement('div');body.className='student-profile-section-card-body';body.append(photoRow,...source.children);card.append(header,body);content.replaceChildren(card);
            content.insertAdjacentHTML('beforeend',studentFamilyMarkup(current));
            content.insertAdjacentHTML('beforeend',`<section class="student-profile-section-card"><div class="student-profile-section-card-header"><h3 class="h3 mb-0">GEP ENROLLMENT</h3></div><div class="student-profile-section-card-body">${gepEnrollmentTermsMarkup(terms.data,Number(id))}</div></section>`);
            content.querySelectorAll('table').forEach(table=>table.classList.add('student-profile-enrollment-table'));
            const photoButton=content.querySelector('.student-profile-photo-view-trigger');
            if(photoButton){photoButton.dataset.gepPhoto=current.photo_url;photoButton.dataset.photoName=current.full_name_en||current.student_id;photoButton.dataset.photoDownload=`${root.dataset.url}/${id}/photo/download`;}
            buttons.forEach(button=>button.disabled=false);
        }catch(error){if(token!==version)return;current=null;content.innerHTML='<div class="alert alert-danger">Unable to load the student profile. Close and try again.</div>';onError(error);}
    });
}
