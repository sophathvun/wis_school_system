const esc=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
const parse=value=>typeof value==='string'?JSON.parse(value||'null'):value;
const assignment=value=>value?.snapshot?.enrollment??value?.enrollment??value??{};
const fields=['student_type','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','enrollment_status','payment_status'];
const title=value=>String(value||'').replaceAll('_',' ').replace(/\b\w/g,char=>char.toUpperCase());
const badge=(value,color)=>`<span class="badge bg-${color}-lt">${esc(title(value)||'—')}</span>`;
const statusColor=value=>({active:'success',completed:'azure',pending:'warning',withdrawn:'danger',graduated:'purple',paid:'success',unpaid:'warning'})[value]||'secondary';
const dateTime=value=>{
    if(!value)return '—';
    const match=String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
    return match?`${match[3]}-${['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][Number(match[2])-1]}-${match[1]}${match[4]?` ${match[4]}:${match[5]}:${match[6]||'00'}`:''}`:String(value);
};
export function gepHistoryRows(events){
    let state={};
    return [...events].reverse().map(event=>{
        const before=parse(event.before_values),after=parse(event.after_values);
        state={...state,...assignment(before),...assignment(after)};
        return {...event,values:{...state},before,after};
    }).reverse();
}
export function gepHistoryMarkup(events,lookups={}){
    const rows=gepHistoryRows(events);
    const display=(field,value)=>{
        if(value===null||value===undefined||value==='')return '—';
        if(field==='term_assignment_id'){const term=lookups[field]?.[value];return term?`${term.year||'—'} / ${term.term||'—'}`:`Term #${value}`;}
        if(lookups[field])return lookups[field][value]??`#${value}`;
        if(typeof value==='object')return Object.entries(value).filter(([,v])=>v!==null&&v!=='').map(([key,v])=>`${title(key)}: ${display(key,v)}`).join('; ')||'—';
        return String(value);
    };
    const detail=(row)=>{
        const before=row.before||{},after=row.after||{};
        const keys=Object.keys(row.after??row.before??{}).filter(key=>!['id','created_at','updated_at'].includes(key)&&(!row.before||!row.after||JSON.stringify(before[key])!==JSON.stringify(after[key])));
        if(!keys.length)return '';
        return `<details class="gep-history-changes"><summary>View changes</summary><dl>${keys.map(key=>`<div><dt>${esc(title(key.replace(/_id$/,'')))}</dt><dd>${row.before&&row.after?`${esc(display(key,before[key]))} → `:''}${esc(display(key,(row.after??row.before)[key]))}</dd></div>`).join('')}</dl></details>`;
    };
    const cell=(row,index,key,html)=>`<td class="${index===0&&fields.includes(key)?'bg-green-lt fw-bold':index<rows.length-1&&JSON.stringify(row.values[key]??null)!==JSON.stringify(rows[index+1].values[key]??null)?'bg-yellow-lt':''}">${html}</td>`;
    return rows.map((row,index)=>{
        const value=row.values,term=lookups.term_assignment_id?.[value.term_assignment_id];
        return `<tr>${cell(row,index,'student_type',value.student_type?badge(value.student_type,value.student_type==='new'?'green':'blue'):'—')}<td>${esc(title(row.action))}</td>
        ${cell(row,index,'term_assignment_id',esc(term?.year||'—'))}${cell(row,index,'term_assignment_id',esc(term?.term||'—'))}
        ${['campus_id','level_id','class_id','class_type_id','group_id'].map(key=>cell(row,index,key,esc(display(key,value[key])))).join('')}
        ${cell(row,index,'enrollment_status',value.enrollment_status?badge(value.enrollment_status,statusColor(value.enrollment_status)):'—')}
        ${cell(row,index,'payment_status',value.payment_status?badge(value.payment_status,statusColor(value.payment_status)):'—')}
        <td class="gep-history-remarks">${esc(value.notes||value.withdrawal_reason||'—')}${detail(row)}</td><td class="${index===0?'bg-green-lt fw-bold':''}">${esc(dateTime(row.created_at))}</td><td>${esc(row.changed_by||'System')}</td></tr>`;
    }).join('')||'<tr><td colspan="14" class="text-center py-4">No enrollment history found.</td></tr>';
}
