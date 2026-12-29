import test from 'node:test';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {syncStorage, scanStorageManifest} from '../../resources/js/helpers/storageSync.js';

test('cloud scan pages show progress and return only the completed manifest', async () => {
    const token = 'a'.repeat(48), calls = [], updates = [];
    const complete = {complete: true, files: {}};
    const pages = [{scanning: true, scan_token: token, verified: 0, total: 12}, {scanning: true, scan_token: token, verified: 10, total: 12}, complete];
    assert.equal(await scanStorageManifest(async body => {calls.push(body); return pages.shift();}, (...values) => updates.push(values)), complete);
    assert.deepEqual(calls, [{incremental: true}, {scan_token: token}, {scan_token: token}]);
    assert.deepEqual(updates, [[0, 12], [10, 12]]);
});

test('cloud scan aborts on failed pages stalled progress and cancellation', async () => {
    const page = {scanning: true, scan_token: 'a'.repeat(48), verified: 0, total: 12};
    await assert.rejects(scanStorageManifest(async () => page, () => {}), /Invalid scan progress/);
    let calls = 0;
    await assert.rejects(scanStorageManifest(async () => {if (calls++) throw new Error('cloud unavailable'); return page;}, () => {}), /cloud unavailable/);
    const controller = new AbortController();
    await assert.rejects(scanStorageManifest(async () => page, () => controller.abort(), controller.signal), {name: 'AbortError'});
});

const stateName = '.wis-storage-sync.json';
const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const missing = () => new DOMException('Missing', 'NotFoundError');

class WindowsMap extends Map {
    get(key) {return super.get(key.toLowerCase());}
    has(key) {return super.has(key.toLowerCase());}
    set(key, value) {return super.set(key.toLowerCase(), value);}
    delete(key) {return super.delete(key.toLowerCase());}
}

class Directory {
    constructor(windows = false, rejects = () => false) {this.windows = windows; this.rejects = rejects; this.entries = windows ? new WindowsMap() : new Map();}
    async getDirectoryHandle(name, {create = false} = {}) {
        if (this.rejects(name)) throw new TypeError("Failed to execute 'getDirectoryHandle' on 'FileSystemDirectoryHandle': Name is not allowed.");
        if (!this.entries.has(name) && create) this.entries.set(name, new Directory(this.windows, this.rejects));
        const entry = this.entries.get(name);
        if (!entry) throw missing();
        if (!(entry instanceof Directory)) throw new DOMException('Not a directory', 'TypeMismatchError');
        return entry;
    }
    async getFileHandle(name, {create = false} = {}) {
        if (this.rejects(name)) throw new TypeError("Failed to execute 'getFileHandle' on 'FileSystemDirectoryHandle': Name is not allowed.");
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

test('invalid paths and a different server are refused', async () => {
    const root = new Directory(), remote = server({'a.txt': 'keep'});
    await syncStorage({root, ...remote});
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => ({...await remote.manifest(), source: 'different'})}), /another server/);
    await assert.rejects(syncStorage({root, ...server({'../escape': 'bad'})}), /Unsafe/);
    assert.equal(await text(root, 'a.txt'), 'keep');
});

test('case-only remote renames never delete the current Windows path', async () => {
    const root = new Directory(true), remote = server({'a.txt': 'keep'});
    await syncStorage({root, ...remote});
    remote.source['A.txt'] = remote.source['a.txt'];
    delete remote.source['a.txt'];
    const result = await syncStorage({root, ...remote});
    assert.equal(result.deleted, 0);
    assert.equal(await text(root, 'A.txt'), 'keep');
    const state = JSON.parse(await text(root, stateName));
    assert.deepEqual(Object.keys(state.files), ['A.txt']);
    assert.equal(state.version, 2);
});

