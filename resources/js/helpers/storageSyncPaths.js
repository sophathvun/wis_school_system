export const CONFLICTS = '.wis-sync-conflicts';
const owns = (object, key) => Object.hasOwn(object, key);
export const putPath = (object, key, value) => Object.defineProperty(object, key, {value, enumerable: true, configurable: true, writable: true});

// The local state records source -> destination, so Linux case-sensitive names
// never overwrite one another on Windows and remain recoverable by their original paths.
export async function planStoragePaths(state, sources, validate, hash) {
    const destinations = state.version >= 2 ? state.paths : {};
    const claims = new Map();
    claims.set('.wis-storage-sync.json', {path: '.wis-storage-sync.json', kind: 'file', owner: 'metadata'});
    claims.set(CONFLICTS, {path: CONFLICTS, kind: 'directory'});
    const claim = (path, owner, replacing = null) => {
        const values = validate(path), pending = [];
        for (let i = 1; i <= values.length; i++) {
            const prefix = values.slice(0, i).join('/'), key = prefix.toLowerCase();
            const kind = i === values.length ? 'file' : 'directory', prior = claims.get(key);
            if (prior && (prior.path !== prefix || prior.kind !== kind || (kind === 'file' && prior.owner !== owner && prior.owner !== replacing))) return false;
            pending.push([key, {path: prefix, kind, owner: kind === 'file' ? owner : null}]);
        }
        pending.forEach(([key, value]) => claims.set(key, value));
        return true;
    };
    const local = (source) => owns(destinations, source) ? destinations[source] : source;
    for (const source of Object.keys(state.files)) {
        if ((state.version >= 2 && !owns(destinations, source)) || typeof local(source) !== 'string' || !claim(local(source), source)) throw new Error('Backup path records conflict. Sync stopped before changing files.');
        putPath(destinations, source, local(source));
    }
    const current = new Set(sources), folded = new Map(), previous = new Map();
    for (const source of sources) {
        const key = source.toLowerCase();
        folded.set(key, (folded.get(key) || 0) + 1);
    }
    for (const source of Object.keys(state.files)) {
        if (!current.has(source) && !previous.has(source.toLowerCase())) previous.set(source.toLowerCase(), source);
    }
    const alias = async (source, {opaque = false} = {}) => {
        // Browser-blocked filenames are stored as inert backup data; the original
        // path is retained in the mapping for an explicit restore operation.
        const extension = opaque ? '.wis-backup' : source.split('/').pop().match(/\.[a-zA-Z0-9]{1,12}$/)?.[0] || '';
        const path = `${CONFLICTS}/${await hash(new TextEncoder().encode(source))}${extension}`;
        if (!claim(path, source)) throw new Error('Unable to allocate a unique Windows backup path. No files were deleted.');
        putPath(destinations, source, path);
        return path;
    };
    for (const source of sources) {
        if (owns(state.files, source)) continue;
        const old = previous.get(source.toLowerCase());
        // Reuse the previous destination for a case-only rename; keep its exact
        // spelling on disk and record the server's new spelling in the map.
        if (old && folded.get(source.toLowerCase()) === 1 && owns(state.files, old) && claim(local(old), source, old)) {
            putPath(destinations, source, local(old));
            delete state.files[old];
            delete destinations[old];
        } else if (claim(source, source)) putPath(destinations, source, source);
        else await alias(source);
        putPath(state.files, source, true);
    }
    state.version = 2;
    state.paths = destinations;
    return {local, alias};
}
