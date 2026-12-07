import test from 'node:test';
import assert from 'node:assert/strict';
import {chatPresenceLabel} from '../../resources/js/helpers/chatPresence.js';

test('shows online status and last seen minutes without inventing missing activity',()=>{
    const now=Date.parse('2026-12-07T06:00:00Z');
    assert.equal(chatPresenceLabel({online:true},now),'Online now');
    assert.equal(chatPresenceLabel({is_current_user:true},now),'Online now');
    assert.equal(chatPresenceLabel({online:false,last_seen_at:'2026-12-07T05:48:00Z'},now),'Offline · last seen 12 minutes ago');
    assert.equal(chatPresenceLabel({last_seen_at:'2026-12-07T12:59:00+07:00'},now),'Offline · last seen 1 minute ago');
    assert.equal(chatPresenceLabel({last_seen_at:null},now),'Offline');
    assert.equal(chatPresenceLabel({last_seen_at:'invalid'},now),'Offline');
});

test('uses the largest suitable duration unit and correct singular or plural',()=>{
    const now=Date.parse('2026-12-07T06:00:00Z');
    for(const [minutes,label] of [[59,'59 minutes'],[60,'1 hour'],[120,'2 hours'],[1439,'23 hours'],[1440,'1 day'],[2880,'2 days'],[10080,'1 week'],[20160,'2 weeks'],[43200,'1 month'],[86400,'2 months'],[525600,'1 year'],[1051200,'2 years']]){
        assert.equal(chatPresenceLabel({last_seen_at:new Date(now-minutes*60000).toISOString()},now),`Offline · last seen ${label} ago`);
    }
    assert.equal(chatPresenceLabel({last_seen_at:new Date(now+60000).toISOString()},now),'Offline · last seen 1 minute ago');
});