test('Windows file and directory case collisions preserve every source and reuse their mapped paths', async () => {
    const root = new Directory(true), remote = server({
        'public/Logo.png': 'upper logo', 'public/logo.png': 'lower logo',
        'Public/other.txt': 'different directory', 'public/Other.txt': 'another file',
    });
    const first = await syncStorage({root, ...remote});
    assert.equal(first.downloaded, 4);
    assert.ok(first.mapped > 0);
    const state = JSON.parse(await text(root, stateName));
    const destinations = Object.values(state.paths).map(path => path.toLowerCase());
    assert.equal(new Set(destinations).size, 4);
    for (const [source, content] of Object.entries(remote.source)) assert.equal(await text(root, state.paths[source]), content);
    const second = await syncStorage({root, ...remote});
    assert.equal(second.skipped, 4);
    assert.equal(remote.downloads, 4);
    assert.deepEqual(JSON.parse(await text(root, stateName)).paths, state.paths);
    assert.equal(remote.source['public/Logo.png'], 'upper logo');
    remote.source['public/logo.png'] = 'updated lower logo';
    await syncStorage({root, ...remote});
    assert.equal(await text(root, state.paths['public/Logo.png']), 'upper logo');
    assert.equal(await text(root, state.paths['public/logo.png']), 'updated lower logo');
    const mapped = state.paths['public/logo.png'].split('/');
    const mappedName = mapped.pop();
    let directory = root;
    for (const segment of mapped) directory = await directory.getDirectoryHandle(segment);
    await directory.removeEntry(mappedName);
    await syncStorage({root, ...remote});
    assert.equal(await text(root, state.paths['public/logo.png']), 'updated lower logo');
});

test('removing one colliding source deletes only its mapped copy and keeps the other copy', async () => {
    const root = new Directory(true), remote = server({'A.txt': 'first', 'a.txt': 'second'});
    await syncStorage({root, ...remote});
    const state = JSON.parse(await text(root, stateName));
    const secondPath = state.paths['a.txt'];
    delete remote.source['A.txt'];
    const result = await syncStorage({root, ...remote});
    assert.equal(result.deleted, 1);
    assert.equal(await text(root, secondPath), 'second');
    assert.equal(JSON.parse(await text(root, stateName)).paths['a.txt'], secondPath);
    await assert.rejects(text(root, state.paths['A.txt']));
});

test('a source file conflicting with a directory or an empty local directory is kept under a mapped name', async () => {
    const root = new Directory(true), remote = server({'public': 'a file', 'public/a.txt': 'inside directory'});
    await root.getDirectoryHandle('public', {create: true});
    const result = await syncStorage({root, ...remote});
    const state = JSON.parse(await text(root, stateName));
    assert.equal(result.downloaded, 2);
    assert.equal(await text(root, state.paths.public), 'a file');
    assert.equal(await text(root, state.paths['public/a.txt']), 'inside directory');
    await root.getDirectoryHandle('public');
});

test('version one destinations upgrade without redownloading or losing tracked deletions', async () => {
    const root = new Directory(true), remote = server({'old.txt': 'old', 'keep.txt': 'keep'});
    await syncStorage({root, ...remote});
    const saved = JSON.parse(await text(root, stateName));
    saved.version = 1; delete saved.paths;
    root.entries.set(stateName, new Blob([JSON.stringify(saved)]));
    delete remote.source['old.txt'];
    const result = await syncStorage({root, ...remote});
    assert.equal(result.skipped, 1);
    assert.equal(result.deleted, 1);
    assert.equal(JSON.parse(await text(root, stateName)).version, 2);
    assert.equal(await text(root, 'keep.txt'), 'keep');
});

