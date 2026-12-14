import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const source=readFileSync(new URL('../../resources/js/studentSkippingGrade.js',import.meta.url),'utf8');
const section=source.slice(source.indexOf("    root.querySelectorAll('[data-skipping-delete]')"),source.indexOf("    root.querySelectorAll('[data-skipping-form]')"));
async function run({confirmed=true,error=null,list=true}={}){
    let click,dialog;const calls=[],validation=[],navigation=[];
    const button={dataset:{skippingDelete:'/students/skipping-grade/4',studentLabel:'2217850 - CHANTRA CHESDA'},addEventListener(type,handler){click=handler;}};
    const Swal={async fire(options){dialog=options;if(!confirmed)return {isConfirmed:false};const value=await options.preConfirm('  Test request  ');return {isConfirmed:!!value,value};},isLoading(){return false;},showValidationMessage(message){validation.push(message);}};
    vm.runInNewContext(section,{
        root:{querySelectorAll(){return [button];},querySelector(){return list?{}:null;}},Swal,
        document:{querySelector(){return {content:'csrf-token'};}},notice:async()=>{},
        request:async(url,options)=>{calls.push({url,...options});if(error)throw error;return {message:'Deleted',redirect:'/students/skipping-grade'};},
        location:{reload(){navigation.push('reload');},assign(url){navigation.push(url);}},
    });
    await click();return {dialog,calls,validation,navigation};
}
test('canceling the reason dialog never deletes a request',async()=>{
    const result=await run({confirmed:false});assert.equal(result.calls.length,0);assert.equal(result.navigation.length,0);
    assert.match(result.dialog.text,/2217850 - CHANTRA CHESDA/);assert.equal(result.dialog.input,'textarea');
    assert.ok(result.dialog.inputValidator('  '));assert.equal(result.dialog.inputValidator('Testing'),undefined);
});
test('confirmed deletion sends the trimmed reason and CSRF token then refreshes the filtered list',async()=>{
    const result=await run();assert.equal(result.calls[0].method,'DELETE');assert.equal(result.calls[0].headers['X-CSRF-TOKEN'],'csrf-token');
    assert.equal(JSON.parse(result.calls[0].body).reason,'Test request');assert.deepEqual(result.navigation,['reload']);
});
test('server denial keeps the request on screen and displays the validation message',async()=>{
    const result=await run({error:Object.assign(new Error('Denied'),{errors:{request:['The request was already approved.']}})});
    assert.deepEqual(result.validation,['The request was already approved.']);assert.equal(result.navigation.length,0);
});
test('deleting from the detail page returns to the requests list',async()=>{
    assert.deepEqual((await run({list:false})).navigation,['/students/skipping-grade']);
});
