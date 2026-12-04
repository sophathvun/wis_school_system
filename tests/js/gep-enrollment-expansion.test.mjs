import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const source=(await fs.readFile(new URL('../../resources/js/helpers/gepEnrollmentExpansion.js',import.meta.url),'utf8')).replace(/^import .*;\r?\n/,'');
const {gepEnrollmentTermsMarkup}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
test('renders term history in received order with selected enrollment and escaped student details',()=>{
    const html=gepEnrollmentTermsMarkup([
        {id:2,academic_year:'2027',term:'Term 3',campus:'<script>unsafe</script>',level:'L2',class:'A',status:'active',student_type:'old',payment_status:'paid',enrolled_on:'2027-01-03'},
        {id:1,academic_year:'2026',term:'Term 1',status:'completed',student_type:'new'},
    ],1);
    assert.ok(html.indexOf('2027')<html.indexOf('2026'));assert.ok(html.includes('Selected enrollment'));
    assert.ok(html.includes('&lt;script&gt;unsafe&lt;/script&gt;'));assert.ok(!html.includes('<script>'));
    assert.ok(html.includes('Paid'));assert.ok(html.includes('Not Recorded'));
    assert.ok(gepEnrollmentTermsMarkup([],1).includes('No enrollment records found.'));
});
