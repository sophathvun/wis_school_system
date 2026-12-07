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
