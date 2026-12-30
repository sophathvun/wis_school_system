export function setupIdriveStorageUsage() {
    const panel = document.querySelector('[data-idrive-storage-usage]');
    if (!panel) return;
    const button = panel.querySelector('[data-idrive-usage-refresh]');
    const stop = panel.querySelector('[data-idrive-usage-stop]');
    const status = panel.querySelector('[data-idrive-usage-status]');
    let controller = null;
    const size = bytes => {
        if (bytes === null) return 'Not reported';
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        let value = Math.max(0, bytes), unit = 0;
        while (value >= 1024 && unit < units.length - 1) { value /= 1024; unit++; }
        return `${value.toLocaleString(undefined, {minimumFractionDigits: unit ? 2 : 0, maximumFractionDigits: unit ? 2 : 0})} ${units[unit]}`;
    };
    stop.addEventListener('click', () => controller?.abort());
    button.addEventListener('click', async () => {
        if (button.disabled || controller) return;
        controller = new AbortController();
        button.disabled = true; button.setAttribute('aria-busy', 'true'); stop.hidden = false;
        status.textContent = 'Calculating IDrive bucket usage. You can continue using this page.';
        try {
            let scan = null, pages = 0;
            while (true) {
                const response = await fetch(panel.dataset.usageUrl, {
                    method: 'POST', credentials: 'same-origin', signal: controller.signal,
                    headers: {Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                    body: JSON.stringify(scan ? {scan} : {}),
                });
                const data = await response.json().catch(() => ({}));
                if (response.redirected || !response.ok) throw new Error(response.status === 429
                    ? 'Too many calculation requests. Please wait a minute and try again.'
                    : data.message || 'Unable to calculate IDrive usage. Please try again.');
                if (!Number.isSafeInteger(data.bytes) || data.bytes < 0 || !Number.isSafeInteger(data.objects) || data.objects < 0
                    || typeof data.complete !== 'boolean' || typeof data.scan !== 'string'
                    || !/^[A-Za-z0-9]{40}$/.test(data.scan) || !Number.isSafeInteger(data.pages) || data.pages <= pages
                    || (scan !== null && data.scan !== scan)) throw new Error('Unable to read cloud usage. Please try again.');
                pages = data.pages;
                if (data.complete) {
                    if ([data.available, data.limit].some(value => value !== null && (!Number.isSafeInteger(value) || value < 0))
                        || (data.used_percent !== null && (!Number.isFinite(data.used_percent) || data.used_percent < 0))
                        || typeof data.measured_at !== 'string' || Number.isNaN(Date.parse(data.measured_at))) throw new Error('Unable to read completed cloud usage. Please try again.');
                    panel.querySelector('[data-idrive-usage-bytes]').textContent = size(data.bytes);
                    panel.querySelector('[data-idrive-usage-objects]').textContent = data.objects.toLocaleString();
                    panel.querySelector('[data-idrive-usage-available]').textContent = size(data.available);
                    panel.querySelector('[data-idrive-usage-limit]').textContent = data.limit === null ? 'Not set' : size(data.limit);
                    const progress = panel.querySelector('[data-idrive-usage-progress]');
                    progress.hidden = data.used_percent === null;
                    if (data.used_percent !== null) {
                        const percent = Math.min(100, Math.max(0, data.used_percent));
                        panel.querySelector('[data-idrive-usage-fill]').style.width = `${percent}%`;
                        panel.querySelector('[data-idrive-usage-progressbar]').setAttribute('aria-valuenow', String(percent));
                        panel.querySelector('[data-idrive-usage-percent]').textContent = `${data.used_percent}% of configured bucket limit`;
                    }
                    status.textContent = `Cloud usage last calculated: ${new Date(data.measured_at).toLocaleString(undefined, {timeZone: 'Asia/Bangkok'})}.`;
                    break;
                }
                scan = data.scan;
                status.textContent = `Counting cloud objects: ${data.objects.toLocaleString()} so far. Previous totals remain until complete.`;
            }
        } catch (error) {
            status.textContent = error.name === 'AbortError'
                ? 'Cloud calculation stopped. Previous completed totals are unchanged.' : error.message;
        } finally {
            controller = null; button.disabled = false; button.removeAttribute('aria-busy'); stop.hidden = true;
        }
    });
}
