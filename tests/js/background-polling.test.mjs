import test from 'node:test';
import assert from 'node:assert/strict';
import {startBackgroundPolling} from '../../resources/js/helpers/backgroundPolling.js';

function setup(task, options={}) {
    const documentRef=new EventTarget(), windowRef=new EventTarget(), timers=new Map();
    documentRef.hidden=false;let id=0;
    const poller=startBackgroundPolling(task,{interval:15000,hiddenInterval:60000,documentRef,windowRef,
        schedule:(callback,delay)=>{timers.set(++id,{callback,delay});return id;},cancel:key=>timers.delete(key),...options});
    const tick=async()=>{const [key,timer]=timers.entries().next().value;timers.delete(key);await timer.callback();};
    return {poller,documentRef,windowRef,timers,tick,delay:()=>[...timers.values()][0]?.delay};
}

test('background tabs poll more slowly and returning to the page refreshes immediately',async()=>{
    let calls=0;const f=setup(()=>{calls++;});
    assert.equal(f.delay(),15000);await f.tick();assert.equal(calls,1);
    f.documentRef.hidden=true;f.documentRef.dispatchEvent(new Event('visibilitychange'));
    assert.equal(f.delay(),60000);await f.tick();assert.equal(calls,2);
    f.documentRef.hidden=false;f.documentRef.dispatchEvent(new Event('visibilitychange'));
    await f.poller.refresh();assert.equal(calls,3);assert.equal(f.delay(),15000);f.poller.stop();
});

test('slow requests never overlap even when manual refresh visibility and online events coincide',async()=>{
    let calls=0,finish;const f=setup(()=>{calls++;return new Promise(resolve=>{finish=resolve;});});
    const first=f.poller.refresh();assert.equal(f.poller.refresh(),first);await Promise.resolve();
    f.windowRef.dispatchEvent(new Event('online'));f.documentRef.dispatchEvent(new Event('visibilitychange'));
    assert.equal(calls,1);assert.equal(f.timers.size,0);
    finish();await first;assert.equal(f.timers.size,1);assert.equal(f.delay(),15000);f.poller.stop();
});

test('failure schedules a later retry and stopping prevents rescheduling and listener-triggered requests',async()=>{
    let calls=0;const f=setup(()=>{calls++;throw new Error('network unavailable');});
    await f.tick();assert.equal(calls,1);assert.equal(f.timers.size,1);
    await f.tick();assert.equal(calls,2);f.poller.stop();
    f.windowRef.dispatchEvent(new Event('online'));f.documentRef.dispatchEvent(new Event('visibilitychange'));
    await f.poller.refresh();assert.equal(calls,2);assert.equal(f.timers.size,0);
});

test('active call signaling retains its fast rate in background tabs',async()=>{
    const f=setup(()=>{}, {interval:2000,hiddenInterval:2000});
    f.documentRef.hidden=true;f.documentRef.dispatchEvent(new Event('visibilitychange'));
    assert.equal(f.delay(),2000);await f.tick();assert.equal(f.delay(),2000);f.poller.stop();
});
