export const gepEnrollmentFilterChain=['academic_year_id','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id'];

// Scopes contain settings IDs only and are limited to the user's permitted campuses.
export function gepEnrollmentFilterChoices(scopes,selections){
    const values={...selections},choices={};
    let matches=scopes.filter(row=>!values.academic_year_id || String(row.academic_year_id)===String(values.academic_year_id));
    let resetChildren=false;
    for(const field of gepEnrollmentFilterChain.slice(1)){
        choices[field]=[...new Set(matches.map(row=>String(row[field])).filter(id=>id && id!=='null' && id!=='undefined'))];
        if(resetChildren || (values[field] && !choices[field].includes(String(values[field])))){
            values[field]='';resetChildren=true;
        }
        if(values[field])matches=matches.filter(row=>String(row[field])===String(values[field]));
    }
    return {values,choices};
}
