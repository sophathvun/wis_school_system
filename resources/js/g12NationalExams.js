import {Modal} from 'bootstrap';
import Swal from 'sweetalert2';
import {renderPagination} from './helpers/pagination.js';
import {createSeatPicker} from './scholarshipSeatPicker.js';
import {studentPhotoJpeg} from './helpers/studentPhotoEditor.js';
import {dateKhmer} from './helpers/staffProfileFields.js';
import {initG12ResultGraph} from './g12ResultGraph.js';
import {setupG12PhotoUpload} from './helpers/g12PhotoUpload.js';

const root=document.querySelector('[data-g12-exams]');
if(root){
    const get=s=>document.querySelector(s),base=root.dataset.base,tab=root.dataset.tab,permissions=JSON.parse(get('#g12Permissions').textContent);
    const escape=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const statusLabels={awaiting:'Awaiting certificate',available:'Available at school',collected:'Collected',not_applicable:'Not issued',review:'Needs review',pending:'Pending',passed:'Passed',failed:'Failed'};
    const badge=value=>`<span class="badge ${value==='collected'||value==='passed'?'bg-green-lt':value==='failed'?'bg-red-lt':'bg-blue-lt'}">${escape(statusLabels[value]??value)}</span>`;
    const api=async(path,body)=>{
        const result=await fetch(base+path,{method:body?'POST':'GET',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':get('meta[name=csrf-token]')?.content,...(body&&!(body instanceof FormData)?{'Content-Type':'application/json'}:{})},body:body?(body instanceof FormData?body:JSON.stringify(body)):undefined});
        const fallback=result.status===413?'This upload exceeds the server request limit. Try a smaller ZIP or ask your server administrator to increase the upload limit.':result.status===419||result.status===401?'Your session expired. Refresh the page and sign in again.':result.redirected?'The server redirected this request instead of returning the preview. Refresh and sign in again; if the upload is still rejected, try a smaller ZIP.':'The server did not return a valid response. Please retry; if this continues, ask your administrator to check the upload error.';
        if(result.redirected||!result.headers.get('Content-Type')?.toLowerCase().includes('json'))throw new Error(fallback);
        let data;try{data=await result.json();}catch{throw new Error(fallback);}
        if(!data||typeof data!=='object')throw new Error(fallback);
        if(!result.ok){const error=new Error(result.status===413?fallback:Object.values(data.errors??{}).flat().join('\n')||data.message||fallback);error.fields=data.errors;throw error;}return data;
    };
    let busy=false,meta,editing,centerEditing,detail,importBatch,importPreview,photoBatch,photoEntries=[],photoYear=null,photoUpload=null;
    const pickers=new Map();
    const run=async action=>{if(busy)return;busy=true;root.setAttribute('aria-busy','true');photoUpload?.sync();try{await action();}catch(error){await Swal.fire({icon:'error',title:'G12 National Exams',text:error.message});}finally{busy=false;root.setAttribute('aria-busy','false');photoUpload?.sync();}};
    const saved=message=>Swal.fire({icon:'success',title:'Saved',text:message});
    const modal=id=>Modal.getOrCreateInstance(get(id));
    initG12ResultGraph(root);
    get('[data-g12-report-toggle]')?.addEventListener('click',event=>{
        const button=event.currentTarget;
        const collapsed=get('[data-g12-report-layout]').classList.toggle('is-collapsed');
        button.setAttribute('aria-expanded',String(!collapsed));
        button.setAttribute('aria-label',collapsed?'Expand report tabs':'Collapse report tabs');
        button.querySelector('i').className=`ti ti-layout-sidebar-left-${collapsed?'expand':'collapse'}`;
    });
    root.querySelectorAll('[data-g12-report-tab]').forEach(button=>button.addEventListener('click',()=>{
        const key=button.dataset.g12ReportTab;
        root.querySelectorAll('[data-g12-report-tab]').forEach(item=>{const active=item===button;item.classList.toggle('active',active);item.setAttribute('aria-selected',String(active));});
        root.querySelectorAll('[data-g12-report-panel]').forEach(panel=>panel.hidden=panel.dataset.g12ReportPanel!==key);
        if(key==='certificate')return;
        if(key==='graph'){root.dispatchEvent(new Event('g12-graph-open'));return;}
        run(async()=>{
            const target=get(`[data-g12-report-summary="${key}"]`);
            const query=filters();
            if(!query.get('academic_year')){target.textContent='Select an Academic Year to display the report.';return;}
            target.textContent='Loading report…';
            query.set('tab','reports');query.set('per_page','all');
            const result=await api('/list?'+query);
            const counts={Passed:0,Failed:0,Pending:0};
            result.data.forEach(student=>{const grade=String(student.overall_grade||'').toUpperCase();counts[['A','B','C','D','E'].includes(grade)?'Passed':grade==='F'?'Failed':'Pending']++;});
            const total=result.data.length;
            target.innerHTML=key==='graph'?Object.entries(counts).map(([label,count])=>`<div>${label}: <strong>${count}</strong> (${total?(count*100/total).toFixed(2):'0.00'}%)<div class="g12-report-bar"><span style="width:${total?count*100/total:0}%"></span></div></div>`).join(''):`<div class="table-responsive"><table class="table"><thead><tr><th>Result</th><th>Students</th><th>Percentage</th></tr></thead><tbody>${Object.entries(counts).map(([label,count])=>`<tr><td>${label}</td><td>${count}</td><td>${total?(count*100/total).toFixed(2):'0.00'}%</td></tr>`).join('')}<tr><th>Total</th><th>${total}</th><th>${total?'100':'0'}%</th></tr></tbody></table></div>`;
        });
    }));
    const optionList=(rows,label,id='id')=>rows.map(r=>`<option value="${escape(r[id])}">${escape(typeof label==='function'?label(r):r[label])}</option>`).join('');
    const options=(select,rows,label,id='id')=>{if(!select)return;const value=select.value,emptyLabel=select.dataset.emptyLabel??select.dataset.placeholder??'Select';select.innerHTML=`<option value="">${escape(emptyLabel)}</option>`+optionList(rows,label,id);select.value=value;pickers.get(select)?.refresh();};
    const field=(name,label,value='',attrs='')=>`<div><label class="form-label" for="edit-${escape(name)}">${escape(label)}</label><input class="form-control" id="edit-${escape(name)}" name="${escape(name)}" value="${escape(value)}" ${attrs}></div>`;
    function refreshPickers(scope){scope.querySelectorAll('.scholarship-field select').forEach(select=>{if(!pickers.has(select))pickers.set(select,createSeatPicker(select));else pickers.get(select).refresh();});}
    const filterForm=get('[data-g12-filters]'),filterToggle=get('[data-g12-filter-toggle]');
    const syncFilterField=control=>{if(!control?.matches('select[name],input[name]'))return;const field=control.closest('.premium-form-field');if(field)field.classList.toggle('has-value',String(control.value??'').trim()!=='');};
    const syncFilterFields=()=>filterForm?.querySelectorAll('select,input').forEach(syncFilterField);
    filterForm?.addEventListener('input',event=>syncFilterField(event.target));
    filterForm?.addEventListener('change',event=>syncFilterField(event.target));
    if(filterForm&&filterToggle){
        const phoneLayout=window.matchMedia('(max-width: 767.98px)');
        const setFiltersExpanded=expanded=>{
            if(!expanded&&filterForm.contains(document.activeElement))filterToggle.focus();
            filterForm.hidden=!expanded;
            filterToggle.setAttribute('aria-expanded',String(expanded));
            filterToggle.setAttribute('aria-label',expanded?'Collapse data filters':'Expand data filters');
            filterToggle.querySelector('i').className=expanded?'ti ti-chevron-up':'ti ti-chevron-down';
            filterForm.dataset.g12FiltersReady='true';
        };
        setFiltersExpanded(!phoneLayout.matches);
        filterToggle.addEventListener('click',()=>setFiltersExpanded(filterForm.hidden));
        phoneLayout.addEventListener('change',()=>setFiltersExpanded(!phoneLayout.matches));
    }
    const syncYearCampuses=()=>{
        if(!meta||!filterForm?.elements.campus_id)return;
        const year=filterForm.elements.academic_year?.value;
        const ids=new Set((meta.campuses_by_year?.[year]||[]).map(String));
        options(filterForm.elements.campus_id,year?meta.campuses.filter(campus=>ids.has(String(campus.id))):meta.campuses,'campus_name_en');
        syncFilterFields();
    };
    const syncCertificateLocations=(changed='')=>{
        if(tab!=='certificates'||!meta||!filterForm)return;
        const controls=filterForm.elements;
        if(['academic_year','campus_id','grade','center_id'].includes(changed))controls.room.value=controls.seat.value='';
        if(changed==='room')controls.seat.value='';
        const rows=(meta.exam_seats??[]).filter(row=>['academic_year','campus_id','grade','center_id'].every(key=>!controls[key]?.value||String(row[key]??'')===controls[key].value));
        const choices=(records,key)=>[...new Set(records.map(row=>String(row[key]??'')).filter(value=>value.trim()!==''))].sort((a,b)=>a.localeCompare(b,undefined,{numeric:true})).map(value=>({id:value,label:value}));
        options(controls.room,choices(rows,'room'),'label');
        options(controls.seat,choices(rows.filter(row=>!controls.room.value||row.room===controls.room.value),'seat'),'label');
        syncFilterFields();
    };
    filterForm?.addEventListener('change',event=>{
        if(event.target.name==='academic_year')syncYearCampuses();
        syncCertificateLocations(event.target.name);
    },true);
    const loadMeta=async()=>{
        meta=await api('/meta?tab='+tab);
        for(const [name,rows,label,id]of [['academic_year',meta.years.map(v=>({id:v,label:v})),'label'],['language_exam',meta.exam_languages.map(v=>({id:v,label:v})),'label'],['class_selected',meta.selected_classes.map(v=>({id:v,label:v})),'label'],['campus_id',meta.campuses,'campus_name_en'],['center_id',meta.centers,'name'],['record_id',meta.students,r=>[r.name_kh,r.name_en].filter(Boolean).join(' / ')||r.student_code],['grade',meta.grades.map(v=>({id:v,label:v})),'label'],['result_status',['pending','passed','failed'].map(v=>({id:v,label:statusLabels[v]})),'label'],['certificate_type',[{id:'soft',label:'Soft Certificate'},{id:'hard',label:'Hard Certificate'}],'label'],['certificate_status',Object.entries(statusLabels).filter(([v])=>['awaiting','available','collected','not_applicable','review'].includes(v)).map(([id,label])=>({id,label})),'label']])options(get(`[data-g12-filters] [name="${name}"]`),rows,label,id);
        const photoYearSelect=get('#photoYear');
        if(photoYearSelect){
            options(photoYearSelect,meta.years.map(year=>({id:year,label:year})),'label');
            photoYearSelect.disabled=!meta.years.length;
            get('[data-g12-photo-year-empty]').hidden=!!meta.years.length;
            photoUpload?.sync();
        }
        syncYearCampuses();
        syncCertificateLocations();
        if(tab==='scoring')prepareScoringTools();
        refreshPickers(root);syncFilterFields();
    };
    const filters=()=>new URLSearchParams(get('[data-g12-filters]')?new FormData(get('[data-g12-filters]')):[]);
    const studentClass=r=>{const campus=String(r.campus??'').trim(),grade=String(r.grade??'').trim();if(!campus)return grade;if(!grade)return campus;return grade.toLowerCase().startsWith(`${campus.toLowerCase()}-`)?grade:`${campus}-${grade}`;};
    const assignmentGrade=r=>[String(r.academic_year??'').trim(),studentClass(r)].filter(Boolean).join('-');
    const studentDob=value=>dateKhmer(value).replace(/^០/u,'');
    const examDate=value=>dateKhmer(value)||value||'—';
    const addedDate=value=>{if(!value)return '—';const date=new Date(value);return Number.isNaN(date.getTime())?String(value):date.toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'}).replace(/ /g,'-');};
    const examLanguageKhmer=value=>({english:'អង់គ្លេស',khmer:'ខ្មែរ',french:'បារាំង'}[String(value??'').trim().toLowerCase()]||String(value??'').trim());
    const resultFromLetterGrade=value=>{const grade=String(value??'').trim().toUpperCase();return ['A','B','C','D','E'].includes(grade)?'passed':grade==='F'?'failed':'pending';};
    const resultScoreRank=value=>{const rank=String(value??'').trim();if(!rank)return '—';const number=Number(rank);return Number.isFinite(number)?number.toFixed(3):rank;};
    const gradeInput=(value,attribute,label,canScore,extraClass='')=>`<input type="text" class="form-control g12-score-input g12-grade-input ${extraClass} ${String(value??'').trim().toUpperCase()==='F'?'is-failing-grade':''}" maxlength="1" pattern="[A-Fa-f]" inputmode="text" autocomplete="off" autocapitalize="characters" value="${escape(value)}" ${attribute} aria-label="${escape(label)}" ${canScore?'':'disabled'}>`;
    const subjectScores=(subjects,canScore)=>subjects?.length?`<div class="g12-subject-scores">${subjects.map(subject=>`<label><small>${escape(subject.label)}</small>${gradeInput(subject.value,`data-g12-subject-score="${escape(subject.key)}"`,`${subject.label} grade`,canScore,'g12-subject-grade-input')}</label>`).join('')}</div>`:'<span class="text-secondary">No subjects configured for this exam language and selected class.</span>';
    const subjectResults=subjects=>subjects?.length?`<div class="g12-subject-scores">${subjects.map(subject=>`<span><small>${escape(subject.label)}</small><strong class="${String(subject.value??'').toUpperCase()==='F'?'text-danger':''}">${escape(subject.value||'—')}</strong></span>`).join('')}</div>`:'<span class="text-secondary">No subjects configured for this examination.</span>';
    const recordRows=res=>res.data.map((r,i)=>`<tr>
        <td class="text-center g12-number-cell" data-label="No.">${res.from+i}</td>
        <td class="g12-photo-cell" data-label="Photo">${r.photo_url?`<button type="button" class="g12-photo-trigger" data-g12-photo-view="${escape(r.photo_url)}" data-g12-photo-title="${escape(r.name_en||r.student_code||'Student Photo')}" aria-label="View photo of ${escape(r.name_en||r.student_code||'student')}"><img src="${escape(r.photo_url)}" class="g12-photo" loading="lazy" alt="Photo of ${escape(r.name_en||r.student_code||'student')}"></button>`:'—'}</td>
        <td class="g12-student-cell" data-label="Student"><strong class="school-profile-khmer">${escape(r.name_kh||'—')}</strong><div class="g12-student-name-en">${escape(r.name_en||'—')}</div><div class="g12-student-dob"><span>DOB:</span><span class="school-profile-khmer">${escape(studentDob(r.dob)||'—')}</span></div></td>
        <td class="g12-grade-cell" data-label="Grade"><strong>${escape(r.academic_year||'—')}</strong><div>${escape(studentClass(r)||'—')}</div></td>
        <td class="g12-parents-cell" data-label="Parents"><div class="g12-parent-grid"><div class="g12-parent-entry"><div class="g12-parent-name school-profile-khmer"><span>ម្តាយ៖</span> ${escape(r.mother_name||'—')}</div><small><i class="ti ti-briefcase" aria-hidden="true"></i>${escape(r.mother_occupation||'—')}</small></div><div class="g12-parent-entry"><div class="g12-parent-name school-profile-khmer"><span>ឪពុក៖</span> ${escape(r.father_name||'—')}</div><small><i class="ti ti-briefcase" aria-hidden="true"></i>${escape(r.father_occupation||'—')}</small></div></div></td>
        <td class="g12-g9-cell" data-label="G9 National Exams"><div class="g12-g9-center" aria-label="G9 exam center" title="${escape(r.g9_exam_center||'—')}">${escape(r.g9_exam_center||'—')}</div><div class="g12-g9-date school-profile-khmer" aria-label="G9 exam date">${escape(examDate(r.g9_exam_date))}</div><div class="g12-g9-seat school-profile-khmer" aria-label="G9 room and seat"><span>បន្ទប់លេខៈ ${escape(r.g9_exam_room||'—')}</span><span>តុលេខៈ ${escape(r.g9_exam_seat||'—')}</span></div></td>
        <td class="g12-g12-cell school-profile-khmer" data-label="G12 National Exams"><div class="g12-g12-overview"><div class="g12-g12-detail g12-g12-language">ប្រឡងភាសា៖ <span>${escape(examLanguageKhmer(r.language_exam)||'—')}</span></div><div class="g12-g12-detail g12-g12-class">ថ្នាក់៖ <span>${escape(r.class_selected||'—')}</span></div></div><div class="g12-g12-center" title="${escape(r.center||'—')}">មណ្ឌល៖ <span>${escape(r.center||'—')}</span></div><div class="g12-g12-date">សម័យប្រឡង៖ <span>${escape(r.g12_exam_date||'—')}</span></div><div class="g12-g12-seat" aria-label="G12 room and seat"><span>លេខបន្ទប់៖ ${escape(r.room||'—')}</span><span>លេខតុ៖ ${escape(r.seat||'—')}</span></div></td>
        <td class="g12-action-cell" data-label="Actions"><div class="d-flex gap-2"><button class="btn btn-sm btn-outline-primary" data-g12-view="${r.id}"><i class="ti ti-eye me-1"></i>View</button>${r.can_edit?`<button class="btn btn-sm btn-outline-primary" data-g12-edit="${r.id}" aria-label="Edit student"><i class="ti ti-edit me-1"></i><span class="g12-action-label">Edit</span></button>`:''}</div></td>
    </tr>`).join('')||'<tr><td colspan="8" class="text-center py-4">No student exam records match these filters.</td></tr>';
    const fileSize=value=>{const bytes=Number(value??0);if(!bytes)return '0 KB';return bytes>=1048576?`${(bytes/1048576).toFixed(1)} MB`:`${Math.max(1,Math.round(bytes/1024))} KB`;};
    const certificateDocument=(file,label,canView=true)=>{
        if(!canView)return `<div class="g12-certificate-document is-empty"><span class="g12-certificate-document-icon"><i class="ti ti-lock" aria-hidden="true"></i></span><div><strong>${escape(label)}</strong><small>Document access restricted</small></div></div>`;
        if(!file)return `<div class="g12-certificate-document is-empty"><span class="g12-certificate-document-icon"><i class="ti ti-file-off" aria-hidden="true"></i></span><div><strong>${escape(label)}</strong><small>Not uploaded</small></div></div>`;
        const title=`${label} · ${file.original_name}`;
        const preview=file.is_image
            ?`<button type="button" class="g12-certificate-preview" data-g12-photo-view="${escape(file.url)}" data-g12-photo-download-url="${escape(file.download_jpg||'')}" data-g12-photo-title="${escape(title)}" aria-label="View ${escape(title)}"><img src="${escape(file.thumbnail_url)}" alt="${escape(label)} thumbnail" loading="lazy"></button>`
            :`<a class="g12-certificate-preview is-pdf" href="${escape(file.url)}" target="_blank" rel="noopener" aria-label="Open ${escape(title)}"><i class="ti ti-file-type-pdf" aria-hidden="true"></i></a>`;
        return `<div class="g12-certificate-document">${preview}<div class="g12-certificate-document-info"><strong>${escape(label)}</strong><small title="${escape(file.original_name)}">${escape(file.original_name)}</small><span>${fileSize(file.size)}${file.optimized?' · Optimized WebP':''}</span></div><a class="g12-certificate-download" href="${escape(file.download_jpg||file.download)}" aria-label="Download ${escape(label)}${file.is_image?' as high-quality JPG':''}"><i class="ti ti-download" aria-hidden="true"></i></a></div>`;
    };
    const certificateCell=(record,type)=>{
        const certificate=record.certificates?.find(item=>item.type===type),source=record.documents?.[`${type}_certificate`],receipt=record.documents?.[`${type}_certificate_received`];
        const label=type==='soft'?'Provisional Certificate':'Diploma';
        if(!record.certificate_eligible)return `<td class="g12-certificate-cell" data-label="${label}"><div class="g12-certificate-group is-not-issued"><div class="g12-certificate-group-header">${badge('not_applicable')}</div><p class="g12-certificate-remark">${escape(certificate?.remark||'Certificate not issued — Failed National Examination')}</p></div></td>`;
        const manage=record.can_upload_documents||record.can_manage_collection?`<button type="button" class="btn btn-sm btn-outline-primary g12-certificate-manage" data-g12-certificate-manage="${record.id}" data-certificate-type="${type}"><i class="ti ti-folder-open me-1" aria-hidden="true"></i>Manage</button>`:'';
        return `<td class="g12-certificate-cell" data-label="${label}"><div class="g12-certificate-group"><div class="g12-certificate-group-header">${badge(certificate?.status??'awaiting')}${manage}</div>${certificateDocument(source,'MoEYS Copy',record.can_view_documents)}${certificateDocument(receipt,'Signed Receipt',record.can_view_documents)}</div></td>`;
    };
    const trackingRows=res=>res.data.map((r,i)=>`<tr>
        <td class="text-center g12-tracking-number-cell" data-label="No."><span class="badge g12-tracking-number-badge">${res.from+i}</span></td>
        <td data-label="Photo">${r.photo_url?`<button type="button" class="g12-photo-trigger" data-g12-photo-view="${escape(r.photo_url)}" data-g12-photo-title="${escape(r.name_en||r.student_code||'Student Photo')}" aria-label="View photo of ${escape(r.name_en||r.student_code||'student')}"><img src="${escape(r.photo_url)}" class="g12-photo" loading="lazy" alt="Photo of ${escape(r.name_en||r.student_code||'student')}"></button>`:'&mdash;'}</td>
        <td data-label="Student"><strong class="school-profile-khmer">${escape(r.name_kh||'—')}</strong><div class="g12-student-name-en">${escape(r.name_en||'—')}</div><div class="text-secondary">${escape(r.student_code)}</div></td>
        <td class="g12-tracking-grade" data-label="Grade"><strong>${escape(r.academic_year)}</strong><div>${escape(r.campus)} / ${escape(r.grade)}</div></td>
        <td class="g12-tracking-examination" data-label="Examination"><strong>${escape(r.center??'Not assigned')}</strong><div class="g12-tracking-exam-date"><span>Exam Date:</span> ${escape(r.g12_exam_date||'—')}</div><div class="g12-tracking-room-seat"><span>Room: ${escape(r.room||'—')}</span><b aria-hidden="true">|</b><span>Seat: ${escape(r.seat||'—')}</span></div><div class="g12-tracking-result"><span>Letter Grade: <strong>${escape(r.overall_grade||'—')}</strong></span>${badge(r.result_status)}</div></td>
        ${certificateCell(r,'soft')}${certificateCell(r,'hard')}
        <td class="g12-action-cell" data-label="Actions"><button class="btn btn-sm btn-outline-primary" data-g12-view="${r.id}"><i class="ti ti-eye me-1"></i>View</button></td>
    </tr>`).join('')||'<tr><td colspan="8" class="text-center py-4">No student exam records match these filters.</td></tr>';
    const assignmentCenterOptions=record=>`<option value="">Select Exam Center</option>${meta.centers.map(center=>`<option value="${center.id}" ${String(center.id)===String(record.center_id)?'selected':''} ${!center.active&&String(center.id)!==String(record.center_id)?'disabled':''}>${escape(center.name)}${center.active?'':' (Inactive)'}</option>`).join('')}`;
    const assignmentRows=res=>res.data.map((r,i)=>`<tr data-g12-assignment-row data-record-id="${r.id}" data-version="${r.version}" data-can-assign="${r.can_assign?'true':'false'}">
        <td class="text-center g12-assignment-number" data-label="No.">${res.from+i}</td>
        <td class="g12-assignment-photo" data-label="Photo">${r.photo_url?`<button type="button" class="g12-photo-trigger" data-g12-photo-view="${escape(r.photo_url)}" data-g12-photo-title="${escape(r.name_en||r.student_code||'Student Photo')}" aria-label="View photo of ${escape(r.name_en||r.student_code||'student')}"><img src="${escape(r.photo_url)}" class="g12-photo" loading="lazy" alt="Photo of ${escape(r.name_en||r.student_code||'student')}"></button>`:'—'}</td>
        <td class="g12-assignment-student" data-label="Student"><strong class="school-profile-khmer">${escape(r.name_kh||'—')}</strong><span>${escape(r.name_en||'—')}</span></td>
        <td class="g12-assignment-grade" data-label="Grade">${escape(assignmentGrade(r)||'—')}</td>
        <td data-label="Phone Number"><span class="g12-assignment-phone"><i class="ti ti-phone" aria-hidden="true"></i>${escape(r.phone_number||'—')}</span></td>
        <td class="g12-assignment-center-cell" data-label="Examinations"><div class="scholarship-field"><label class="visually-hidden" for="assignment-center-${r.id}">Exam Center for ${escape(r.name_en||r.student_code)}</label><select class="form-select" id="assignment-center-${r.id}" data-g12-assignment-center data-placeholder="Select Exam Center" ${r.can_assign?'':'disabled'}>${assignmentCenterOptions(r)}</select></div><div class="g12-assignment-exam-meta school-profile-khmer"><span>ប្រឡងជាភាសា៖ ${escape(examLanguageKhmer(r.language_exam)||'—')}</span><span>ថ្នាក់៖ ${escape(r.class_selected||'—')}</span></div><small class="g12-assignment-status text-secondary" data-g12-assignment-status aria-live="polite"></small></td>
        <td data-label="Room"><input class="form-control g12-assignment-input" data-g12-assignment-room value="${escape(r.room||'')}" maxlength="80" aria-label="Room for ${escape(r.name_en||r.student_code)}" ${r.can_assign?'':'disabled'}></td>
        <td data-label="Seat"><input class="form-control g12-assignment-input" data-g12-assignment-seat value="${escape(r.seat||'')}" maxlength="80" aria-label="Seat for ${escape(r.name_en||r.student_code)}" ${r.can_assign?'':'disabled'}></td>
        <td class="g12-assignment-added" data-label="Added by"><strong>${escape(r.added_by?.name||'System')}</strong><span>${escape(r.added_by?.position||'—')}</span><div class="g12-assignment-added-meta"><span>${escape(r.added_by?.campus||'—')}</span><time datetime="${escape(r.added_by?.date||'')}">${escape(addedDate(r.added_by?.date))}</time></div></td>
    </tr>`).join('')||'<tr><td colspan="9" class="text-center py-4">No students match these filters.</td></tr>';
    const scoringRows=res=>res.data.map((r,i)=>`<tr data-g12-scoring-row data-record-id="${r.id}" data-version="${r.version}" data-can-score="${r.can_score?'true':'false'}" data-letter-grade="${escape(r.overall_grade||'')}">
        <td class="text-center g12-scoring-number" data-label="No.">${res.from+i}</td>
        <td class="g12-scoring-photo" data-label="Photo">${r.photo_url?`<button type="button" class="g12-photo-trigger" tabindex="-1" data-g12-photo-view="${escape(r.photo_url)}" data-g12-photo-title="${escape(r.name_en||r.student_code||'Student Photo')}" aria-label="View photo of ${escape(r.name_en||r.student_code||'student')}"><img src="${escape(r.photo_url)}" class="g12-photo" loading="lazy" alt="Photo of ${escape(r.name_en||r.student_code||'student')}"></button>`:'—'}</td>
        <td class="g12-scoring-student" data-label="Student"><strong class="school-profile-khmer">${escape(r.name_kh||'—')}</strong><span>${escape(r.name_en||'—')}</span><small>${escape(r.student_code||'—')}</small></td>
        <td data-label="Grade">${escape(assignmentGrade(r)||'—')}</td>
        <td class="g12-scoring-exam" data-label="Examinations"><strong>${escape(r.center||'Not assigned')}</strong><span class="school-profile-khmer">${escape(examLanguageKhmer(r.language_exam)||'—')} <b aria-hidden="true">|</b> ${escape(r.class_selected||'—')}</span><div class="g12-scoring-room-seat"><span>Room: ${escape(r.room||'—')}</span><b aria-hidden="true">|</b><span>Seat: ${escape(r.seat||'—')}</span></div></td>
        <td data-label="Subject Scores">${subjectScores(r.subject_scores,r.can_score)}</td>
        <td class="g12-score-rank-cell" data-label="Score / Rank"><input type="number" class="form-control g12-score-input g12-rank-input" min="0" max="999.999" step="0.001" inputmode="decimal" value="${escape(r.score_rank)}" data-g12-score-rank aria-label="Score or rank for ${escape(r.name_en||r.student_code)}" ${r.can_score?'':'disabled'}><small class="g12-score-status text-secondary" data-g12-score-status aria-live="polite"></small></td>
        <td class="g12-scoring-letter" data-label="Letter Grade">${gradeInput(r.overall_grade,'data-g12-letter-grade','Overall Letter Grade',r.can_score,'g12-letter-grade-input')}</td>
        <td class="g12-scoring-result" data-label="Result"><span data-g12-result-badge>${badge(resultFromLetterGrade(r.overall_grade))}</span></td>
        <td class="g12-scoring-actions" data-label="Actions"><button class="btn btn-sm btn-outline-primary" tabindex="-1" data-g12-view="${r.id}"><i class="ti ti-eye me-1" aria-hidden="true"></i>View</button></td>
    </tr>`).join('')||'<tr><td colspan="10" class="text-center py-4">No students match these filters.</td></tr>';
    const resultRows=res=>res.data.map((r,i)=>`<tr>
        <td class="text-center g12-scoring-number" data-label="No.">${res.from+i}</td>
        <td class="g12-scoring-photo" data-label="Photo">${r.photo_url?`<button type="button" class="g12-photo-trigger" data-g12-photo-view="${escape(r.photo_url)}" data-g12-photo-title="${escape(r.name_en||r.student_code||'Student Photo')}" aria-label="View photo of ${escape(r.name_en||r.student_code||'student')}"><img src="${escape(r.photo_url)}" class="g12-photo" loading="lazy" alt="Photo of ${escape(r.name_en||r.student_code||'student')}"></button>`:'—'}</td>
        <td class="g12-scoring-student" data-label="Student"><strong class="school-profile-khmer">${escape(r.name_kh||'—')}</strong><span>${escape(r.name_en||'—')}</span><small>${escape(r.student_code||'—')}</small></td>
        <td data-label="Grade">${escape(assignmentGrade(r)||'—')}</td>
        <td class="g12-scoring-exam" data-label="Examinations"><strong>${escape(r.center||'Not assigned')}</strong><span>Exam Date: ${escape(r.g12_exam_date||'—')}</span><span class="school-profile-khmer">${escape(examLanguageKhmer(r.language_exam)||'—')} <b aria-hidden="true">|</b> ${escape(r.class_selected||'—')}</span><div class="g12-scoring-room-seat"><span>Room: ${escape(r.room||'—')}</span><b aria-hidden="true">|</b><span>Seat: ${escape(r.seat||'—')}</span></div></td>
        <td data-label="Subject Results">${subjectResults(r.subject_scores)}</td>
        <td class="g12-score-rank-cell" data-label="Score / Rank"><strong>${escape(resultScoreRank(r.score_rank))}</strong></td>
        <td class="g12-scoring-letter" data-label="Letter Grade"><strong class="g12-result-letter ${String(r.overall_grade??'').toUpperCase()==='F'?'is-failing-grade':''}">${escape(r.overall_grade||'—')}</strong></td>
        <td class="g12-scoring-result" data-label="Result">${badge(r.result_status)}</td>
        <td class="g12-scoring-actions" data-label="Actions"><button class="btn btn-sm btn-outline-primary" data-g12-view="${r.id}"><i class="ti ti-eye me-1" aria-hidden="true"></i>View</button></td>
    </tr>`).join('')||'<tr><td colspan="10" class="text-center py-4">No student results match these filters.</td></tr>';
    const renderRecordSummary=summary=>{
        const panel=get('[data-g12-summary]');if(!panel)return;
        const values={total:summary?.total??0,male:summary?.male??0,female:summary?.female??0,'science-khmer':summary?.groups?.science_khmer??0,'science-english':summary?.groups?.science_english??0,'social-khmer':summary?.groups?.social_khmer??0,'social-english':summary?.groups?.social_english??0};
        for(const [name,value]of Object.entries(values)){const target=panel.querySelector(`[data-g12-summary-${name}]`);if(target)target.textContent=Number(value).toLocaleString();}
        const campuses=panel.querySelector('[data-g12-summary-campuses]'),entries=Object.entries(summary?.campuses??{});
        campuses.innerHTML=entries.length?entries.map(([name,total])=>`<span class="g12-summary-campus"><span>${escape(name)}:</span> <strong>${Number(total).toLocaleString()}</strong></span>`).join(''):'<div class="g12-summary-empty">No students match the selected filters.</div>';
    };
    const resetRecordSummary=()=>{renderRecordSummary(null);const campuses=get('[data-g12-summary-campuses]');if(campuses)campuses.innerHTML='<div class="g12-summary-empty">Select an Academic Year to display totals.</div>';};
    const renderAssignmentSummary=summary=>{
        const panel=get('[data-g12-assignment-summary]');if(!panel)return;
        const values={total:summary?.total??0,male:summary?.male??0,female:summary?.female??0,
            'center-assigned':summary?.centers?.assigned??0,'center-blank':summary?.centers?.blank??0,
            'room-assigned':summary?.rooms?.assigned??0,'room-blank':summary?.rooms?.blank??0,
            'seat-assigned':summary?.seats?.assigned??0,'seat-blank':summary?.seats?.blank??0};
        for(const [name,value]of Object.entries(values)){const target=panel.querySelector(`[data-g12-assignment-summary-${name}]`);if(target)target.textContent=Number(value).toLocaleString();}
    };
    const resetAssignmentSummary=()=>renderAssignmentSummary(null);
    const renderScoringSummary=summary=>{
        const panel=get('[data-g12-scoring-summary]');if(!panel)return;
        const values={total:summary?.total??0,male:summary?.male??0,female:summary?.female??0,
            khmer:summary?.languages?.khmer??0,english:summary?.languages?.english??0,
            'science-khmer':summary?.groups?.science_khmer??0,'social-khmer':summary?.groups?.social_khmer??0,
            'science-english':summary?.groups?.science_english??0,'social-english':summary?.groups?.social_english??0};
        for(const [name,value]of Object.entries(values)){const target=panel.querySelector(`[data-g12-scoring-summary-${name}]`);if(target)target.textContent=Number(value).toLocaleString();}
        for(const stat of panel.querySelectorAll('[data-grade]')){
            const grade=summary?.grades?.[stat.dataset.grade]??{};
            stat.querySelector('[data-grade-total]').textContent=Number(grade.total??0).toLocaleString();
            stat.querySelector('[data-grade-percentage]').textContent=`${Number(grade.percentage??0).toLocaleString(undefined,{maximumFractionDigits:1})}%`;
            stat.querySelector('[data-grade-male]').textContent=Number(grade.male??0).toLocaleString();
            stat.querySelector('[data-grade-female]').textContent=Number(grade.female??0).toLocaleString();
        }
    };
    const resetScoringSummary=()=>renderScoringSummary(null);
    const renderCertificateSummary=summary=>{
        const panel=get('[data-g12-certificate-summary]');if(!panel)return;
        for(const name of ['total','passed','failed'])panel.querySelector(`[data-g12-certificate-${name}]`).textContent=Number(summary?.[name]??0).toLocaleString();
        for(const name of ['passed','failed'])panel.querySelector(`[data-g12-certificate-${name}-percentage]`).textContent=`${Number(summary?.[`${name}_percentage`]??0).toLocaleString(undefined,{maximumFractionDigits:1})}%`;
        const percentage=value=>`${Math.min(100,Math.max(0,Number(value??0)))}%`;
        panel.querySelector('[data-g12-certificate-pending]').textContent=Number(summary?.pending??0).toLocaleString();
        panel.querySelector('[data-g12-candidate-pending]').hidden=!summary?.pending;
        for(const name of ['passed','failed'])panel.querySelector(`[data-g12-candidate-${name}-bar]`).style.width=percentage(summary?.[`${name}_percentage`]);
        for(const card of panel.querySelectorAll('[data-g12-collection-card]')){
            const stats=summary?.[card.dataset.g12CollectionCard]??{};
            for(const name of ['total','collected','not_yet','awaiting','available','review','not_applicable'])card.querySelector(`[data-collection-${name.replaceAll('_','-')}]`).textContent=Number(stats[name]??0).toLocaleString();
            for(const name of ['collected','not_yet','review']){
                card.querySelector(`[data-collection-${name.replaceAll('_','-')}-percentage]`).textContent=`${Number(stats[`${name}_percentage`]??0).toLocaleString(undefined,{maximumFractionDigits:1})}%`;
                card.querySelector(`[data-collection-${name.replaceAll('_','-')}-bar]`).style.width=percentage(stats[`${name}_percentage`]);
            }
            card.querySelector('[data-collection-review-note]').hidden=!stats.review;
            card.querySelector('[data-collection-not-applicable-note]').hidden=!stats.not_applicable;
        }
    };
    const disposeAssignmentPickers=rows=>rows.querySelectorAll('[data-g12-assignment-center]').forEach(select=>{pickers.get(select)?.destroy?.();pickers.delete(select);});
    const load=async(page=1,perPage=get('#g12PerPage')?.value??15)=>{
        const rows=get('[data-g12-records]');if(!rows)return;
        if(!filterForm?.elements.academic_year?.value){if(tab==='assign-centers')disposeAssignmentPickers(rows);rows.innerHTML=`<tr><td colspan="${tab==='records'||tab==='certificates'?8:tab==='assign-centers'?9:tab==='scoring'?10:9}" class="text-center py-4">Select an Academic Year to display records.</td></tr>`;get('#g12Pagination').innerHTML='';resetRecordSummary();resetAssignmentSummary();resetScoringSummary();renderCertificateSummary(null);return;}
        const query=filters();query.set('tab',tab);query.set('page',page);query.set('per_page',perPage);
        const res=await api('/list?'+query);if(tab==='assign-centers')disposeAssignmentPickers(rows);rows.innerHTML=tab==='records'?recordRows(res):(tab==='assign-centers'?assignmentRows(res):(tab==='scoring'?scoringRows(res):(tab==='results'?resultRows(res):trackingRows(res))));if(tab==='records')renderRecordSummary(res.summary);if(tab==='assign-centers'){renderAssignmentSummary(res.summary);refreshPickers(rows);}if(tab==='scoring'||tab==='results')renderScoringSummary(res.summary);if(tab==='certificates')renderCertificateSummary(res.summary);
        renderPagination(res,'g12Pagination','g12PerPage',(p,size)=>run(()=>load(p,size)),['all',15,25,50,100]);
    };
    const refreshScoringSummary=async()=>{
        if(tab!=='scoring'||!filterForm?.elements.academic_year?.value)return;
        const query=filters();query.set('tab',tab);query.set('page','1');query.set('per_page','15');
        renderScoringSummary((await api('/list?'+query)).summary);
    };
    const refreshAssignmentSummary=async()=>{
        if(tab!=='assign-centers'||!filterForm?.elements.academic_year?.value)return;
        const query=filters();query.set('tab',tab);query.set('page','1');query.set('per_page','15');
        renderAssignmentSummary((await api('/list?'+query)).summary);
    };
    const assignmentQueues=new WeakMap();
    const saveAssignment=row=>{
        if(!row||row.dataset.canAssign!=='true')return;
        const previous=assignmentQueues.get(row)??Promise.resolve();
        const next=previous.catch(()=>{}).then(async()=>{
            const center=row.querySelector('[data-g12-assignment-center]'),controls=[center,row.querySelector('[data-g12-assignment-room]'),row.querySelector('[data-g12-assignment-seat]')],status=row.querySelector('[data-g12-assignment-status]');
            controls.forEach(control=>control.disabled=true);pickers.get(center)?.refresh();status.className='g12-assignment-status text-secondary';status.textContent='Saving…';
            try{
                const result=await api(`/records/${row.dataset.recordId}/exam-assignment`,{center_id:center.value||null,room:controls[1].value,seat:controls[2].value,version:Number(row.dataset.version)});
                row.dataset.version=result.version;status.className='g12-assignment-status text-success';status.textContent='Saved';await refreshAssignmentSummary();
            }catch(error){status.className='g12-assignment-status text-danger';status.textContent='Not saved';await Swal.fire({icon:'error',title:'Assign Exam Center',text:error.message});}
            finally{controls.forEach(control=>control.disabled=false);pickers.get(center)?.refresh();}
        });
        assignmentQueues.set(row,next);return next;
    };
    root.addEventListener('change',event=>{if(event.target.matches('[data-g12-assignment-center],[data-g12-assignment-room],[data-g12-assignment-seat]'))saveAssignment(event.target.closest('[data-g12-assignment-row]'));});
    const scoringQueues=new WeakMap();
    const validateGradeInput=input=>{
        input.value=input.value.trim().toUpperCase();
        const valid=input.value===''||/^[A-F]$/.test(input.value);
        input.setCustomValidity(valid?'':'Only A, B, C, D, E, or F is allowed.');input.classList.toggle('is-invalid',!valid);input.classList.toggle('is-failing-grade',input.value==='F');
        if(input.matches('[data-g12-letter-grade]')){const target=input.closest('[data-g12-scoring-row]')?.querySelector('[data-g12-result-badge]');if(target)target.innerHTML=badge(resultFromLetterGrade(valid?input.value:''));}
        return valid;
    };
    root.addEventListener('input',event=>{if(event.target.matches('[data-g12-subject-score],[data-g12-letter-grade]'))validateGradeInput(event.target);});
    const saveScoring=row=>{
        if(!row||row.dataset.canScore!=='true')return;
        const controls=[...row.querySelectorAll('[data-g12-subject-score],[data-g12-score-rank],[data-g12-letter-grade]')];
        const invalid=controls.filter(control=>control.matches('[data-g12-subject-score],[data-g12-letter-grade]')?!validateGradeInput(control):!control.checkValidity())[0];
        controls.forEach(control=>{if(!control.matches('[data-g12-subject-score],[data-g12-letter-grade]'))control.classList.toggle('is-invalid',!control.checkValidity());});
        if(invalid){
            const message=invalid.matches('[data-g12-score-rank]')?'Score / Rank must be a number with no more than three decimal places.':'Only A, B, C, D, E, or F is allowed in grade fields.';
            invalid.classList.add('is-invalid');invalid.focus();void Swal.fire({icon:'error',title:'Invalid Grade',text:message});return;
        }
        const previous=scoringQueues.get(row)??Promise.resolve();
        const next=previous.catch(()=>{}).then(async()=>{
            const status=row.querySelector('[data-g12-score-status]'),rank=row.querySelector('[data-g12-score-rank]'),letterGrade=row.querySelector('[data-g12-letter-grade]'),scores=Object.fromEntries([...row.querySelectorAll('[data-g12-subject-score]')].map(input=>[input.dataset.g12SubjectScore,input.value.trim()===''?null:input.value]));
            const submittedRank=rank.value,submittedLetterGrade=letterGrade.value;status.className='g12-score-status text-secondary';status.textContent='Saving…';
            try{
                const result=await api(`/records/${row.dataset.recordId}/scores`,{scores,score_rank:rank.value.trim()===''?null:rank.value,letter_grade:letterGrade.value.trim()===''?null:letterGrade.value,version:Number(row.dataset.version)});
                row.dataset.version=result.version;
                if(rank.value===submittedRank)rank.value=result.score_rank??'';
                if(letterGrade.value===submittedLetterGrade)letterGrade.value=result.letter_grade??'';
                for(const input of row.querySelectorAll('[data-g12-subject-score]')){const submitted=scores[input.dataset.g12SubjectScore]??'';if(input.value.trim().toUpperCase()===String(submitted??'').trim().toUpperCase())input.value=result.scores?.[input.dataset.g12SubjectScore]??'';validateGradeInput(input);}
                row.querySelector('[data-g12-result-badge]').innerHTML=badge(resultFromLetterGrade(letterGrade.value));controls.forEach(control=>control.classList.remove('is-invalid'));status.className='g12-score-status text-success';status.textContent='Saved';
                if(row.dataset.letterGrade!==letterGrade.value){row.dataset.letterGrade=letterGrade.value;await refreshScoringSummary();}
            }catch(error){
                status.className='g12-score-status text-danger';status.textContent='Not saved';controls.forEach(control=>control.classList.remove('is-invalid'));
                for(const field of Object.keys(error.fields??{})){
                    const subject=field.match(/^scores\.([^.]*)/)?.[1],control=subject?[...row.querySelectorAll('[data-g12-subject-score]')].find(input=>input.dataset.g12SubjectScore===subject):field==='letter_grade'?letterGrade:field==='score_rank'?rank:null;
                    control?.classList.add('is-invalid');
                }
                await Swal.fire({icon:'error',title:'Scoring',text:error.message});
            }
        });
        scoringQueues.set(row,next);return next;
    };
    root.addEventListener('change',event=>{if(event.target.matches('[data-g12-subject-score],[data-g12-score-rank],[data-g12-letter-grade]'))saveScoring(event.target.closest('[data-g12-scoring-row]'));});
    const photoViewerElement=get('#g12PhotoViewerModal');
    if(photoViewerElement){
        const viewer=selector=>photoViewerElement.querySelector(selector);
        const photoModal=Modal.getOrCreateInstance(photoViewerElement);
        const photoImage=viewer('[data-g12-photo-image]');
        const photoStage=viewer('[data-g12-photo-stage]');
        const photoZoom=viewer('[data-g12-photo-zoom]');
        const photoQuality=viewer('[data-g12-photo-quality]');
        const photoDownload=viewer('[data-g12-photo-download]');
        let photoJpegUrl=null;
        let photoGeneration=0;
        let photoFitWidth=0;
        let photoFitHeight=0;
        let activePhotoUrl='';
        let activePhotoDownloadUrl='';
        let activePhotoTitle='Student Photo';

        const setPhotoDownload=ready=>{
            photoDownload.classList.toggle('disabled',!ready);
            photoDownload.setAttribute('aria-disabled',String(!ready));
            photoDownload.tabIndex=ready?0:-1;
            if(!ready)photoDownload.removeAttribute('href');
        };
        const renderPhotoZoom=()=>{
            const scale=Number(photoZoom.value),width=photoFitWidth*scale,height=photoFitHeight*scale;
            if(photoFitWidth){
                photoImage.style.width=`${width}px`;
                photoViewerElement.style.setProperty('--g12-photo-modal-width',`${Math.max(360,Math.min(window.innerWidth-24,width+34))}px`);
                photoViewerElement.style.setProperty('--g12-photo-stage-height',`${Math.max(240,Math.min(window.innerHeight-230,height+32))}px`);
            }
            viewer('[data-g12-photo-percent]').textContent=`${Math.round(scale*100)}%`;
            viewer('[data-g12-photo-out]').disabled=scale<=.5;
            viewer('[data-g12-photo-in]').disabled=scale>=3;
        };
        const fitPhoto=()=>{
            if(!photoImage.naturalWidth)return;
            const availableWidth=Math.min(640,window.innerWidth-56),availableHeight=Math.min(600,window.innerHeight-270);
            const factor=Math.min(1,availableWidth/photoImage.naturalWidth,availableHeight/photoImage.naturalHeight);
            photoFitWidth=Math.max(1,photoImage.naturalWidth*factor);
            photoFitHeight=Math.max(1,photoImage.naturalHeight*factor);
            renderPhotoZoom();
        };
        const resetPhoto=()=>{photoZoom.value='1';fitPhoto();photoStage.scrollTo(0,0);};
        const preparePhoto=async()=>{
            if(!activePhotoUrl)return;
            const token=++photoGeneration,qualityLabel=photoQuality.selectedOptions[0]?.textContent??'JPG';
            setPhotoDownload(false);
            viewer('[data-g12-photo-error]').classList.add('d-none');
            viewer('[data-g12-photo-status]').textContent=`Preparing ${qualityLabel} JPG...`;
            try{
                if(activePhotoDownloadUrl){
                    photoImage.src=activePhotoUrl;
                    photoImage.hidden=false;
                    await photoImage.decode();
                    if(token!==photoGeneration)return;
                    fitPhoto();
                    const downloadUrl=new URL(activePhotoDownloadUrl,window.location.origin);
                    downloadUrl.searchParams.set('quality',String(Math.max(70,Math.min(96,Math.round(Number(photoQuality.value)*100)))));
                    photoDownload.href=downloadUrl.toString();
                    photoDownload.removeAttribute('download');
                    setPhotoDownload(true);
                    viewer('[data-g12-photo-status]').textContent=`Optimized certificate master ready. Download creates a ${qualityLabel.toLowerCase()} JPG.`;
                    return;
                }
                const blob=await studentPhotoJpeg(activePhotoUrl,Number(photoQuality.value));
                if(token!==photoGeneration)return;
                const nextUrl=URL.createObjectURL(blob);
                if(photoJpegUrl)URL.revokeObjectURL(photoJpegUrl);
                photoJpegUrl=nextUrl;
                photoImage.src=photoJpegUrl;
                photoImage.hidden=false;
                await photoImage.decode();
                if(token!==photoGeneration)return;
                fitPhoto();
                photoDownload.href=photoJpegUrl;
                photoDownload.download=`${activePhotoTitle.trim().replace(/[^\p{L}\p{N}]+/gu,'-').replace(/^-+|-+$/g,'')||'student-photo'}.jpg`;
                setPhotoDownload(true);
                viewer('[data-g12-photo-status]').textContent=`${qualityLabel} JPG ready · ${(blob.size/1024).toFixed(1)} KB. Use the controls to zoom.`;
            }catch{
                if(token!==photoGeneration)return;
                viewer('[data-g12-photo-status]').textContent='';
                viewer('[data-g12-photo-error]').textContent='The image could not be prepared as a JPG. Close this window and try again.';
                viewer('[data-g12-photo-error]').classList.remove('d-none');
            }
        };
        photoImage.addEventListener('load',fitPhoto);
        photoViewerElement.addEventListener('shown.bs.modal',fitPhoto);
        window.addEventListener('resize',fitPhoto);
        photoZoom.addEventListener('input',renderPhotoZoom);
        viewer('[data-g12-photo-reset]').addEventListener('click',resetPhoto);
        photoQuality.addEventListener('change',preparePhoto);
        for(const [selector,delta]of [['[data-g12-photo-in]',.1],['[data-g12-photo-out]',-.1]]){
            viewer(selector).addEventListener('click',()=>{photoZoom.value=String(Math.max(.5,Math.min(3,Number(photoZoom.value)+delta)));renderPhotoZoom();});
        }
        photoDownload.addEventListener('click',event=>{if(!photoJpegUrl&&!activePhotoDownloadUrl)event.preventDefault();});
        root.addEventListener('click',async event=>{
            const trigger=event.target.closest('[data-g12-photo-view]');
            if(!trigger)return;
            event.preventDefault();
            event.stopPropagation();
            activePhotoUrl=trigger.dataset.g12PhotoView;
            activePhotoDownloadUrl=trigger.dataset.g12PhotoDownloadUrl||'';
            activePhotoTitle=trigger.dataset.g12PhotoTitle||'Student Photo';
            if(photoJpegUrl)URL.revokeObjectURL(photoJpegUrl);
            photoJpegUrl=null;
            setPhotoDownload(false);
            viewer('[data-g12-photo-error]').classList.add('d-none');
            viewer('#g12PhotoViewerTitle').textContent=activePhotoTitle;
            photoImage.alt=`Photo of ${activePhotoTitle}`;
            photoImage.hidden=true;
            photoImage.removeAttribute('src');
            photoFitWidth=photoFitHeight=0;
            photoZoom.value='1';
            renderPhotoZoom();
            photoModal.show();
            await preparePhoto();
        });
        photoViewerElement.addEventListener('hidden.bs.modal',()=>{
            photoGeneration++;
            if(photoJpegUrl)URL.revokeObjectURL(photoJpegUrl);
            photoJpegUrl=null;
            activePhotoUrl='';
            activePhotoDownloadUrl='';
            photoImage.hidden=true;
            photoImage.removeAttribute('src');
            photoViewerElement.style.removeProperty('--g12-photo-modal-width');
            photoViewerElement.style.removeProperty('--g12-photo-stage-height');
            setPhotoDownload(false);
        });
    }
    let filterLoadTimer;
    const autoLoadFilters=async()=>{if(busy){filterLoadTimer=setTimeout(autoLoadFilters,100);return;}await run(()=>load());};
    const scheduleFilterLoad=delay=>{clearTimeout(filterLoadTimer);filterLoadTimer=setTimeout(autoLoadFilters,delay);};
    filterForm?.addEventListener('change',event=>{if(event.target.matches('select[name]'))scheduleFilterLoad(0);});
    filterForm?.querySelector('[name="search"]')?.addEventListener('input',()=>scheduleFilterLoad(300));
    filterForm?.addEventListener('submit',e=>{e.preventDefault();scheduleFilterLoad(0);});
    async function openEdit(id){
        editing=id?await api('/records/'+id):null;const values=editing?.data??{};if(editing){values.photo_filename=editing.photo_filename;values.student_id=editing.student_code;values.academic_year=editing.academic_year;}
        let html='';for(const [group,fields]of Object.entries(meta.fields)){
            html+=`<h4 class="mt-3">${escape(group)}</h4><div class="g12-fields mb-3">`;
            for(const [name,label]of Object.entries(fields)){
                if(name==='campus'||name==='g12_exam_center'){
                    const campus=name==='campus',key=campus?'campus_id':'center_id',rows=campus?meta.campuses.filter(c=>(editing?meta.edit_campuses:meta.create_campuses).includes(c.id)):meta.centers.filter(c=>c.active||c.id===editing?.center_id);
                    html+=`<div class="scholarship-field"><label for="edit-${key}">${escape(label)}</label><select class="form-select" name="${key}" id="edit-${key}" data-placeholder="Select ${escape(label)}" ${campus?'required':''}><option value="">Select ${escape(label)}</option>${optionList(rows,campus?'campus_name_en':'name')}</select></div>`;
                }else html+=field(name,label,values[name]??'',(['student_id','academic_year','student_name_en'].includes(name)?'required maxlength="255" ':'')+(editing&&['student_id','academic_year'].includes(name)?'readonly':''));
            }html+='</div>';
        }
        html+='<h4 class="mt-3">Expected document filenames from MoEYS</h4><div class="g12-fields">';for(const [kind,name]of Object.entries(meta.document_fields))html+=field(name,kind.replaceAll('_',' '),values[name]??'');html+='</div>';
        get('[data-g12-edit-fields]').innerHTML=html;const form=get('[data-g12-edit-form]');form.elements.campus_id.value=editing?.campus_id??'';form.elements.center_id.value=editing?.center_id??'';refreshPickers(form);
        get('#g12EditTitle').textContent=editing?'Edit Student Exam Record':'Add Student Exam Record';modal('#g12EditModal').show();
    }
    get('[data-g12-new]')?.addEventListener('click',()=>run(()=>openEdit()));
    get('[data-g12-edit-form]').addEventListener('submit',e=>{e.preventDefault();run(async()=>{
        const values=Object.fromEntries(new FormData(e.target)),campus=Number(values.campus_id),center=values.center_id?Number(values.center_id):null;delete values.campus_id;delete values.center_id;
        values.campus=meta.campuses.find(c=>c.id===campus)?.campus_name_en??'';values.g12_exam_center=meta.centers.find(c=>c.id===center)?.name??'';
        try{const res=await api('/records'+(editing?'/'+editing.id:''),{data:values,campus_id:campus,center_id:center,version:editing?.version});modal('#g12EditModal').hide();await saved(res.message);await loadMeta();await load();}catch(error){for(const key of Object.keys(error.fields??{})){const input=e.target.elements[key.replace(/^data\./,'')];input?.classList.add('is-invalid');}throw error;}
    });});
    let centerPage=1,centerSearchTimer,centerSortBy='name',centerSortDir='asc';
    const updateCenterSortHeaders=()=>root.querySelectorAll('[data-g12-center-sort]').forEach(button=>{
        const active=button.dataset.g12CenterSort===centerSortBy,header=button.closest('th'),icon=button.querySelector('[data-g12-center-sort-icon]');
        button.classList.toggle('is-active',active);header?.setAttribute('aria-sort',active?(centerSortDir==='asc'?'ascending':'descending'):'none');
        if(icon)icon.className=active?(centerSortDir==='asc'?'ti ti-arrow-up':'ti ti-arrow-down'):'ti ti-arrows-sort';button.setAttribute('aria-label',`Sort ${button.dataset.sortLabel} ${active&&centerSortDir==='asc'?'descending':'ascending'}`);
    });
    async function centers(page=1,perPage=get('#g12CentersPerPage')?.value??10){
        const query=new URLSearchParams({page,per_page:perPage,search:get('[data-g12-center-search]')?.value.trim()??'',sort_by:centerSortBy,sort_dir:centerSortDir});
        const result=await api('/centers?'+query);centerPage=result.current_page;
        get('[data-g12-centers]').innerHTML=result.data.map((c,index)=>`<tr><td class="text-center">${(result.from??1)+index}</td><td>${escape(c.name)}</td><td><button type="button" class="status-toggle ${c.active?'is-active':''} ${permissions['centers-manage']?'':'g12-center-status-readonly'}" data-g12-center-status="${c.id}" data-status="${c.active?1:0}" aria-label="${permissions['centers-manage']?`Set ${escape(c.name)} ${c.active?'inactive':'active'}`:`${escape(c.name)} is ${c.active?'active':'inactive'}`}" aria-pressed="${c.active?'true':'false'}" ${permissions['centers-manage']?'':'disabled title="Manage Exam Centers permission is required"'}><span class="status-toggle-label">${c.active?'ON':'OFF'}</span><span class="status-toggle-knob"></span></button></td><td>${permissions['centers-manage']?`<button class="btn btn-sm btn-outline-primary" data-g12-center-edit="${c.id}"><i class="ti ti-edit me-1"></i>Edit</button>`:''}</td></tr>`).join('')||'<tr><td colspan="4" class="text-center py-4">No exam centers match your search.</td></tr>';
        renderPagination(result,'g12CentersPagination','g12CentersPerPage',(nextPage,size)=>run(()=>centers(nextPage,size)));updateCenterSortHeaders();
    }
    async function toggleCenterStatus(button){
        const nextActive=button.dataset.status!=='1';
        if(!nextActive){
            const confirmation=await Swal.fire({icon:'warning',title:'Deactivate exam center?',text:'This center will no longer be available for new student assignments or import templates. Existing student records will remain linked.',showCancelButton:true,confirmButtonText:'Deactivate',cancelButtonText:'Cancel',reverseButtons:true,focusCancel:true});
            if(!confirmation.isConfirmed)return;
        }
        button.disabled=true;
        try{
            const response=await api(`/centers/${button.dataset.g12CenterStatus}/status`,{active:nextActive}),active=Boolean(response.active);
            button.dataset.status=active?'1':'0';button.classList.toggle('is-active',active);button.querySelector('.status-toggle-label').textContent=active?'ON':'OFF';button.setAttribute('aria-pressed',String(active));button.setAttribute('aria-label',`Set exam center ${active?'inactive':'active'}`);
            await loadMeta();
        }finally{button.disabled=false;}
    }
    const centerForm=get('[data-g12-center-form]');
    const syncCenterLabels=()=>centerForm.querySelectorAll('.premium-form-field').forEach(wrapper=>wrapper.classList.toggle('has-value',Boolean(wrapper.querySelector('input,select')?.value.trim())));
    for(const name of ['input','change'])centerForm.addEventListener(name,syncCenterLabels);
    const openCenter=id=>{
        centerEditing=meta.centers.find(c=>c.id===Number(id));centerForm.reset();
        centerForm.elements.name.value=centerEditing?.name??'';
        get('#g12CenterCode').value=centerEditing?.source_id||'Assigned automatically';
        centerForm.elements.active.value=centerEditing?.active===false?'0':'1';
        get('#g12CenterTitle').textContent=centerEditing?'Edit Exam Center':'Add Exam Center';
        get('#g12CenterCodeHint').textContent=centerEditing?.source_id?'The center ID is kept when you edit this record.':'The system assigns an ID when the center is saved.';
        syncCenterLabels();modal('#g12CenterModal').show();
    };
    root.querySelectorAll('[data-g12-center-sort]').forEach(button=>button.addEventListener('click',()=>{
        const selected=button.dataset.g12CenterSort;if(centerSortBy===selected)centerSortDir=centerSortDir==='asc'?'desc':'asc';else{centerSortBy=selected;centerSortDir='asc';}
        updateCenterSortHeaders();run(()=>centers(1));
    }));
    get('[data-g12-center-new]')?.addEventListener('click',()=>openCenter());get('[data-g12-center-search]')?.addEventListener('input',()=>{clearTimeout(centerSearchTimer);centerSearchTimer=setTimeout(()=>run(()=>centers(1)),250);});
    get('[data-g12-center-form]').addEventListener('submit',e=>{e.preventDefault();run(async()=>{const data=Object.fromEntries(new FormData(e.target));data.active=data.active==='1';const res=await api('/centers'+(centerEditing?'/'+centerEditing.id:''),data);modal('#g12CenterModal').hide();await saved(res.message);await loadMeta();await centers(centerPage);});});
    async function openView(id){
        detail=await api('/records/'+id);
        const gradeLabel=[detail.academic_year,studentClass(detail)].filter(Boolean).join('-')||'—';
        const letterGrade=String(detail.overall_grade??'').trim().toUpperCase();
        const failedGrade=letterGrade.charAt(0)==='F';
        let html=`<section class="g12-detail-identity ${failedGrade?'has-fail-stamp':''} mb-4">
            <div class="g12-detail-photo-shell">${detail.photo_url?`<img class="g12-detail-photo" src="${escape(detail.photo_url)}" alt="Photo of ${escape(detail.name_en||detail.name_kh||'student')}">`:'<div class="g12-detail-photo-placeholder"><i class="ti ti-user" aria-hidden="true"></i><span>No photo</span></div>'}</div>
            <div class="g12-detail-student">
                <div class="g12-detail-name-kh school-profile-khmer">${escape(detail.name_kh||'—')}</div>
                <h2 class="g12-detail-name-en">${escape(detail.name_en||'—')}</h2>
                <div class="g12-detail-student-line"><span>Date of Birth:</span><strong class="school-profile-khmer">${escape(studentDob(detail.dob)||'—')}</strong></div>
                <div class="g12-detail-student-line"><span>Grade:</span><strong>${escape(gradeLabel)}</strong></div>
            </div>
            ${failedGrade?'<div class="g12-detail-fail-stamp" role="img" aria-label="Letter grade F: Failed">F</div>':''}
        </section>`;
        const detailItem=(label,value,valueClass='',badgeClass='',extraBadgeValue='')=>{const displayValue=value===null||value===undefined||value===''?'—':value,hasExtra=extraBadgeValue!==null&&extraBadgeValue!==undefined&&String(extraBadgeValue).trim()!=='',badge=badgeClass?`<span class="g12-view-badge ${escape(badgeClass)}">${escape(displayValue)}</span>`:escape(displayValue),extra=hasExtra?`<span class="g12-view-badge is-score">${escape(extraBadgeValue)}</span>`:'';return `<div class="g12-view-field"><dt class="school-profile-khmer">${escape(label)}</dt><dd class="${escape(valueClass)}" title="${escape(displayValue)}${hasExtra?` · ${escape(extraBadgeValue)}`:''}">${badge}${extra}</dd></div>`;};
        const resultKey=String(detail.result_status??'').trim().toLowerCase();
        const resultBadge=resultKey==='passed'?'is-success':resultKey==='failed'||resultKey==='fail'?'is-danger':'is-neutral';
        const gradeBadge={A:'is-success',B:'is-purple',C:'is-blue',D:'is-amber',E:'is-orange',F:'is-danger'}[letterGrade.charAt(0)]??'is-neutral';
        const rawScoreRank=detail.data?.g12_score_rank;
        const scoreRank=rawScoreRank===null||rawScoreRank===undefined||String(rawScoreRank).trim()===''?'':String(rawScoreRank).trim().replace(/-?\d+(?:\.\d+)?/g,value=>value.includes('.')?Number(value).toFixed(3):value);
        html+=`<section class="g12-view-information mb-4" aria-label="Student and national exam information">
            <div class="g12-view-grid g12-view-parent-grid">
                ${detailItem('ឈ្មោះឪពុក',detail.father_name,'school-profile-khmer')}
                ${detailItem('មុខរបរ',detail.father_occupation,'school-profile-khmer')}
                ${detailItem('ឈ្មោះម្តាយ',detail.mother_name,'school-profile-khmer')}
                ${detailItem('មុខរបរ',detail.mother_occupation,'school-profile-khmer')}
            </div>
            <h3 class="g12-view-section-title school-profile-khmer">ព័ត៌មានប្រឡងថ្នាក់ជាតិទី៩</h3>
            <div class="g12-view-grid">
                ${detailItem('មណ្ឌលប្រឡង',detail.g9_exam_center)}
                ${detailItem('សម័យប្រឡង',examDate(detail.g9_exam_date),'school-profile-khmer')}
                ${detailItem('លេខបន្ទប់',detail.g9_exam_room)}
                ${detailItem('លេខតុ',detail.g9_exam_seat)}
            </div>
            <h3 class="g12-view-section-title school-profile-khmer">ព័ត៌មានប្រឡងថ្នាក់ជាតិទី១២</h3>
            <div class="g12-view-grid">
                ${detailItem('ភាសាប្រឡង',detail.language_exam)}
                ${detailItem('ថ្នាក់ជម្រើស',detail.class_selected,'school-profile-khmer')}
                ${detailItem('មណ្ឌលប្រឡង',detail.center,'school-profile-khmer')}
                ${detailItem('សម័យប្រឡង',detail.g12_exam_date,'school-profile-khmer')}
                ${detailItem('លេខបន្ទប់',detail.room)}
                ${detailItem('លេខតុ',detail.seat)}
                ${detailItem('លទ្ធផលប្រឡង',statusLabels[detail.result_status]??detail.result_status,'',resultBadge)}
                ${detailItem('និទ្ទេស',detail.overall_grade,'',gradeBadge,scoreRank)}
            </div>
        </section>`;
        get('[data-g12-detail]').innerHTML=html;modal('#g12ViewModal').show();
    }
    const certificateForm=get('[data-g12-certificate-form]');
    const setCertificateFileLabel=input=>{
        const label=input?.closest('[data-g12-certificate-file-label]');
        if(!label)return;
        label.classList.toggle('has-file',Boolean(input.files?.length));
        const title=label.querySelector('strong');
        if(input.files?.[0])title.textContent=input.files[0].name;
    };
    const syncCertificateStatus=()=>{
        if(!certificateForm)return;
        const collected=certificateForm.elements.status.value==='collected';
        certificateForm.elements.collected_date.required=collected;
        certificateForm.elements.recipient.required=collected;
        if(!collected){certificateForm.elements.collected_date.value='';certificateForm.elements.recipient.value='';}
    };
    async function openCertificate(recordId,type){
        if(!certificateForm)return;
        const record=await api('/records/'+recordId),certificate=record.certificates?.find(item=>item.type===type)??{status:'awaiting',version:1};
        const source=record.documents?.[`${type}_certificate`],receipt=record.documents?.[`${type}_certificate_received`],label=type==='soft'?'Provisional Certificate':'Diploma';
        certificateForm.reset();
        certificateForm.elements.record_id.value=record.id;
        certificateForm.elements.certificate_type.value=type;
        certificateForm.elements.version.value=certificate.version??1;
        for(const name of ['status','number','available_date','collected_date','recipient'])certificateForm.elements[name].value=certificate[name]??'';
        get('[data-g12-certificate-title]').textContent=label;
        get('[data-g12-certificate-student]').textContent=[record.name_kh,record.name_en,record.student_code].filter(Boolean).join(' · ');
        get('[data-g12-certificate-current="source"]').innerHTML=certificateDocument(source,'Current MoEYS Copy');
        get('[data-g12-certificate-current="receipt"]').innerHTML=certificateDocument(receipt,'Current Signed Receipt');
        const canUpload=Boolean(record.can_upload_documents),isCorrection=certificate.status==='collected',canManage=Boolean(record.can_manage_collection)&&(!isCorrection||Boolean(record.can_correct_collection));
        certificateForm.elements.source_file.disabled=!canUpload;
        certificateForm.elements.receipt_file.disabled=!canUpload;
        for(const name of ['status','number','available_date','collected_date','recipient'])certificateForm.elements[name].disabled=!canManage;
        const reasonField=get('[data-g12-certificate-reason-field]');reasonField.hidden=!isCorrection||!canManage;certificateForm.elements.reason.disabled=!isCorrection||!canManage;
        for(const labelElement of certificateForm.querySelectorAll('[data-g12-certificate-file-label]')){
            labelElement.hidden=!canUpload;labelElement.classList.remove('has-file');
            labelElement.querySelector('strong').textContent=labelElement.dataset.g12CertificateFileLabel==='source'?'Choose certificate image or PDF':'Choose signed copy image or PDF';
        }
        get('[data-g12-certificate-save]').hidden=!canUpload&&!canManage;
        syncCertificateStatus();
        modal('#g12CertificateModal').show();
    }
    certificateForm?.addEventListener('change',event=>{
        if(event.target.matches('input[type="file"]'))setCertificateFileLabel(event.target);
        if(event.target.name==='status')syncCertificateStatus();
    });
    certificateForm?.addEventListener('submit',event=>{event.preventDefault();run(async()=>{
        const form=event.currentTarget,recordId=form.elements.record_id.value,type=form.elements.certificate_type.value,source=form.elements.source_file.files[0],receipt=form.elements.receipt_file.files[0];
        if(source){const upload=new FormData();upload.append('kind',`${type}_certificate`);upload.append('file',source);await api(`/records/${recordId}/files`,upload);}
        if(!form.elements.status.disabled){
            const tracking=new FormData();for(const name of ['status','number','available_date','collected_date','recipient','reason','version'])tracking.append(name,form.elements[name].value);if(receipt)tracking.append('file',receipt);await api(`/records/${recordId}/certificates/${type}`,tracking);
        }else if(receipt){const upload=new FormData();upload.append('kind',`${type}_certificate_received`);upload.append('file',receipt);await api(`/records/${recordId}/files`,upload);}
        modal('#g12CertificateModal').hide();await saved('Certificate documents and tracking details were saved.');await load();
    });});
    root.addEventListener('click',e=>{const view=e.target.closest('[data-g12-view]'),edit=e.target.closest('[data-g12-edit]'),certificate=e.target.closest('[data-g12-certificate-manage]'),center=e.target.closest('[data-g12-center-edit]'),centerStatus=e.target.closest('[data-g12-center-status]'),report=e.target.closest('[data-g12-export]');if(view)run(()=>openView(view.dataset.g12View));if(edit)run(()=>openEdit(edit.dataset.g12Edit));if(certificate)run(()=>openCertificate(certificate.dataset.g12CertificateManage,certificate.dataset.certificateType));if(center)openCenter(center.dataset.g12CenterEdit);if(centerStatus&&!centerStatus.disabled)run(()=>toggleCenterStatus(centerStatus));if(report){
        const query=filters();
        query.set('format',report.dataset.g12Export);
        if(tab==='results'){
            query.set('tab','results');
            query.set('report_type',report.dataset.g12ReportType);
            const reportDate=get('[data-g12-report-date]')?.value;
            if(reportDate)query.set('report_date',reportDate);
            const reportLocation=get('[data-g12-report-location]')?.value.trim();
            if(reportLocation)query.set('report_location',reportLocation);
        }
        window.open(base+'/report?'+query,'_blank','noopener');
    }});
    root.querySelectorAll('[data-g12-drop]').forEach(zone=>{
        for(const type of ['dragenter','dragover'])zone.addEventListener(type,e=>{e.preventDefault();zone.classList.add('dragover');});
        for(const type of ['dragleave','drop'])zone.addEventListener(type,e=>{e.preventDefault();zone.classList.remove('dragover');});
        zone.addEventListener('drop',e=>{const input=zone.querySelector('input');if(input.multiple)input.files=e.dataTransfer.files;else{const d=new DataTransfer();if(e.dataTransfer.files[0])d.items.add(e.dataTransfer.files[0]);input.files=d.files;}input.dispatchEvent(new Event('change',{bubbles:true}));});
    });
    const excelForm=get('[data-g12-excel-form]'),excelZone=get('[data-g12-excel-drop]');
    if(excelForm&&excelZone){
        const input=excelForm.querySelector('[name=file]'),list=get('[data-g12-excel-files]'),errorBox=get('[data-g12-excel-error]'),previewButton=get('[data-g12-excel-preview]');
        let selectedFile=null;
        const clearError=()=>{errorBox.textContent='';errorBox.hidden=true;excelZone.classList.remove('is-invalid');excelZone.removeAttribute('aria-invalid');};
        const showError=message=>{errorBox.textContent=message;errorBox.hidden=false;excelZone.classList.add('is-invalid');excelZone.setAttribute('aria-invalid','true');};
        const clearPreview=()=>{importBatch=null;importPreview=null;get('[data-g12-import-preview]').hidden=true;};
        const render=()=>{
            previewButton.disabled=!selectedFile;
            if(!selectedFile){list.innerHTML='';return;}
            const size=selectedFile.size<1024*1024?`${Math.max(1,Math.round(selectedFile.size/1024))} KB`:`${(selectedFile.size/(1024*1024)).toFixed(2)} MB`;
            list.innerHTML=`<div class="g12-excel-file"><span class="document-file-icon"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i></span><div class="min-w-0"><div class="document-file-name">${escape(selectedFile.name)}</div><div class="document-file-meta">${size} · Ready to upload</div></div><button type="button" class="document-file-remove" data-g12-excel-remove aria-label="Remove ${escape(selectedFile.name)}"><i class="ti ti-x" aria-hidden="true"></i></button></div>`;
        };
        const chooseFiles=files=>{
            if(busy)return;
            const candidates=Array.from(files||[]);if(!candidates.length)return;
            clearError();clearPreview();selectedFile=null;input.value='';
            const file=candidates[0];
            if(candidates.length!==1)showError('Choose one Excel workbook at a time.');
            else if(!/\.xlsx$/i.test(file.name))showError('Choose an Excel workbook in .xlsx format.');
            else if(!file.size)showError('This Excel file is empty. Choose a workbook containing your data.');
            else if(file.size>20*1024*1024)showError('The Excel file exceeds 20 MB. Choose a smaller workbook.');
            else{
                const transfer=new DataTransfer();transfer.items.add(file);input.files=transfer.files;selectedFile=file;
            }
            render();
        };
        excelZone.addEventListener('click',event=>{if(event.target!==input&&!busy){excelZone.focus({preventScroll:true});input.click();}});
        excelZone.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();if(!busy)input.click();}});
        for(const name of ['dragenter','dragover'])excelZone.addEventListener(name,event=>{event.preventDefault();if(!busy){excelZone.classList.add('is-dragging');if(event.dataTransfer)event.dataTransfer.dropEffect='copy';}});
        excelZone.addEventListener('dragleave',event=>{if(!excelZone.contains(event.relatedTarget))excelZone.classList.remove('is-dragging');});
        excelZone.addEventListener('drop',event=>{event.preventDefault();excelZone.classList.remove('is-dragging');chooseFiles(event.dataTransfer?.files);});
        document.addEventListener('paste',event=>{
            if(event.defaultPrevented||busy||!excelZone.getClientRects().length||document.querySelector('.modal.show,.swal2-container')||event.target?.closest?.('input,textarea,select,[contenteditable]:not([contenteditable="false"])'))return;
            const direct=Array.from(event.clipboardData?.files||[]);
            const files=direct.length?direct:Array.from(event.clipboardData?.items||[]).filter(item=>item.kind==='file').map(item=>item.getAsFile()).filter(Boolean);
            if(!files.length)return;event.preventDefault();chooseFiles(files);
        });
        input.addEventListener('change',()=>chooseFiles(input.files));
        input.addEventListener('invalid',event=>{event.preventDefault();showError('Choose, drop or paste an Excel workbook before previewing.');excelZone.focus();});
        list.addEventListener('click',event=>{if(busy||!event.target.closest('[data-g12-excel-remove]'))return;selectedFile=null;input.value='';clearError();clearPreview();render();excelZone.focus();});
        excelForm.addEventListener('reset',()=>{selectedFile=null;clearError();clearPreview();render();});
    }
    const maps=()=>{const result={campuses:{},centers:{}};get('[data-g12-mappings]')?.querySelectorAll('select').forEach(s=>{if(s.value)result[s.dataset.mapType][s.dataset.source]=s.value;});return result;};
    function importTable(preview,keepMappings=false){
        importPreview=preview;get('[data-g12-import-preview]').hidden=false;get('[data-g12-import-summary]').textContent=`${preview.total} records: ${preview.new} new, ${preview.updates} updates, ${preview.errors} with issues`;
        get('[data-g12-import-rows]').innerHTML=preview.rows.map(r=>`<tr><td>${r.row}</td><td>${escape(r.name)}<div>${escape(r.student_id)}</div></td><td>${escape(r.year)}</td><td>${escape(r.campus)}</td><td>${escape(r.center)}</td><td>${r.action}</td><td class="text-danger">${escape(r.issues.join(', '))}</td></tr>`).join('');
        if(!keepMappings){get('[data-g12-mappings]').innerHTML=preview.missing_campuses.map(name=>`<div><label class="form-label">Map campus: ${escape(name||'(blank)')}</label><select class="form-select" data-map-type="campuses" data-source="${escape(name)}"><option value="">Select campus</option>${optionList(meta.campuses,'campus_name_en')}</select></div>`).join('')+preview.missing_centers.map(name=>`<div><label class="form-label">Map center: ${escape(name)}</label><select class="form-select" data-map-type="centers" data-source="${escape(name)}"><option value="">Select center</option><option value="none">No center — preserve source text for review</option>${permissions['centers-manage']?'<option value="new">Create this exam center</option>':''}${optionList(meta.centers,'name')}${preview.settings_centers.map(c=>`<option value="@${escape(c.exam_center)}">${escape(c.exam_center)} (Sheet 2)</option>`).join('')}</select></div>`).join('');}
        get('[data-g12-confirm]').disabled=preview.errors>0;
    }
    get('[data-g12-excel-form]')?.addEventListener('submit',e=>{e.preventDefault();run(async()=>{const result=await api('/imports/preview',new FormData(e.target));importBatch=result.id;importTable(result.preview);});});
    get('[data-g12-reinspect]')?.addEventListener('click',()=>run(async()=>{const res=await api(`/imports/${importBatch}/inspect`,{maps:maps()});importTable(res.preview,true);}));
    get('[data-g12-confirm]')?.addEventListener('click',()=>run(async()=>{
        const choice=await Swal.fire({icon:'question',title:'Import MoEYS records?',text:`Import ${importPreview.new} new records and update ${importPreview.updates} existing records. Documents and staff-recorded collections are retained.`,showCancelButton:true,confirmButtonText:'Confirm Import'});if(!choice.isConfirmed)return;
        const versions=Object.fromEntries(importPreview.rows.map(r=>[r.row,r.version]));const res=await api(`/imports/${importBatch}/confirm`,{confirmed:true,maps:maps(),versions});await saved(`${res.message} ${res.summary.new} new, ${res.summary.updates} updated.`);get('[data-g12-import-preview]').hidden=true;await loadMeta();await history();
    }));
    const history=async()=>{if(!get('[data-g12-history]'))return;const rows=await api('/imports');get('[data-g12-history]').innerHTML=rows.map(b=>`<tr><td>${escape(new Date(b.created_at).toLocaleString())}</td><td>${escape(b.filename)}</td><td>${escape(b.kind)}</td><td>${escape(b.status)}</td><td>${escape(b.summary?JSON.stringify(b.summary):'Preview only')}</td></tr>`).join('')||'<tr><td colspan="5">No imports yet.</td></tr>';};
    const studentLabel=r=>`${r.student_code} — ${r.name_en}`;
    const photoPanel=get('[data-g12-photo-preview]'),photoRows=get('[data-g12-photo-rows]'),photoConfirm=get('[data-g12-photo-confirm]');
    let photoPreviewVersion=0;
    const pendingPhotoRows=()=>[...(photoRows?.querySelectorAll('tr[data-photo-index]')??[])].filter(row=>!row.querySelector('[data-photo-selected]').disabled);
    const selectedPhotoRows=()=>pendingPhotoRows().filter(row=>row.querySelector('[data-photo-selected]').checked);
    const updatePhotoSelection=()=>{
        if(!photoConfirm)return;
        const pending=pendingPhotoRows(),count=selectedPhotoRows().length,all=get('[data-g12-photo-select-all]');
        photoConfirm.disabled=!photoBatch||!count||photoYear!==get('#photoYear').value;
        photoConfirm.textContent=count?`Upload Selected Photos (${count})`:'Upload Selected Photos';
        all.disabled=!pending.length;all.checked=!!pending.length&&count===pending.length;all.indeterminate=count>0&&count<pending.length;
        const replaceAll=get('[data-g12-photo-replace-all]'),replaceable=pending.map(row=>row.querySelector('[data-photo-replace]')).filter(input=>!input.disabled),replacements=replaceable.filter(input=>input.checked).length;
        replaceAll.disabled=!permissions['photos-replace']||!replaceable.length;
        replaceAll.checked=!!replaceable.length&&replacements===replaceable.length;
        replaceAll.indeterminate=replacements>0&&replacements<replaceable.length;
    };
    const resetPhotoPreview=()=>{
        if(!photoPanel)return;
        photoPreviewVersion++;
        photoBatch=null;photoEntries=[];photoYear=null;photoPanel.hidden=true;photoPanel.classList.add('d-none');photoRows.innerHTML='';
        get('[data-g12-photo-bar]').value=0;get('[data-g12-photo-progress]').textContent='';
        get('[data-g12-photo-help]').textContent='Click Preview Photo Matches to load these photos before selecting students and uploading.';
        updatePhotoSelection();
    };
    const photoUploadForm=get('[data-g12-photos-form]');
    if(photoUploadForm)photoUpload=setupG12PhotoUpload(photoUploadForm,{isBusy:()=>busy,onChange:resetPhotoPreview});
    get('#photoYear')?.addEventListener('input',resetPhotoPreview);
    get('#photoYear')?.addEventListener('change',resetPhotoPreview);
    get('#photoYear')?.addEventListener('invalid',event=>{
        event.preventDefault();get('#g12PhotoYearError').hidden=false;
        const button=pickers.get(event.target)?.button;button?.classList.add('is-invalid');button?.setAttribute('aria-invalid','true');button?.focus();
    });
    get('#photoYear')?.addEventListener('change',event=>{
        get('#g12PhotoYearError').hidden=true;
        const button=pickers.get(event.target)?.button;button?.classList.remove('is-invalid');button?.removeAttribute('aria-invalid');
    });
    photoRows?.addEventListener('change',updatePhotoSelection);
    get('[data-g12-photo-select-all]')?.addEventListener('change',event=>{for(const row of pendingPhotoRows())row.querySelector('[data-photo-selected]').checked=event.target.checked;updatePhotoSelection();});
    get('[data-g12-photo-replace-all]')?.addEventListener('change',event=>{
        if(busy||!permissions['photos-replace']){updatePhotoSelection();return;}
        for(const row of pendingPhotoRows()){const input=row.querySelector('[data-photo-replace]');if(!input.disabled)input.checked=event.target.checked;}
        updatePhotoSelection();
    });
    get('[data-g12-photos-form]')?.addEventListener('submit',e=>{e.preventDefault();run(async()=>{
        resetPhotoPreview();
        if(!meta.years.includes(get('#photoYear').value))throw new Error('Select an academic year from your student exam records.');
        const files=photoUpload.files();
        if(!files.length)throw new Error('Choose photos or a ZIP before previewing.');
        if(files.length>100)throw new Error('Choose up to 100 files per preview, or put the photos in ZIP files no larger than 200 MB each.');
        for(const file of files){
            const zip=/\.zip$/i.test(file.name),limit=(zip?200:20)*1024*1024;
            if(!/\.(zip|jpe?g|png|webp)$/i.test(file.name))throw new Error(`${file.name}: choose JPG, PNG or WebP photos, or a ZIP containing those photos.`);
            if(file.size>limit)throw new Error(zip?`${file.name} is ${(file.size/(1024*1024)).toFixed(1)} MB. The limit is 200 MB per ZIP. Split the archive into smaller ZIPs and import them one at a time. Each ZIP must also be no larger than 500 MB after extraction.`:`${file.name} exceeds the 20 MB limit per photo. Choose a smaller image.`);
        }
        const body=new FormData(e.target);body.delete('files[]');files.forEach(file=>body.append('files[]',file));
        const revision=photoPreviewVersion,res=await api('/photos/preview',body);
        if(revision!==photoPreviewVersion)return;
        if(!res.id||!Array.isArray(res.entries)||!res.entries.length)throw new Error('No photos were returned for preview. Choose JPG, PNG or WebP photos, or a ZIP containing those photos, and preview again.');
        const students=meta.students.filter(r=>r.academic_year===res.year);let datalist=get('#g12PhotoStudents');if(!datalist){datalist=document.createElement('datalist');datalist.id='g12PhotoStudents';root.append(datalist);}datalist.innerHTML=students.map(r=>`<option value="${escape(studentLabel(r))}"></option>`).join('');
        get('[data-g12-photo-rows]').innerHTML=res.entries.map(row=>{const student=students.find(r=>r.id===row.record_id);return `<tr data-photo-index="${row.index}"><td><input type="checkbox" class="form-check-input" data-photo-selected ${row.status==='matched'?'checked':''} aria-label="Select ${escape(row.name)}"></td><td>${escape(row.name)}</td><td>${badge(row.status)}</td><td><input class="form-control" data-photo-student list="g12PhotoStudents" value="${escape(student?studentLabel(student):'')}" placeholder="Search Student ID / name"></td><td><input type="checkbox" class="form-check-input" data-photo-replace ${permissions['photos-replace']?'':'disabled'} aria-label="Replace existing photo"></td><td data-photo-status></td></tr>`;}).join('');
        photoBatch=res.id;photoEntries=res.entries;photoYear=res.year;
        photoPanel.hidden=false;photoPanel.classList.remove('d-none');updatePhotoSelection();
        const matched=res.entries.filter(r=>r.status==='matched').length;
        get('[data-g12-photo-progress]').textContent=`${res.entries.length} photos found · ${matched} matched and selected · ${res.entries.length-matched} need review.`;
        get('[data-g12-photo-help]').textContent=students.length?'Matched photos are selected automatically. For unmatched photos, choose a student and tick Select. Existing photos also require Replace permission and the Replace checkbox.':'No accessible student exam records were found for this academic year. Import the students or choose the correct year, then preview the photos again.';
    });});
    get('[data-g12-photo-confirm]')?.addEventListener('click',()=>run(async()=>{
        if(!photoBatch||!photoEntries.length||photoYear!==get('#photoYear').value)throw new Error('Click Preview Photo Matches before uploading.');
        const selected=selectedPhotoRows();if(!selected.length){updatePhotoSelection();return;}
        const confirmation=await Swal.fire({icon:'question',title:'Upload selected photos?',text:`Upload ${selected.length} photos to the selected students. Any checked replacements retain previous versions.`,showCancelButton:true,confirmButtonText:'Upload Photos'});if(!confirmation.isConfirmed)return;
        const students=meta.students.filter(r=>r.academic_year===photoYear);let uploaded=0,failed=0;const bar=get('[data-g12-photo-bar]');bar.max=selected.length;bar.value=0;
        for(const row of selected){const status=row.querySelector('[data-photo-status]');status.textContent='Uploading…';
            try{const name=row.querySelector('[data-photo-student]').value,student=students.find(s=>studentLabel(s)===name);if(!student)throw new Error('Select an exact Student ID / name from the list.');
                await api(`/photos/${photoBatch}/${row.dataset.photoIndex}`,{record_id:student.id,replace:row.querySelector('[data-photo-replace]').checked});status.textContent='Uploaded';status.className='text-success';row.querySelector('[data-photo-selected]').disabled=true;uploaded++;
            }catch(error){status.textContent=error.message;status.className='text-danger';failed++;}
            bar.value++;get('[data-g12-photo-progress]').textContent=`${bar.value} / ${selected.length} processed · ${uploaded} uploaded · ${failed} need attention`;
        }
        updatePhotoSelection();
        await Swal.fire({icon:failed?'warning':'success',title:'Photo Batch Complete',text:`${uploaded} uploaded. ${failed} need attention; correct those rows and retry.`});
    }));
    let scoreCsvBatch=null,ocrBatch=null,ocrRows=[];
    const ocrUsageText=ocr=>ocr?`<strong>${ocr.enabled?'Image scanning is enabled':'Image scanning is off'}</strong><span>${Number(ocr.used).toLocaleString()} / ${Number(ocr.monthly_limit).toLocaleString()} OCR images reserved this month</span><span>${Number(ocr.remaining).toLocaleString()} remaining</span>`:'Image scanning status is unavailable.';
    function prepareScoringTools(){
        if(!meta?.ocr)return;
        const usage=get('[data-g12-ocr-usage]');if(usage)usage.innerHTML=ocrUsageText(meta.ocr);
        const button=get('[data-g12-score-ocr-open]');if(button){button.disabled=!meta.ocr.enabled;button.title=meta.ocr.enabled?'Upload MoEYS result images':'Image scanning is turned off in settings';}
        const form=get('[data-g12-score-ocr-form]');if(form){
            options(form.elements.academic_year,meta.years.map(v=>({id:v,label:v})),'label');options(form.elements.center_id,meta.centers.filter(v=>v.active),'name');options(form.elements.language_exam,meta.exam_languages.map(v=>({id:v,label:v})),'label');options(form.elements.class_selected,meta.selected_classes.map(v=>({id:v,label:v})),'label');
            const current=new FormData(filterForm);for(const name of ['academic_year','center_id','language_exam','class_selected'])if(current.get(name))form.elements[name].value=current.get(name);
        }
    }
    get('[data-g12-score-csv-export]')?.addEventListener('click',()=>{
        const query=filters();if(!query.get('academic_year')){Swal.fire({icon:'info',title:'Select Academic Year',text:'Select an academic year before exporting the scoring list.'});return;}window.location.assign(base+'/scoring/csv/export?'+query);
    });
    get('[data-g12-score-csv-import]')?.addEventListener('click',()=>{scoreCsvBatch=null;get('[data-g12-score-csv-form]').reset();get('[data-g12-score-csv-preview]').hidden=true;get('[data-g12-score-csv-confirm]').disabled=true;modal('#g12ScoreCsvModal').show();});
    get('[data-g12-score-csv-form]')?.addEventListener('submit',event=>{event.preventDefault();run(async()=>{
        const result=await api('/scoring/csv/preview',new FormData(event.target));scoreCsvBatch=result.id;const preview=result.preview,panel=get('[data-g12-score-csv-preview]'),summary=get('[data-g12-score-csv-summary]');panel.hidden=false;summary.className=`alert mt-3 ${preview.errors?'alert-danger':'alert-success'}`;summary.textContent=`${preview.total} students checked · ${preview.valid} ready · ${preview.errors} with issues`;
        get('[data-g12-score-csv-rows]').innerHTML=preview.rows.map(row=>`<tr><td>${row.line}</td><td>${escape(row.name)}<div class="text-secondary">${escape(row.student_id)}</div></td><td>${escape(row.score_rank||'—')}</td><td>${escape(row.letter_grade||'—')}</td><td class="${row.issues.length?'text-danger':'text-success'}">${escape(row.issues.join(', ')||'Ready')}</td></tr>`).join('');get('[data-g12-score-csv-confirm]').disabled=preview.errors>0;
    });});
    get('[data-g12-score-csv-confirm]')?.addEventListener('click',()=>run(async()=>{
        if(!scoreCsvBatch)throw new Error('Validate a CSV file first.');const confirmation=await Swal.fire({icon:'question',title:'Import CSV scores?',text:'This will update every valid student shown in the preview.',showCancelButton:true,confirmButtonText:'Import Scores'});if(!confirmation.isConfirmed)return;
        const result=await api(`/scoring/csv/${scoreCsvBatch}/confirm`,{confirmed:true});modal('#g12ScoreCsvModal').hide();await saved(`${result.summary.updated} students updated from CSV.`);await load();
    }));
    get('[data-g12-score-ocr-open]')?.addEventListener('click',()=>{if(!meta?.ocr?.enabled)return;ocrBatch=null;ocrRows=[];const form=get('[data-g12-score-ocr-form]');form.reset();prepareScoringTools();get('[data-g12-ocr-progress]').hidden=true;get('[data-g12-ocr-preview]').hidden=true;get('[data-g12-ocr-confirm]')&&(get('[data-g12-ocr-confirm]').disabled=true);modal('#g12ScoreOcrModal').show();});
    const ocrStudentOptions=selected=>`<option value="">Select student</option>${meta.students.map(student=>`<option value="${student.id}" ${String(student.id)===String(selected)?'selected':''}>${escape([student.student_code,student.name_kh,student.name_en].filter(Boolean).join(' · '))}</option>`).join('')}`;
    const renderOcrPreview=result=>{
        ocrBatch=result.id;ocrRows=result.rows||[];const progress=get('[data-g12-ocr-progress]'),bar=get('[data-g12-ocr-bar]');progress.hidden=false;bar.max=result.total_images||1;bar.value=result.processed_images;get('[data-g12-ocr-progress-text]').textContent=`${result.processed_images} / ${result.total_images} images processed`;get('[data-g12-ocr-failures]').textContent=result.failed_images?`${result.failed_images} failed`:'';
        if(result.pending_images)return;const panel=get('[data-g12-ocr-preview]');panel.hidden=false;get('[data-g12-ocr-rows]').innerHTML=ocrRows.map((row,index)=>`<tr data-g12-ocr-row="${index}" data-version="${row.version??''}"><td>${escape(row.seat??'—')}</td><td><select class="form-select form-select-sm" data-g12-ocr-student>${ocrStudentOptions(row.record_id)}</select><div class="small text-secondary mt-1">${escape(row.image_line||'')}</div></td><td><div class="g12-ocr-grades">${Object.entries(row.scores||{}).map(([subject,value])=>`<label><span>${escape(subject)}</span><input class="form-control form-control-sm ${String(value).toUpperCase()==='F'?'text-danger':''}" maxlength="1" pattern="[A-Fa-f]" data-g12-ocr-grade="${escape(subject)}" value="${escape(value)}"></label>`).join('')}</div></td><td><input type="number" class="form-control form-control-sm" min="0" max="999.999" step="0.001" data-g12-ocr-rank value="${escape(row.score_rank||'')}"></td><td><input class="form-control form-control-sm ${String(row.letter_grade).toUpperCase()==='F'?'text-danger':''}" maxlength="1" pattern="[A-Fa-f]" data-g12-ocr-letter value="${escape(row.letter_grade||'')}"></td><td>${badge(row.match_status==='matched'?'passed':'pending')}<div class="small text-danger">${escape((row.issues||[]).join(', '))}</div></td></tr>`).join('')||'<tr><td colspan="6" class="text-center py-4">No candidate rows were recognized. Check failed images or try clearer images.</td></tr>';get('[data-g12-ocr-confirm]')&&(get('[data-g12-ocr-confirm]').disabled=!ocrRows.length);
        if(result.usage)meta.ocr=result.usage;prepareScoringTools();
    };
    get('[data-g12-score-ocr-form]')?.addEventListener('submit',event=>{event.preventDefault();run(async()=>{
        if(!meta?.ocr?.enabled)throw new Error('Image scanning is turned off.');const formData=new FormData(event.target);const result=await api('/scoring/ocr/upload',formData);renderOcrPreview(result);
        let current=result;while(current.pending_images){current=await api(`/scoring/ocr/${current.id}/process`,{});renderOcrPreview(current);}if(current.failed_images)await Swal.fire({icon:'warning',title:'Scanning Completed with Errors',text:`${current.failed_images} image(s) could not be scanned. Review the remaining rows before confirming.`});
    });});
    get('[data-g12-ocr-rows]')?.addEventListener('input',event=>{if(event.target.matches('[data-g12-ocr-grade],[data-g12-ocr-letter]')){event.target.value=event.target.value.toUpperCase().replace(/[^A-F]/g,'').slice(0,1);event.target.classList.toggle('text-danger',event.target.value==='F');}});
    get('[data-g12-ocr-confirm]')?.addEventListener('click',()=>run(async()=>{
        if(!ocrBatch)throw new Error('Upload and scan images first.');const rows=[...get('[data-g12-ocr-rows]').querySelectorAll('[data-g12-ocr-row]')].map(element=>({record_id:element.querySelector('[data-g12-ocr-student]').value||null,version:element.dataset.version||null,scores:Object.fromEntries([...element.querySelectorAll('[data-g12-ocr-grade]')].map(input=>[input.dataset.g12OcrGrade,input.value.toUpperCase()])),score_rank:element.querySelector('[data-g12-ocr-rank]').value,letter_grade:element.querySelector('[data-g12-ocr-letter]').value.toUpperCase()}));
        if(!rows.some(row=>row.record_id))throw new Error('Select at least one matched student.');const confirmation=await Swal.fire({icon:'warning',title:'Confirm scanned scores?',text:'Only selected students will be updated. Review every grade before continuing.',showCancelButton:true,confirmButtonText:'Import Reviewed Scores'});if(!confirmation.isConfirmed)return;const result=await api(`/scoring/ocr/${ocrBatch}/confirm`,{rows});modal('#g12ScoreOcrModal').hide();await saved(`${result.summary.updated} students updated from scanned images.`);await load();
    }));
    get('[data-g12-score-ocr-settings]')?.addEventListener('click',()=>run(async()=>{
        const setting=await api('/scoring/ocr/settings'),form=get('[data-g12-ocr-settings-form]'),help=get('[data-g12-ocr-help-panel]'),helpButton=get('[data-g12-ocr-help]');form.elements.enabled.checked=setting.enabled;form.elements.monthly_limit.value=setting.monthly_limit;form.elements.school_aliases.value=setting.school_aliases||'';get('[data-g12-ocr-credential-status]').textContent=setting.configured?`Configured for ${setting.service_account_email||setting.project_id}`:'No key configured.';get('[data-g12-ocr-setting-usage]').innerHTML=ocrUsageText(setting);help?.classList.add('d-none');if(helpButton)helpButton.setAttribute('aria-expanded','false');modal('#g12ScoreOcrSettingsModal').show();
    }));
    root.addEventListener('click',event=>{const button=event.target.closest('[data-g12-ocr-help]');if(!button)return;event.preventDefault();const panel=get('[data-g12-ocr-help-panel]'),expanded=button.getAttribute('aria-expanded')==='true';panel?.classList.toggle('d-none',expanded);button.setAttribute('aria-expanded',String(!expanded));});
    get('[data-g12-ocr-settings-form]')?.addEventListener('submit',event=>{event.preventDefault();run(async()=>{const data=new FormData(event.target);data.set('enabled',event.target.elements.enabled.checked?'1':'0');const result=await api('/scoring/ocr/settings',data);meta.ocr=result.ocr;prepareScoringTools();modal('#g12ScoreOcrSettingsModal').hide();await saved(result.message);});});
    run(async()=>{await loadMeta();if(get('[data-g12-records]'))await load();if(tab==='centers')await centers();if(tab==='imports')await history();});
}
