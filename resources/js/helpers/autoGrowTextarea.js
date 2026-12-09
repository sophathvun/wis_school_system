export function setupAutoGrowTextarea(textarea) {
    if (!textarea) return;
    let minimumHeight = 0;
    const resize = () => {
        if (!textarea.getClientRects().length) return;
        const style = getComputedStyle(textarea);
        const borders = parseFloat(style.borderTopWidth) + parseFloat(style.borderBottomWidth);
        minimumHeight ||= textarea.getBoundingClientRect().height;
        textarea.style.overflowY = 'hidden';
        textarea.style.maxHeight = 'none';
        textarea.style.height = 'auto';
        textarea.style.height = `${Math.max(minimumHeight, textarea.scrollHeight + borders)}px`;
    };
    const schedule = () => requestAnimationFrame(resize);
    textarea.addEventListener('input', resize);
    textarea.addEventListener('change', resize);
    textarea.form?.addEventListener('reset', schedule);
    document.addEventListener('shown.bs.modal', schedule);
    document.addEventListener('shown.bs.tab', schedule);
    let lastWidth = -1;
    new ResizeObserver(entries => {
        const width = entries[0].contentRect.width;
        if (width !== lastWidth) { lastWidth = width; schedule(); }
    }).observe(textarea);
    schedule();
}
