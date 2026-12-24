export const contestGradeLabel = grade => grade === 'K' ? 'K (Grade 0)' : `Grade ${grade}`;

export function schoolGrade(value) {
    const text=String(value??'').trim();
    // Enrollment class names can join the section directly to the level: K3B.
    if(/^(?:K(?:G|indergarten)?(?:\s*\d)?|N(?:ursery)?)(?:\b|[-\s]|[A-Z](?=$|[-\s]))/i.test(text))return 0;
    const match=/^(?:Grade\s*)?(0|[1-9]|1[0-2])(?=$|[A-Z\s-])/i.exec(text);
    return match?Number(match[1]):null;
}

function isoDate(value) {
    if(!/^\d{4}-\d{2}-\d{2}$/.test(value||''))return null;
    const date=new Date(`${value}T00:00:00Z`);
    return Number.isFinite(date.getTime())&&date.toISOString().slice(0,10)===value?date:null;
}

export function contestGradeRange(birthDate,currentGrade,gradeZeroFrom) {
    const birth=isoDate(birthDate),zero=isoDate(gradeZeroFrom);
    if(!birth||!zero||!/-09-01$/.test(gradeZeroFrom))return null;
    let recommended=null;
    for(let grade=0;grade<=12;grade++){
        const start=new Date(zero);start.setUTCFullYear(zero.getUTCFullYear()-grade);
        if(birth>=start){recommended=grade;break;}
    }
    const current=schoolGrade(currentGrade);
    const code=grade=>grade===0?'K':String(grade);
    const allowed=recommended===null?[]:Array.from({length:Math.max(recommended,current??recommended)-recommended+1},(_,i)=>code(recommended+i));
    return {recommended:recommended===null?null:code(recommended),current:current===null?null:code(current),allowed};
}
