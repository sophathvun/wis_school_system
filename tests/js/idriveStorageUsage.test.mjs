import test from 'node:test';
import assert from 'node:assert/strict';
import {setupIdriveStorageUsage} from '../../resources/js/helpers/idriveStorageUsage.js';

function fixture(pages) {
    const oldDocument = globalThis.document, oldFetch = globalThis.fetch;
    const nodes = new Map();
    const node = selector => {
        if (!nodes.has(selector)) nodes.set(selector, {
            textContent: 'previous', hidden: false, disabled: false, style: {}, attrs: {}, events: {},
            addEventListener(name, callback) { this.events[name] = callback; },
            setAttribute(name, value) { this.attrs[name] = value; },
            removeAttribute(name) { delete this.attrs[name]; },
        });
        return nodes.get(selector);
    };
    const panel = {dataset: {usageUrl: '/cloud-usage'}, querySelector: node};
    const calls = [];
    globalThis.document = {querySelector(selector) { return selector === '[data-idrive-storage-usage]' ? panel : {content: 'csrf'}; }};
    globalThis.fetch = async (url, options) => {
        calls.push({url, options});
        const page = pages.shift();
        if (typeof page === 'function') return page(options);
        if (page instanceof Error) throw page;
        return {ok: true, redirected: false, json: async () => page};
    };
    setupIdriveStorageUsage();
    return {node, calls, click: () => node('[data-idrive-usage-refresh]').events.click(),
        dispose() { globalThis.document = oldDocument; globalThis.fetch = oldFetch; }};
}

const token = 'a'.repeat(40);
const first = {scan: token, pages: 1, complete: false, bytes: 500, objects: 1};
const last = {scan: token, pages: 2, complete: true, bytes: 1500, objects: 3,
    available: null, limit: null, used_percent: null, measured_at: '2026-12-30T09:00:00+07:00'};

test('never calculates on page load and follows private pagination before publishing totals', async () => {
    const f = fixture([first, last]);
    try {
        assert.equal(f.calls.length, 0);
        await f.click();
        assert.deepEqual(f.calls.map(call => JSON.parse(call.options.body)), [{}, {scan: token}]);
        assert.equal(f.node('[data-idrive-usage-objects]').textContent, '3');
        assert.equal(f.node('[data-idrive-usage-available]').textContent, 'Not reported');
        assert.equal(f.node('[data-idrive-usage-progress]').hidden, true);
        assert.equal(f.node('[data-idrive-usage-refresh]').disabled, false);
        assert.equal(f.calls[0].options.headers['X-CSRF-TOKEN'], 'csrf');
    } finally { f.dispose(); }
});

test('retains previous completed totals after a failed intermediate page', async () => {
    const f = fixture([first, new Error('Cloud unavailable')]);
    try {
        await f.click();
        assert.equal(f.node('[data-idrive-usage-bytes]').textContent, 'previous');
        assert.equal(f.node('[data-idrive-usage-status]').textContent, 'Cloud unavailable');
        assert.equal(f.node('[data-idrive-usage-stop]').hidden, true);
    } finally { f.dispose(); }
});

test('stops stalled pagination rather than issuing unlimited requests', async () => {
    const f = fixture([first, first]);
    try {
        await f.click();
        assert.equal(f.calls.length, 2);
        assert.match(f.node('[data-idrive-usage-status]').textContent, /Unable to read cloud usage/);
        assert.equal(f.node('[data-idrive-usage-bytes]').textContent, 'previous');
    } finally { f.dispose(); }
});

test('allows cancellation of an active request without replacing prior totals', async () => {
    const f = fixture([options => new Promise((resolve, reject) => {
        options.signal.addEventListener('abort', () => reject(new DOMException('Stopped', 'AbortError')));
    })]);
    try {
        const running = f.click();
        f.node('[data-idrive-usage-stop]').events.click();
        await running;
        assert.match(f.node('[data-idrive-usage-status]').textContent, /calculation stopped/);
        assert.equal(f.node('[data-idrive-usage-bytes]').textContent, 'previous');
        assert.equal(f.node('[data-idrive-usage-refresh]').disabled, false);
    } finally { f.dispose(); }
});

test('displays an explicit budget without letting progress bars exceed their range', async () => {
    const f = fixture([{...last, pages: 1, limit: 1000, available: 0, used_percent: 150}]);
    try {
        await f.click();
        assert.equal(f.node('[data-idrive-usage-progress]').hidden, false);
        assert.equal(f.node('[data-idrive-usage-fill]').style.width, '100%');
        assert.equal(f.node('[data-idrive-usage-percent]').textContent, '150% of configured bucket limit');
    } finally { f.dispose(); }
});
