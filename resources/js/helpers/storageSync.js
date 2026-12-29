import {CONFLICTS, planStoragePaths} from './storageSyncPaths.js';

const STATE = '.wis-storage-sync.json';
const check = (signal) => signal?.throwIfAborted();

export async function scanStorageManifest(request, progress, signal) {
    check(signal);
    let scan = await request({incremental: true}, signal);
    let previous = -1;
    while (scan.scanning === true) {
        check(signal);
        if (!/^[A-Za-z0-9]{48}$/.test(scan.scan_token) || !Number.isSafeInteger(scan.verified) || scan.verified < 0
            || scan.verified <= previous || !Number.isSafeInteger(scan.total) || scan.total < scan.verified) throw new Error('Invalid scan progress. Restart sync.');
        previous = scan.verified;
        progress(scan.verified, scan.total);
        scan = await request({scan_token: scan.scan_token}, signal);
    }
    check(signal);
    return scan;
}
const rejectedName = error => error?.name === 'TypeError' && /name is not allowed/i.test(error.message);
const digest = async (bytes) => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)), b => b.toString(16).padStart(2, '0')).join('');

function parts(path) {
    const values = path.split('/');
    if (values.some(p => !p || /[<>:"\\|?*\x00-\x1f]/.test(p) || /[. ]$/.test(p) || /^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i.test(p)) || path.toLowerCase() === STATE) throw new Error('Unsafe backup path. Sync stopped.');
    return values;
}

async function parent(root, path, create = false) {
    const values = parts(path), name = values.pop();
    let directory = root;
    for (const value of values) directory = await directory.getDirectoryHandle(value, {create});
    return {directory, name};
}

async function save(root, value) {
    const stream = await (await root.getFileHandle(STATE, {create: true})).createWritable();
    try { await stream.write(JSON.stringify(value)); await stream.close(); }
    catch (error) { await stream.abort().catch(() => {}); throw error; }
}

function validate(manifest) {
    if (![1, 2].includes(manifest?.version) || manifest.complete !== true || !manifest.source || !manifest.fingerprint || manifest.chunk_bytes !== 4194304 || !manifest.files || Array.isArray(manifest.files)) throw new Error('Incomplete server listing. No deletions applied.');
    for (const [path, file] of Object.entries(manifest.files)) {
        parts(path);
        if (!Number.isSafeInteger(file.size) || file.size < 0 || !Array.isArray(file.chunks) || file.chunks.length !== Math.ceil(file.size / manifest.chunk_bytes) || file.chunks.some(hash => !/^[a-f0-9]{64}$/.test(hash))) throw new Error('Invalid server file information. Sync stopped.');
    }
    validateScopes(manifest.scopes);
    if (manifest.preserve_prefixes !== undefined) {
        if (!Array.isArray(manifest.preserve_prefixes)) throw new Error('Invalid preservation scope. No deletions applied.');
        manifest.preserve_prefixes.forEach(parts);
    }
    if (manifest.version === 2 && !Object.keys(manifest.scopes || {}).length) throw new Error('Missing cloud backup scope. No deletions applied.');
}

function validateScopes(scopes) {
    if (scopes === undefined) return; // Older local-only manifests and backup records.
    if (!scopes || typeof scopes !== 'object' || Array.isArray(scopes) || Object.values(scopes).some(value => typeof value !== 'string' || !/^[a-f0-9]{64}$/.test(value))) throw new Error('Invalid cloud backup scope. No deletions applied.');
}

function keepScopes(previous = {}, current = {}) {
    validateScopes(previous);
    validateScopes(current);
    for (const [name, identity] of Object.entries(previous)) {
        if (!Object.hasOwn(current, name) || current[name] !== identity) throw new Error('Cloud backup was disabled or its bucket changed. Local cloud copies are preserved. Restore the previous configuration or choose a separate backup folder.');
    }
}

async function matches(root, path, expected, chunkBytes, signal) {
    try {
        const {directory, name} = await parent(root, path);
        const file = await (await directory.getFileHandle(name)).getFile();
        if (file.size !== expected.size) return false;
        for (let i = 0; i < expected.chunks.length; i++) {
            check(signal);
            if (await digest(await file.slice(i * chunkBytes, (i + 1) * chunkBytes).arrayBuffer()) !== expected.chunks[i]) return false;
        }
        return true;
    } catch (error) { if (['NotFoundError', 'TypeMismatchError'].includes(error.name) || rejectedName(error)) return false; throw error; }
}

// Remote requests are read-only. Deletions are limited to previously synced local files.
export async function syncStorage({root, manifest: getManifest, chunk: getChunk, signal, progress = () => {}}) {
    progress('Scanning server storage…', 0);
    const manifest = await getManifest(signal);
    validate(manifest);
    check(signal);
    let state;
    try {
        state = JSON.parse(await (await (await root.getFileHandle(STATE)).getFile()).text());
        if (![1, 2, 3].includes(state.version) || state.source !== manifest.source || !state.files || typeof state.files !== 'object' || Array.isArray(state.files)) throw new Error('This folder belongs to another server or sync configuration. Choose a separate backup folder.');
        if (state.version >= 2 && (!state.paths || typeof state.paths !== 'object' || Array.isArray(state.paths))) throw new Error('Backup path records are unreadable. Sync stopped.');
        if (state.version === 3 && (!state.scopes || !Object.keys(state.scopes).length)) throw new Error('Cloud backup records are unreadable. Sync stopped.');
        Object.keys(state.files).forEach(parts);
    } catch (error) {
        if (error.name !== 'NotFoundError') throw error;
        state = {version: 1, source: manifest.source, files: {}, lastSuccess: null};
    }
    const entries = Object.entries(manifest.files);
    keepScopes(state.scopes, manifest.scopes);
    state.scopes = manifest.scopes || {};
    const paths = await planStoragePaths(state, entries.map(([path]) => path), parts, digest);
    // Older clients reject version 3, preserving cloud files even after a rollback.
    if (Object.keys(state.scopes).length) state.version = 3;
    // Record the complete mirror scope before writes, including files in interrupted runs.
    // A single checkpoint avoids rewriting a growing manifest for every photo/document.
    await save(root, state);
    const result = {downloaded: 0, skipped: 0, deleted: 0, bytes: 0};
    for (let n = 0; n < entries.length; n++) {
        check(signal);
        const [path, expected] = entries[n];
        try {
            progress(`Checking ${n + 1} / ${entries.length}: ${path}`, Math.round(n / Math.max(1, entries.length) * 90));
            if (await matches(root, paths.local(path), expected, manifest.chunk_bytes, signal)) result.skipped++;
            else {
                let handle;
                try {
                    const {directory, name} = await parent(root, paths.local(path), true);
                    handle = await directory.getFileHandle(name, {create: true});
                } catch (error) {
                    if (error.name !== 'TypeMismatchError' && !rejectedName(error)) throw error;
                    // An empty directory from an earlier sync or a local file may
                    // occupy the source name. Preserve it and allocate a distinct file.
                    const local = await paths.alias(path, {opaque: rejectedName(error)});
                    await save(root, state);
                    if (await matches(root, local, expected, manifest.chunk_bytes, signal)) {result.skipped++; continue;}
                    const {directory, name} = await parent(root, local, true);
                    handle = await directory.getFileHandle(name, {create: true});
                }
                const stream = await handle.createWritable();
                try {
                    for (let i = 0; i < expected.chunks.length; i++) {
                        check(signal);
                        progress(`Downloading ${n + 1} / ${entries.length}: ${path} (${i + 1}/${expected.chunks.length})`, Math.round(n / Math.max(1, entries.length) * 90));
                        const bytes = await getChunk(manifest.token, path, i, signal);
                        if (bytes.byteLength !== Math.min(manifest.chunk_bytes, expected.size - i * manifest.chunk_bytes) || await digest(bytes) !== expected.chunks[i]) throw new Error('Download verification failed. Please retry.');
                        await stream.write(bytes);
                        result.bytes += bytes.byteLength;
                    }
                    check(signal);
                    await stream.close();
                } catch (error) { await stream.abort().catch(() => {}); throw error; }
                result.downloaded++;
            }
        } catch (error) {
            if (signal?.aborted) throw error;
            const detail = error.name === 'AbortError'
                ? `The browser or operating system interrupted this file operation. ${error.message} Check free space, folder access and any antivirus or Windows Security notice, then retry.`
                : error.message;
            throw new Error(`Could not sync ${path} (local: ${paths.local(path)}). ${detail}`, {cause: error});
        }
    }
    progress('Verifying server listing before local deletions…', 92);
    const final = await getManifest(signal);
    validate(final);
    keepScopes(manifest.scopes, final.scopes);
    keepScopes(final.scopes, manifest.scopes);
    if (final.source !== manifest.source || final.fingerprint !== manifest.fingerprint) throw new Error('Server storage changed during sync. Copied files are kept; no deletions applied. Run sync again.');
    check(signal);
    const currentPaths = new Set(Object.keys(manifest.files).map(path => paths.local(path).toLowerCase()));
    for (const path of Object.keys(state.files)) {
        if (Object.hasOwn(manifest.files, path)) continue;
        // Runtime folders are out of backup scope, not deleted server records.
        // Keep any copies made by earlier versions, without reading blocked names.
        const preserved = prefix => path === prefix || path.startsWith(prefix+'/');
        if ((manifest.preserve_prefixes || []).some(preserved) || (final.preserve_prefixes || []).some(preserved)) continue;
        // Windows paths are case-insensitive; a server case-only rename must not delete the new copy.
        if (currentPaths.has(paths.local(path).toLowerCase())) {delete state.files[path]; delete state.paths[path]; continue;}
        check(signal);
        progress(`Removing server-deleted file: ${path}`, 96);
        try {
            const {directory, name} = await parent(root, paths.local(path));
            await directory.getFileHandle(name);
            await directory.removeEntry(name); // Never recursively delete folders.
        } catch (error) { if (error.name !== 'NotFoundError') throw error; }
        delete state.files[path];
        delete state.paths[path];
        result.deleted++;
    }
    state.lastSuccess = new Date().toISOString();
    result.mapped = Object.keys(manifest.files).filter(path => paths.local(path).startsWith(CONFLICTS+'/')).length;
    state.result = result;
    await save(root, state);
    progress('Sync complete', 100);
    return {...result, lastSuccess: state.lastSuccess};
}

export async function folderStore(value) {
    const db = await new Promise((resolve, reject) => {
        const open = indexedDB.open('wis-storage-sync', 1);
        open.onupgradeneeded = () => open.result.createObjectStore('settings');
        open.onsuccess = () => resolve(open.result);
        open.onerror = () => reject(open.error);
    });
    try {
        return await new Promise((resolve, reject) => {
            const tx = db.transaction('settings', value ? 'readwrite' : 'readonly');
            const request = value ? tx.objectStore('settings').put(value, 'folder') : tx.objectStore('settings').get('folder');
            tx.oncomplete = () => resolve(request.result);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
        });
    } finally { db.close(); }
}

export function setupStorageSync() {
    const panel = document.querySelector('[data-storage-sync]');
    if (!panel) return;
    const choose = panel.querySelector('[data-sync-choose]'), start = panel.querySelector('[data-sync-start]'), cancel = panel.querySelector('[data-sync-cancel]');
    const status = panel.querySelector('[data-sync-status]'), folder = panel.querySelector('[data-sync-folder]'), last = panel.querySelector('[data-sync-last]'), bar = panel.querySelector('[data-sync-progress]');
    let root, controller, busy = false;
    const stateLabel = panel.querySelector('[data-sync-state]'), percent = panel.querySelector('[data-sync-percent]');
    const phase = (value, label) => {panel.dataset.syncPhase = value; if (stateLabel) stateLabel.textContent = label;};
    const totals = (result) => {
        for (const key of ['downloaded', 'skipped', 'deleted']) {
            const element = panel.querySelector(`[data-sync-${key}]`);
            if (element) element.textContent = result ? Number(result[key] || 0).toLocaleString() : '—';
        }
    };
    const notify = (message, icon) => window.Swal?.fire({toast: true, position: 'top-end', icon, title: message, showConfirmButton: false, timer: 4500});
    const showFolder = async () => {
        folder.textContent = root ? `Selected folder: ${root.name}` : 'No folder selected';
        if (!busy) {
            phase(root ? 'ready' : 'idle', root ? 'Folder connected' : 'Not connected');
            if (percent) percent.textContent = root ? 'Ready to sync' : 'Ready to set up';
            if (root && choose.lastChild?.nodeType === Node.TEXT_NODE) choose.lastChild.textContent = 'Change Backup Folder';
        }
        last.textContent = 'No completed sync recorded in this folder.';
        if (root && await root.queryPermission({mode: 'readwrite'}) === 'granted') {
            try {
                const state = JSON.parse(await (await (await root.getFileHandle(STATE)).getFile()).text());
                if (state.lastSuccess) {
                    last.textContent = `Last successful sync: ${new Date(state.lastSuccess).toLocaleString()}`;
                    if (!busy) totals(state.result);
                }
            } catch { /* State is checked again before syncing. */ }
        }
    };
    if (!window.isSecureContext || !window.showDirectoryPicker || !navigator.locks) {
        choose.disabled = start.disabled = true;
        phase('unsupported', 'Browser not supported');
        status.textContent = 'Open this page in Chrome or Edge over HTTPS (or localhost) to sync directly to a local folder.';
        return;
    }
    folderStore().then(async saved => {if (!root && saved) {root = saved; await showFolder();}}).catch(() => {});
    const pick = async () => {
        const selected = await window.showDirectoryPicker({id: 'wis-storage-backup', mode: 'readwrite'});
        if (selected.name !== 'System_files_backup') throw new Error('Select the System_files_backup folder inside D:\\WIS_SIS_Backup.');
        root = selected;
        await folderStore(root).catch(() => {});
    };
    choose.addEventListener('click', async () => {
        try {await pick(); await showFolder(); status.textContent = 'Folder ready. Click Sync Storage to Local.';}
        catch (error) {if (error.name !== 'AbortError') {status.textContent = error.message; phase('error', 'Check folder');}}
    });
    const post = async (url, body, signal) => {
        const response = await fetch(url, {method: 'POST', credentials: 'same-origin', signal,
            headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''}, body: JSON.stringify(body)});
        if (!response.ok || response.redirected) {
            const data = await response.json().catch(() => ({}));
            throw new Error(data.message || 'Sync request failed. Refresh the page and sign in again if needed.');
        }
        return response;
    };
    start.addEventListener('click', async () => {
        if (busy) return;
        if (document.querySelector('[data-storage-cleanup][data-cleanup-deleting="true"]')) {status.textContent = 'Wait for storage cleanup to finish before starting sync.'; return;}
        busy = true;
        start.disabled = choose.disabled = true;
        cancel.hidden = false;
        panel.setAttribute('aria-busy', 'true');
        phase('syncing', 'Sync in progress');
        totals(null);
        bar.value = 0;
        if (percent) percent.textContent = 'Connecting…';
        controller = new AbortController();
        try {
            if (!root) await pick();
            else if (await root.requestPermission({mode: 'readwrite'}) !== 'granted') throw new Error('Folder access was not granted.');
            await showFolder();
            await navigator.locks.request('wis-storage-sync', {ifAvailable: true}, async lock => {
                if (!lock) throw new Error('Storage sync is already running in another tab.');
                const result = await syncStorage({root, signal: controller.signal,
                    manifest: signal => scanStorageManifest(async (body, signal) => (await post(panel.dataset.manifestUrl, body, signal)).json(),
                        (verified, total) => {
                            status.textContent = `Reading IDrive photo index: ${verified} / ${total}. Only missing or changed local photos need downloading.`;
                            if (percent) percent.textContent = 'Reading photo index…';
                        }, signal),
                    chunk: async (token, path, index, signal) => (await post(panel.dataset.chunkUrl, {token, path, index}, signal)).arrayBuffer(),
                    progress: (message, value) => {status.textContent = message; bar.value = value; if (percent) percent.textContent = value ? `${value}%` : 'Scanning server…';},
                });
                status.textContent = `Complete: ${result.downloaded} downloaded, ${result.skipped} unchanged, ${result.deleted} removed locally.${result.mapped ? ` ${result.mapped} files use distinct Windows-safe paths in ${CONFLICTS}; original server paths are recorded in ${STATE}.` : ''}`;
                await showFolder();
                totals(result);
                phase('complete', 'Sync complete');
                notify('Storage synced successfully', 'success');
            });
        } catch (error) {
            const stopped = controller.signal.aborted;
            const activity = status.textContent;
            status.textContent = stopped ? 'Sync stopped. Click Sync to resume.'
                : error.name === 'AbortError' ? `Sync was interrupted by the browser or file system while: ${activity}. ${error.message} Check folder access and free space, then retry.` : error.message;
            phase(stopped ? 'stopped' : 'error', stopped ? 'Sync stopped' : 'Needs attention');
            if (percent) percent.textContent = stopped ? 'Stopped' : 'Please retry';
            notify(stopped ? status.textContent : 'Sync needs attention. See Sync activity for details.', stopped ? 'info' : 'error');
        } finally {busy = false; panel.setAttribute('aria-busy', 'false'); start.disabled = choose.disabled = false; cancel.hidden = true;}
    });
    cancel.addEventListener('click', () => controller?.abort());
    window.addEventListener('beforeunload', event => {if (busy) {event.preventDefault(); event.returnValue = '';}});
}
