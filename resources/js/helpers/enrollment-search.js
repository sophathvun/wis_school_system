// Submit one search after typing pauses; Enter and clearing run immediately.
export function setupEnrollmentSearch({ input, run, afterRun, cancelPending, onError, delay = 300 }) {
    let timer;
    let revision = 0;
    const submit = () => {
        clearTimeout(timer);
        const current = revision;
        Promise.resolve().then(async () => {
            if (current !== revision) return;
            const result = await run();
            // Start auxiliary requests only after results render, and only for
            // the latest term. Aborting a browser fetch cannot stop PHP's work.
            if (current === revision && result !== false) await afterRun?.();
        }).catch(onError);
    };
    input.addEventListener('input', () => {
        clearTimeout(timer);
        revision++;
        cancelPending();
        if (!input.value.trim()) submit();
        else timer = setTimeout(submit, delay);
    });
    input.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault(); revision++; cancelPending(); submit();
    });
}
