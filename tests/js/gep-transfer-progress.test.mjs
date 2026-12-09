import test from 'node:test';
import assert from 'node:assert/strict';
import {readGepTransferProgress} from '../../resources/js/helpers/gep-transfer-progress.js';
const response = text => new Response(text, {headers:{'Content-Type':'application/x-ndjson'}});
test('reports real counts and requires a committed completion message', async () => {
    const seen=[];
    const complete=await readGepTransferProgress(response('{"event":"progress","processed":1,"total":2,"percent":50}\n{"event":"complete","result":{"applied":true,"rows":2}}\n'),message=>seen.push(message));
    assert.equal(seen[0].percent,50);assert.equal(complete.result.applied,true);
    await assert.rejects(readGepTransferProgress(response('{"event":"progress","percent":100}\n'),()=>{}),/before confirmation/);
});
test('does not show success on validation failure',async()=>{
    await assert.rejects(readGepTransferProgress(response('{"event":"error","message":"Invalid row. No records saved."}\n'),()=>{}),/Invalid row/);
});

const disconnectingResponse = line => {
    let reads = 0;
    return {
        ok: true, headers: new Headers({'Content-Type':'application/x-ndjson'}),
        body: {getReader: () => ({
            read: async () => {
                if (reads++ === 0) return {done:false, value:new TextEncoder().encode(line)};
                throw new TypeError('network error');
            },
            releaseLock() {},
        })},
    };
};

test('explains interrupted progress without claiming rollback or retrying', async () => {
    await assert.rejects(readGepTransferProgress(disconnectingResponse('{"event":"progress","percent":20}\n'),()=>{}), /may still be processing.*check the saved records/);
});

test('honors committed completion without waiting for the connection to close', async () => {
    const complete = await readGepTransferProgress(disconnectingResponse('{"event":"complete","result":{"applied":true,"rows":2594}}\n'),()=>{});
    assert.equal(complete.result.rows,2594);
    assert.equal(complete.result.applied,true);
});
