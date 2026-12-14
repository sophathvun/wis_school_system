import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';
import {contestGradeRange,contestGradeLabel} from './wmiContestGradeRules.js';
import '../../css/components/wmi-contest-eligibility.css';

export function setupWmiContestEligibility({form,select,birth,current,anchor,sync,focus,preserveInitial=false,contextMessage=()=>''}) {
    const note=document.createElement('div');note.className='wmi-grade-guidance';note.setAttribute('role','status');note.setAttribute('aria-live','polite');note.hidden=true;
    const noteId=`${select.id}-eligibility`;note.id=noteId;
    select.closest('.wmi-modal-field,.online-field').append(note);
    select.setAttribute('aria-describedby',[select.getAttribute('aria-describedby'),noteId].filter(Boolean).join(' '));
    const original=Array.from(select.options).map(option=>({option,label:option.textContent}));
    let key='',revision=0,lastPopup='';
    const popup=async(result,dob,signature,stamp)=>{
        // Defer until the containing Bootstrap modal has finished opening.
        if(stamp!==revision||signature===lastPopup)return;
        lastPopup=signature;
        const content=document.createElement('div');content.className='wmi-eligibility-content';
        const subtitle=document.createElement('p');subtitle.className='wmi-eligibility-intro';subtitle.textContent='We checked the student’s date of birth against the WMI contest grade table.';
        const khmerParagraph=text=>{const paragraph=document.createElement('p');paragraph.className='wmi-eligibility-khmer';paragraph.lang='km';paragraph.textContent=text;return paragraph;};
        const subtitleKhmer=khmerParagraph('ប្រព័ន្ធបានផ្ទៀងផ្ទាត់ថ្ងៃខែឆ្នាំកំណើតរបស់សិស្ស ដោយយោងតាមតារាងកំណត់កម្រិតថ្នាក់ប្រឡងរបស់កម្មវិធី WMI។');
        const cards=document.createElement('div');cards.className='wmi-eligibility-cards';
        const dobLabel=new Intl.DateTimeFormat('en-GB',{day:'2-digit',month:'short',year:'numeric',timeZone:'UTC'}).format(new Date(`${dob}T00:00:00Z`));
        for(const [label,value,primary] of [['Date of Birth',dobLabel,false],['Current School Grade',result.current===null?'Enter current grade':contestGradeLabel(result.current),false],['Recommended Contest Grade',contestGradeLabel(result.recommended),true]]){
            const card=document.createElement('div');card.className=`wmi-eligibility-card${primary?' is-recommended':''}`;
            const caption=document.createElement('span'),valueElement=document.createElement('strong');caption.textContent=label;valueElement.textContent=value;card.append(caption,valueElement);cards.append(card);
        }
        const explanation=document.createElement('p');explanation.className='wmi-eligibility-explanation';
        explanation.textContent=result.current===null?'The recommendation has been selected. Enter the current school grade to see the complete eligible range.':`You may choose any contest grade from ${contestGradeLabel(result.allowed[0])} to ${contestGradeLabel(result.allowed.at(-1))}. The date-of-birth recommendation has been selected for you.`;
        const khmerGrade=grade=>'ថ្នាក់ទី'+(grade==='K'?'០ (K)':String(grade).replace(/\d/g,digit=>'០១២៣៤៥៦៧៨៩'[Number(digit)]));
        const explanationKhmer=khmerParagraph(result.current===null
            ?'ប្រព័ន្ធបានជ្រើសរើសកម្រិតថ្នាក់ប្រឡងដែលបានណែនាំដោយស្វ័យប្រវត្តិ ដោយផ្អែកលើថ្ងៃខែឆ្នាំកំណើតរបស់សិស្ស។ សូមបញ្ចូលថ្នាក់កំពុងសិក្សា ដើម្បីមើលកម្រិតថ្នាក់ប្រឡងដែលអាចជ្រើសរើសបាន។'
            :`អ្នកអាចជ្រើសរើសកម្រិតថ្នាក់ប្រឡងចាប់ពី${khmerGrade(result.allowed[0])} ដល់${khmerGrade(result.allowed.at(-1))}។ ប្រព័ន្ធបានជ្រើសរើសកម្រិតថ្នាក់ប្រឡងដែលបានណែនាំដោយស្វ័យប្រវត្តិ ដោយផ្អែកលើថ្ងៃខែឆ្នាំកំណើតរបស់សិស្ស។`);
        explanationKhmer.classList.add('wmi-eligibility-range-khmer');
        const choices=document.createElement('div');choices.className='wmi-eligibility-chips';
        for(const grade of result.allowed){const chip=document.createElement('span');chip.className=`wmi-eligibility-chip${grade===result.recommended?' is-recommended':''}`;chip.textContent=contestGradeLabel(grade)+(grade===result.recommended?' · Recommended':'');choices.append(chip);}
        content.append(subtitleKhmer,subtitle,cards,explanationKhmer,explanation,choices);
        const dark=document.documentElement.getAttribute('data-bs-theme')==='dark';
        let chooseAnother=false;
        const answer=await Swal.fire({title:'Your Recommended Contest Grade',html:content,width:650,
            didClose:()=>{if(chooseAnother&&stamp===revision&&form.isConnected)focus();},
            customClass:{popup:'wmi-eligibility-popup',title:'wmi-eligibility-title',actions:'wmi-eligibility-actions'},
            confirmButtonText:'Use Recommended Grade',showCancelButton:result.current!==null&&result.allowed.length>1,cancelButtonText:'Choose Another Eligible Grade',
            confirmButtonColor:'#326bc3',cancelButtonColor:dark?'#475569':'#64748b',background:dark?'#182433':'#fff',color:dark?'#e2e8f0':'#1e293b',reverseButtons:true,returnFocus:false});
        if(stamp!==revision||!form.isConnected)return;
        if(answer.isConfirmed){select.value=result.recommended;select.dispatchEvent(new Event('change',{bubbles:true}));}
        else if(answer.dismiss===Swal.DismissReason.cancel)chooseAnother=true;
    };
    const refresh=({notify=false,preserve=false}={})=>{
        const from=anchor()||'',dob=birth.value,grade=current.value;
        const signature=JSON.stringify([from,dob,grade]);
        const changed=signature!==key;key=signature;const stamp=++revision;
        const result=from?contestGradeRange(dob,grade,from):null;
        select.setCustomValidity('');
        for(const {option,label} of original){option.disabled=false;option.hidden=false;option.textContent=label;}
        const unavailable=contextMessage();
        note.hidden=!from&&!unavailable;
        if(unavailable){
            select.value='';
            for(const {option} of original)if(option.value){option.disabled=true;option.hidden=true;}
            note.textContent=unavailable;note.dataset.state='warning';select.setCustomValidity(unavailable);sync();return;
        }
        if(!from){sync();return;}
        if(!result||result.recommended===null){
            select.value='';
            for(const {option} of original)if(option.value){option.disabled=true;option.hidden=true;}
            const message=!dob?'Select a valid date of birth to see the recommended contest grade.':!result?'Enter a valid date of birth.':'This date of birth falls outside the WMI Grade 0–12 table. Please contact the WMI team.';
            note.textContent=message;note.dataset.state='warning';select.setCustomValidity(message);sync();return;
        }
        if((changed&&!preserve)||!result.allowed.includes(select.value))select.value=result.recommended;
        for(const {option,label} of original)if(option.value){
            option.disabled=!result.allowed.includes(option.value);option.hidden=option.disabled;
            option.textContent=option.value===result.recommended?`${contestGradeLabel(option.value)} — Recommended`:label;
        }
        note.dataset.state='ready';
        note.textContent=`Recommended: ${contestGradeLabel(result.recommended)}. `+(result.current===null?'Enter the current school grade to see the eligible range.':`Available: ${contestGradeLabel(result.allowed[0])}${result.allowed.length>1?'–'+contestGradeLabel(result.allowed.at(-1)):''}.`);
        if(result.current===null)select.setCustomValidity('Enter the current school grade from K (Grade 0) to Grade 12.');
        sync();
        if(notify&&changed)setTimeout(()=>popup(result,dob,signature,stamp),350);
    };
    current.addEventListener('change',()=>refresh({notify:true}));
    birth.addEventListener('change',()=>refresh({notify:true}));
    form.addEventListener('submit',()=>refresh({preserve:true}),{capture:true});
    refresh({preserve:preserveInitial});
    return {refresh,reset(){key='';lastPopup='';revision++;}};
}
