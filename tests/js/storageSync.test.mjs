import test from 'node:test';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {syncStorage} from '../../resources/js/helpers/storageSync.js';

const stateName = '.wis-storage-sync.json';
const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const missing = () => new DOMException('Missing', 'NotFoundError');

class Directory {
    entries = new Map();
    async getDirectoryHandle(name, {create = false} = {}) {
        if (!this.entries.has(name) && create) this.entries.set(name, new Directory());
        const entry = this.entries.get(name);
        if (!entry) throw missing();
        if (!(entry instanceof Directory)) throw new DOMException('Not a directory', 'TypeMismatchError');
        return entry;
    }
    async getFileHandle(name, {create = false} = {}) {
        if (!this.entries.has(name) && create) this.entries.set(name, new Blob());
        if (!this.entries.has(name)) throw missing();
        if (this.entries.get(name) instanceof Directory) throw new DOMException('Not a file', 'TypeMismatchError');
        return {
            getFile: async () => this.entries.get(name),
            createWritable: async () => {
                const pending = [];
                return {write: async bytes => pending.push(bytes), close: async () => this.entries.set(name, new Blob(pending)), abort: async () => {}};
            },
        };
    }
    async removeEntry(name) {if (!this.entries.delete(name)) throw missing();}
}

function server(values) {
    const source = {...values};
    let downloads = 0;
    const manifest = async () => {
        const files = Object.fromEntries(Object.entries(source).sort().map(([path, text]) => {
            const bytes = Buffer.from(text);
            return [path, {size: bytes.length, chunks: bytes.length ? [hash(bytes)] : []}];
        }));
        return {version: 1, source: 'server-one', complete: true, token: 'token', chunk_bytes: 4194304, files, fingerprint: hash(JSON.stringify(files))};
    };
    return {source, manifest, get downloads() {return downloads;}, chunk: async (_token, path) => {downloads++; return Buffer.from(source[path]);}};
}

async function text(root, path) {
    const values = path.split('/');
    const name = values.pop();
    for (const value of values) root = await root.getDirectoryHandle(value);
    return (await (await root.getFileHandle(name)).getFile()).text();
}

test('first sync, unchanged skip, remote updates/deletions and local deletion restoration are one-way', async () => {
    const root = new Directory(), remote = server({'public/a.jpg': 'photo', 'private/b.pdf': 'document'});
    let result = await syncStorage({root, ...remote});
    assert.equal(result.downloaded, 2);
    result = await syncStorage({root, ...remote});
    assert.equal(result.skipped, 2);
    assert.equal(remote.downloads, 2);
    const publicDir = await root.getDirectoryHandle('public');
    await publicDir.removeEntry('a.jpg');
    await syncStorage({root, ...remote});
    assert.equal(await text(root, 'public/a.jpg'), 'photo');
    publicDir.entries.set('a.jpg', new Blob(['local edit']));
    await syncStorage({root, ...remote});
    assert.equal(await text(root, 'public/a.jpg'), 'photo');
    assert.equal(remote.source['public/a.jpg'], 'photo');
    root.entries.set('unrelated.txt', new Blob(['keep me']));
    remote.source['public/a.jpg'] = 'new photo';
    delete remote.source['private/b.pdf'];
    result = await syncStorage({root, ...remote});
    assert.equal(result.deleted, 1);
    assert.equal(await text(root, 'public/a.jpg'), 'new photo');
    await assert.rejects(text(root, 'private/b.pdf'), {name: 'NotFoundError'});
    assert.equal(await text(root, 'unrelated.txt'), 'keep me');
    assert.ok(JSON.parse(await text(root, stateName)).lastSuccess);
});

test('download failure preserves old file and does not start deletions; retry resumes', async () => {
    const root = new Directory(), remote = server({'a.txt': 'old', 'deleted.txt': 'keep until success'});
    await syncStorage({root, ...remote});
    remote.source['a.txt'] = 'new';
    delete remote.source['deleted.txt'];
    await assert.rejects(syncStorage({root, ...remote, chunk: async () => Buffer.from('bad')}), /verification/);
    assert.equal(await text(root, 'a.txt'), 'old');
    assert.equal(await text(root, 'deleted.txt'), 'keep until success');
    await syncStorage({root, ...remote});
    assert.equal(await text(root, 'a.txt'), 'new');
    await assert.rejects(text(root, 'deleted.txt'));
});

test('incomplete or changed server listing never authorizes deletions', async () => {
    const root = new Directory(), remote = server({'old.txt': 'keep'});
    await syncStorage({root, ...remote});
    delete remote.source['old.txt'];
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => ({...await remote.manifest(), complete: false})}), /Incomplete/);
    let scans = 0;
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => {
        const result = await remote.manifest();
        if (++scans === 2) result.fingerprint = 'changed';
        return result;
    }}), /changed during sync/);
    assert.equal(await text(root, 'old.txt'), 'keep');
});

test('invalid paths, Windows collisions and a different server are refused', async () => {
    const root = new Directory(), remote = server({'a.txt': 'keep'});
    await syncStorage({root, ...remote});
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => ({...await remote.manifest(), source: 'different'})}), /another server/);
    await assert.rejects(syncStorage({root, ...server({'../escape': 'bad'})}), /Unsafe/);
    await assert.rejects(syncStorage({root, ...server({'A.txt': 'one', 'a.txt': 'two'})}), /conflict/);
    await assert.rejects(syncStorage({root, ...server({'Public/a.txt': 'one', 'public/b.txt': 'two'})}), /conflict/);
    await assert.rejects(syncStorage({root, ...server({'public': 'one', 'public/a.txt': 'two'})}), /conflict/);
    assert.equal(await text(root, 'a.txt'), 'keep');
});

test('case-only remote renames never delete the current Windows path', async () => {
    const root = new Directory(), remote = server({'a.txt': 'keep'});
    await syncStorage({root, ...remote});
    remote.source['A.txt'] = remote.source['a.txt'];
    delete remote.source['a.txt'];
    const result = await syncStorage({root, ...remote});
    assert.equal(result.deleted, 0);
    assert.equal(await text(root, 'A.txt'), 'keep');
    const state = JSON.parse(await text(root, stateName));
    assert.deepEqual(Object.keys(state.files), ['A.txt']);
});

test('abort keeps prior files and prevents deletion phase', async () => {
    const root = new Directory(), remote = server({'old.txt': 'keep'});
    await syncStorage({root, ...remote});
    delete remote.source['old.txt'];
    const controller = new AbortController();
    await assert.rejects(syncStorage({root, ...remote, signal: controller.signal, progress: message => {
        if (message.startsWith('Verifying')) controller.abort();
    }}), {name: 'AbortError'});
    assert.equal(await text(root, 'old.txt'), 'keep');
});

test('a successful empty server listing removes the last owned file and preserves unrelated files', async () => {
    const root = new Directory(), remote = server({'last.txt': 'owned'});
    await syncStorage({root, ...remote});
    root.entries.set('personal.txt', new Blob(['keep']));
    delete remote.source['last.txt'];
    const result = await syncStorage({root, ...remote});
    assert.equal(result.deleted, 1);
    await assert.rejects(text(root, 'last.txt'));
    assert.equal(await text(root, 'personal.txt'), 'keep');
});