test('corrupted version two path records stop before any writes or deletions', async () => {
    const root = new Directory(true), remote = server({'A.txt': 'one', 'a.txt': 'two'});
    await syncStorage({root, ...remote});
    const saved = JSON.parse(await text(root, stateName));
    const mapped = saved.paths['a.txt'];
    delete saved.paths['a.txt'];
    root.entries.set(stateName, new Blob([JSON.stringify(saved)]));
    delete remote.source['A.txt'];
    await assert.rejects(syncStorage({root, ...remote}), /path records conflict/);
    assert.equal(await text(root, 'A.txt'), 'one');
    assert.equal(await text(root, mapped), 'two');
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

test('cloud scope upgrades an existing folder and blocks disabled or changed buckets before writes', async () => {
    const root = new Directory(true), remote = server({'public/keep.txt': 'local'});
    await syncStorage({root, ...remote});
    remote.source['idrive-documents/student-documents/a.pdf'] = 'cloud';
    const scopes = {idrive_student_documents: hash('bucket-one')};
    const manifest = async () => ({...await remote.manifest(), version: 2, scopes});
    await syncStorage({root, ...remote, manifest});
    assert.equal(JSON.parse(await text(root, stateName)).version, 3);
    assert.equal(await text(root, 'idrive-documents/student-documents/a.pdf'), 'cloud');
    delete remote.source['idrive-documents/student-documents/a.pdf'];
    const before = await text(root, stateName);
    await assert.rejects(syncStorage({root, ...remote}), /disabled or its bucket changed/);
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => ({...await remote.manifest(), scopes: {idrive_student_documents: hash('bucket-two')}})}), /disabled or its bucket changed/);
    assert.equal(await text(root, stateName), before);
    assert.equal(await text(root, 'idrive-documents/student-documents/a.pdf'), 'cloud');
    // A complete scan of the same cloud scope may remove a server-deleted record.
    const result = await syncStorage({root, ...remote, manifest});
    assert.equal(result.deleted, 1);
    assert.equal(await text(root, 'public/keep.txt'), 'local');
});

test('cloud failures and configuration changes during the final scan preserve owned local copies', async () => {
    const root = new Directory(), remote = server({'idrive-documents/a.pdf': 'keep'});
    const scopes = {idrive_student_documents: hash('bucket')};
    const manifest = async () => ({...await remote.manifest(), version: 2, scopes});
    await syncStorage({root, ...remote, manifest});
    delete remote.source['idrive-documents/a.pdf'];
    let scans = 0;
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => {
        if (++scans === 2) throw new Error('Cloud scan failed');
        return manifest();
    }}), /Cloud scan failed/);
    scans = 0;
    await assert.rejects(syncStorage({root, ...remote, manifest: async () => ++scans === 1 ? manifest() : remote.manifest()}), /disabled or its bucket changed/);
    assert.equal(await text(root, 'idrive-documents/a.pdf'), 'keep');
});

test('browser-rejected filenames resume from a checkpoint using inert mapped backup copies', async () => {
    const root = new Directory(true, name => /\.(ini|dll|lnk)$/i.test(name));
    const remote = server({'a.txt': 'already copied', 'private/desktop.ini': 'config bytes', 'public/component.dll': 'library bytes'});
    const files = Object.fromEntries(Object.keys(remote.source).map(path => [path, true]));
    const paths = Object.fromEntries(Object.keys(files).map(path => [path, path]));
    root.entries.set(stateName, new Blob([JSON.stringify({version: 2, source: 'server-one', files, paths})]));
    root.entries.set('a.txt', new Blob(['already copied']));
    const first = await syncStorage({root, ...remote});
    assert.equal(first.skipped, 1);
    assert.equal(first.downloaded, 2);
    assert.equal(first.mapped, 2);
    const state = JSON.parse(await text(root, stateName));
    for (const path of ['private/desktop.ini', 'public/component.dll']) {
        assert.match(state.paths[path], /^\.wis-sync-conflicts\/[a-f0-9]{64}\.wis-backup$/);
        assert.equal(await text(root, state.paths[path]), remote.source[path]);
    }
    const second = await syncStorage({root, ...remote});
    assert.equal(second.skipped, 3);
    assert.equal(remote.downloads, 2);
    remote.source['private/desktop.ini'] = 'updated config';
    await syncStorage({root, ...remote});
    assert.equal(await text(root, state.paths['private/desktop.ini']), 'updated config');
    const mappedDirectory = await root.getDirectoryHandle('.wis-sync-conflicts');
    await mappedDirectory.removeEntry(state.paths['private/desktop.ini'].split('/').pop());
    await syncStorage({root, ...remote});
    assert.equal(await text(root, state.paths['private/desktop.ini']), 'updated config');
    delete remote.source['public/component.dll'];
    const removed = await syncStorage({root, ...remote});
    assert.equal(removed.deleted, 1);
    await assert.rejects(text(root, state.paths['public/component.dll']), {name: 'NotFoundError'});
    assert.equal(await text(root, 'a.txt'), 'already copied');
});

