/** Keep polling bounded when requests are slow or a tab is in the background. */
export function startBackgroundPolling(task, {
    interval, hiddenInterval = interval * 4,
    documentRef = document, windowRef = window,
    schedule = setTimeout, cancel = clearTimeout,
} = {}) {
    let timer = null, running = null, stopped = false;
    const clear = () => {if (timer !== null) cancel(timer); timer = null;};
    const plan = () => {
        clear();
        if (!stopped) timer = schedule(refresh, documentRef.hidden ? hiddenInterval : interval);
    };
    const refresh = () => {
        if (stopped) return Promise.resolve();
        if (running) return running;
        clear();
        running = Promise.resolve().then(task).catch(() => {}).finally(() => {running = null; plan();});
        return running;
    };
    const visible = () => {
        if (documentRef.hidden) {if (!running) plan();}
        else refresh();
    };
    documentRef.addEventListener('visibilitychange', visible);
    windowRef.addEventListener('online', refresh);
    plan();
    return {refresh, stop: () => {
        stopped = true; clear();
        documentRef.removeEventListener('visibilitychange', visible);
        windowRef.removeEventListener('online', refresh);
    }};
}
