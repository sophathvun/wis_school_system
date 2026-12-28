function size(bytes) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let unit = 0;
    while (bytes >= 1024 && unit < units.length - 1) {bytes /= 1024; unit++;}
    return `${bytes.toLocaleString(undefined, {maximumFractionDigits: unit ? 2 : 0})} ${units[unit]}`;
}

export function setupStorageCleanup() {
    const panel = document.querySelector('[data-storage-cleanup]');
    if (!panel) return;
    const review = panel.querySelector('[data-cleanup-review]'), clean = panel.querySelector('[data-cleanup-delete]');
    const status = panel.querySelector('[data-cleanup-status]'), results = panel.querySelector('[data-cleanup-results]');
    const groups = panel.querySelector('[data-cleanup-groups]'), summary = panel.querySelector('[data-cleanup-summary]'), confirmBox = panel.querySelector('[data-cleanup-confirm]');
    let token, entries = [], busy = false;
    const selected = () => [...groups.querySelectorAll('input:checked')].map(input => entries[Number(input.value)]);
    const update = () => {
        const rows = selected(), bytes = rows.reduce((sum, group) => sum + group.bytes, 0), count = rows.reduce((sum, group) => sum + group.count, 0);
        summary.textContent = `${count.toLocaleString()} selected files · ${size(bytes)} can be freed`;
        clean.disabled = busy || !token || !confirmBox.checked || rows.length === 0;
    };
    const post = async (url, data) => {
        const response = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''}, body: JSON.stringify(data)});
        const json = await response.json().catch(() => ({}));
        if (!response.ok || response.redirected) throw new Error(json.message || 'Storage review could not finish. Please try again.');
        return json;
    };
    review.addEventListener('click', async () => {
        if (busy) return;
        if (document.querySelector('[data-storage-sync][aria-busy="true"]')) {status.textContent = 'Wait for storage sync to finish before reviewing cleanup.'; return;}
        busy = true; review.disabled = true; clean.disabled = true; token = null;
        results.hidden = true; confirmBox.checked = false;
        status.textContent = 'Reviewing approved cleanup folders… No files are being deleted.';
        try {
            const data = await post(panel.dataset.reviewUrl, {});
            if (!Array.isArray(data.groups) || !data.token) throw new Error('Invalid cleanup review. Please try again.');
            token = data.token; entries = data.groups; groups.replaceChildren();
            entries.forEach((group, index) => {
                const row = document.createElement('div'); row.className = 'storage-cleanup-group';
                const label = document.createElement('label'), input = document.createElement('input');
                input.type = 'checkbox'; input.className = 'form-check-input'; input.value = String(index); input.checked = true;
                const content = document.createElement('span'), path = document.createElement('strong'), meta = document.createElement('small');
                path.textContent = group.id;
                meta.textContent = `${group.category === 'backups' ? 'Old backups' : group.category === 'testing' ? 'Known testing files' : 'Temporary files'} · ${Number(group.count).toLocaleString()} files · ${size(group.bytes)}`;
                content.append(path, meta); label.append(input, content); row.append(label);
                const details = document.createElement('details'), title = document.createElement('summary'), list = document.createElement('ul');
                title.textContent = 'Preview files';
                for (const file of group.examples || []) {const item = document.createElement('li'); item.textContent = file; list.append(item);}
                details.append(title, list);
                if (group.count > (group.examples || []).length) {const note = document.createElement('p'); note.textContent = `Showing the first ${(group.examples || []).length} of ${group.count} reviewed files in this folder.`; details.append(note);}
                row.append(details); groups.append(row);
            });
            results.hidden = entries.length === 0;
            status.textContent = entries.length ? 'Review complete. Select folders to clean, then confirm below. No files have been deleted.' : 'No eligible files found. Recent files, the newest 3 backups and active uploads are preserved.';
        } catch (error) {status.textContent = error.message;}
        finally {busy = false; review.disabled = false; update();}
    });
    groups.addEventListener('change', update); confirmBox.addEventListener('change', update);
    clean.addEventListener('click', async () => {
        if (busy || clean.disabled) return;
        if (document.querySelector('[data-storage-sync][aria-busy="true"]')) {status.textContent = 'Wait for storage sync to finish before cleaning files.'; return;}
        busy = true; clean.disabled = true; review.disabled = true;
        let deleting = false;
        try {
            const rows = selected(), count = rows.reduce((sum, group) => sum + group.count, 0);
            const answer = window.schoolShowConfirm
                ? await window.schoolShowConfirm('Clean Reviewed Storage', `Permanently remove ${count.toLocaleString()} reviewed files (${size(rows.reduce((sum, group) => sum + group.bytes, 0))}) from the server?`, 'Clean selected files', 'Cancel')
                : {isConfirmed: window.confirm(`Permanently remove ${count.toLocaleString()} reviewed files from the server?`)};
            if (!answer.isConfirmed) return;
            deleting = true;
            panel.dataset.cleanupDeleting = 'true';
            status.textContent = 'Cleaning selected files… Please keep this page open.';
            const result = await post(panel.dataset.cleanUrl, {token, groups: rows.map(row => row.id), confirmed: true});
            token = null; results.hidden = true;
            status.textContent = `Cleaned ${result.deleted.toLocaleString()} files, freed ${size(result.bytes)}. Skipped ${result.skipped.toLocaleString()} changed or protected files. ${result.failed ? `${result.failed} files could not be removed. ` : ''}Refresh the page to update the backup list, or continue with storage sync.`;
            window.Swal?.fire({toast: true, position: 'top-end', icon: result.failed ? 'warning' : 'success', title: 'Storage cleanup complete', showConfirmButton: false, timer: 4000});
        } catch (error) {status.textContent = error.message; if (deleting) {token = null; results.hidden = true;}}
        finally {busy = false; delete panel.dataset.cleanupDeleting; review.disabled = false; update();}
    });
    window.addEventListener('beforeunload', event => {if (panel.dataset.cleanupDeleting === 'true') {event.preventDefault(); event.returnValue = '';}});
}