test('rejected folder components and prior extension-preserving aliases also use inert copies', async () => {
    const root = new Directory(true, name => name === 'blocked-folder' || /\.ini$/i.test(name));
    const remote = server({'blocked-folder/a.pdf': 'pdf bytes', 'private/desktop.ini': 'ini bytes'});
    const oldAlias = `.wis-sync-conflicts/${hash('private/desktop.ini')}.ini`;
    root.entries.set(stateName, new Blob([JSON.stringify({version: 2, source: 'server-one', files: {'private/desktop.ini': true}, paths: {'private/desktop.ini': oldAlias}})]));
    await syncStorage({root, ...remote});
    const state = JSON.parse(await text(root, stateName));
    for (const path of Object.keys(remote.source)) {
        assert.ok(state.paths[path].endsWith('.wis-backup'));
        assert.equal(await text(root, state.paths[path]), remote.source[path]);
    }
});

test('permission failures retain their error and identify the affected source without deleting files', async () => {
    const root = new Directory(), remote = server({'owned.txt': 'keep', 'private/a.pdf': 'file'});
    await syncStorage({root, ...remote});
    delete remote.source['owned.txt'];
    remote.source['private/a.pdf'] = 'updated';
    const original = root.getDirectoryHandle.bind(root);
    root.getDirectoryHandle = async name => {
        if (name === 'private') throw new DOMException('Permission denied', 'NotAllowedError');
        return original(name);
    };
    await assert.rejects(syncStorage({root, ...remote}), /Could not sync private\/a.pdf .*Permission denied/);
    assert.equal(await text(root, 'owned.txt'), 'keep');
});

test('file-system AbortError identifies the file instead of pretending the user stopped sync', async () => {
    const root = new Directory(), remote = server({'a.pdf': 'old', 'owned.txt': 'keep'});
    await syncStorage({root, ...remote});
    remote.source['a.pdf'] = 'new';
    delete remote.source['owned.txt'];
    const original = root.getFileHandle.bind(root);
    root.getFileHandle = async (name, options) => {
        const handle = await original(name, options);
        if (name === 'a.pdf') handle.createWritable = async () => {
            throw new DOMException('The operation was aborted.', 'AbortError');
        };
        return handle;
    };
    const signal = new AbortController().signal;
    await assert.rejects(syncStorage({root, ...remote, signal}), error => {
        assert.equal(error.name, 'Error');
        assert.match(error.message, /Could not sync a.pdf/);
        assert.match(error.message, /browser or operating system interrupted/);
        assert.equal(error.cause.name, 'AbortError');
        return true;
    });
    assert.equal(await text(root, 'a.pdf'), 'old');
    assert.equal(await text(root, 'owned.txt'), 'keep');
    assert.equal(signal.aborted, false);
});

test('excluded runtime copies from previous runs are preserved without reading blocked files', async () => {
    const root = new Directory(), runtime = 'private/student-photo-ai/venv/library.dll';
    const remote = server({[runtime]: 'runtime bytes', 'private/student-photo-ai/uploads/photo.jpg': 'photo', 'old.txt': 'deleted later'});
    await syncStorage({root, ...remote});
    delete remote.source[runtime];
    delete remote.source['old.txt'];
    const result = await syncStorage({root, ...remote, manifest: async () => ({...await remote.manifest(), preserve_prefixes: ['private/student-photo-ai/venv']})});
    assert.equal(result.deleted, 1);
    assert.equal(await text(root, runtime), 'runtime bytes');
    assert.equal(await text(root, 'private/student-photo-ai/uploads/photo.jpg'), 'photo');
    assert.ok(JSON.parse(await text(root, stateName)).files[runtime]);
});
