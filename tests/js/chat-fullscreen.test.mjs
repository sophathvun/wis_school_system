import test from 'node:test';
import assert from 'node:assert/strict';
import {bindChatFullscreen} from '../../resources/js/helpers/chatFullscreen.js';

test('expands and restores chat, unlocks hidden panels and follows the mobile viewport',()=>{
    const classes=()=>{const values=new Set();return {contains:key=>values.has(key),toggle:(key,on)=>on?values.add(key):values.delete(key),add:key=>values.add(key),remove:key=>values.delete(key)};};
    const panel={classList:classes(),style:{values:{},setProperty(key,value){this.values[key]=value;}}};
    const button=()=>Object.assign(new EventTarget(),{attributes:{},setAttribute(key,value){this.attributes[key]=value;},querySelector(){return {classList:classes()};}});
    const buttons=[button(),button()];let mutation;
    const win=Object.assign(new EventTarget(),{innerHeight:800,visualViewport:Object.assign(new EventTarget(),{height:800,offsetTop:0}),matchMedia:()=>({matches:true})});
    const doc=Object.assign(new EventTarget(),{body:{classList:classes()},querySelector:()=>null});
    globalThis.window=win;globalThis.document=doc;globalThis.MutationObserver=class{constructor(callback){mutation=callback;}observe(){}};
    try{
        bindChatFullscreen(panel,{buttons,bodyClass:'chat-expanded',mobile:true,initialExpanded:true,resetOnHide:true});
        assert.equal(doc.body.classList.contains('chat-expanded'),true);
        assert.equal(panel.classList.contains('is-chat-fullscreen'),true);
        assert.equal(buttons[0].attributes['aria-label'],'Exit full screen');
        buttons[0].dispatchEvent(new Event('click'));
        assert.equal(panel.classList.contains('is-chat-fullscreen'),false);
        buttons[0].dispatchEvent(new Event('click'));
        assert.equal(panel.classList.contains('is-chat-fullscreen'),true);
        assert.equal(buttons[1].attributes['aria-pressed'],'true');
        const escape=new Event('keydown');Object.defineProperty(escape,'key',{value:'Escape'});doc.dispatchEvent(escape);
        assert.equal(panel.classList.contains('is-chat-fullscreen'),false);
        assert.equal(buttons[0].attributes['aria-label'],'Full screen chat');
        win.visualViewport.height=420;win.visualViewport.offsetTop=20;win.visualViewport.dispatchEvent(new Event('resize'));
        assert.equal(panel.style.values['--chat-viewport-height'],'420px');
        assert.equal(panel.style.values['--chat-viewport-top'],'20px');
        buttons[0].dispatchEvent(new Event('click'));
        panel.classList.add('d-none');mutation();
        assert.equal(doc.body.classList.contains('chat-expanded'),false);
        panel.classList.remove('d-none');mutation();
        assert.equal(panel.classList.contains('is-chat-fullscreen'),false);
        assert.equal(buttons[0].attributes['aria-pressed'],'false');
    }finally{delete globalThis.window;delete globalThis.document;delete globalThis.MutationObserver;}
});
