import {test} from 'node:test';
import assert from 'node:assert/strict';
import {gepHistoryRows,gepHistoryMarkup} from '../../resources/js/helpers/gepEnrollmentHistory.js';

const initial={student_type:'new',term_assignment_id:1,campus_id:1,level_id:1,class_id:1,class_type_id:1,group_id:1,enrollment_status:'active',payment_status:'unpaid',notes:'Initial note'};
const events=[
    {id:3,action:'payment updated',before_values:JSON.stringify({payment_status:'unpaid'}),after_values:JSON.stringify({payment_status:'paid'}),changed_by:'<script>bad</script>',created_at:'2026-12-07 09:30:45'},
    {id:2,action:'updated',before_values:JSON.stringify(initial),after_values:JSON.stringify({...initial,notes:'Updated note',level_id:2})},
    {id:1,action:'created',after_values:JSON.stringify(initial)},
];
const lookups={term_assignment_id:{1:{year:'2026',term:'Term 3'}},campus_id:{1:'STD'},level_id:{1:'L1',2:'L2'},class_id:{1:'A'},class_type_id:{1:'Part-Time'},group_id:{1:'Evening'}};

test('reconstructs partial payment events using the preceding enrollment snapshot',()=>{
    const rows=gepHistoryRows(events);
    assert.equal(rows[0].values.payment_status,'paid');assert.equal(rows[0].values.level_id,2);
    assert.equal(rows[0].values.notes,'Updated note');assert.equal(rows[2].values.level_id,1);
});
test('renders readable assignments, latest and changed highlights, audit details and escaped user text',()=>{
    const html=gepHistoryMarkup(events,lookups);
    for(const value of ['2026','Term 3','STD','L2','Part-Time','Evening','07-Dec-2026 09:30:45','View changes','bg-green-lt fw-bold','bg-yellow-lt','unpaid → paid']){
        assert.ok(html.includes(value),value);
    }
    assert.ok(html.includes('&lt;script&gt;bad&lt;/script&gt;'));assert.ok(!html.includes('<script>'));
    assert.equal((html.match(/<tr>/g)||[]).length,3);
});
test('renders empty history and nested graduation enrollment snapshots',()=>{
    assert.ok(gepHistoryMarkup([]).includes('colspan="14"'));
    const rows=gepHistoryRows([{action:'graduated',after_values:{snapshot:{enrollment:initial}}}]);
    assert.equal(rows[0].values.term_assignment_id,1);
});
