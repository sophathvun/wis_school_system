import { setupAutoGrowTextarea } from './autoGrowTextarea.js';

export function setupDocumentDescriptionEditor(textarea) {
    if (!textarea || textarea.dataset.descriptionEditor) return;
    textarea.dataset.descriptionEditor = '1';
    textarea.maxLength = 5000;
    const label = textarea.parentElement.querySelector('label');
    if (label && textarea.id) label.htmlFor = textarea.id;
    const shell = document.createElement('div');
    shell.className = 'document-description-editor';
    textarea.before(shell); shell.append(textarea);
    const toolbar = document.createElement('div'); toolbar.className = 'document-description-toolbar';
    const iconButton = (label, path) => {
        const button = document.createElement('button'); button.type = 'button'; button.title = label; button.setAttribute('aria-label', label);
        button.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>`;
        toolbar.append(button); return button;
    };
    const emoji = iconButton('Insert emoji', '<circle cx="12" cy="12" r="9"/><path d="M8 14s1 3 4 3 4-3 4-3M8 8h.01M16 8h.01"/>');
    const link = iconButton('Insert link', '<path d="M10 13a5 5 0 0 0 7 .1l3-3a5 5 0 0 0-7-7l-2 2M14 11a5 5 0 0 0-7-.1l-3 3a5 5 0 0 0 7 7l2-2"/>');
    const count = document.createElement('span'); count.className = 'document-description-count'; count.setAttribute('aria-label', 'Character count'); toolbar.append(count); shell.append(toolbar);
    const updateCount = () => { count.textContent = `${textarea.value.length.toLocaleString()} / 5,000`; };
    textarea.addEventListener('input', updateCount); textarea.addEventListener('change', updateCount);
    textarea.form?.addEventListener('reset', () => requestAnimationFrame(updateCount));
    document.addEventListener('shown.bs.modal', updateCount); updateCount();
    const insert = text => {
        const available = textarea.maxLength - textarea.value.length + (textarea.selectionEnd - textarea.selectionStart);
        if (text.length > available) return false;
        textarea.setRangeText(text, textarea.selectionStart, textarea.selectionEnd, 'end');
        textarea.dispatchEvent(new Event('input', { bubbles: true })); textarea.focus(); return true;
    };
    const panel = document.createElement('div'); panel.className = 'document-description-popover'; panel.hidden = true; shell.append(panel);
    const close = () => { panel.hidden = true; emoji.setAttribute('aria-expanded', 'false'); link.setAttribute('aria-expanded', 'false'); };
    for (const button of [emoji, link]) button.setAttribute('aria-expanded', 'false');
    emoji.addEventListener('click', () => {
        const open = panel.hidden || panel.dataset.kind !== 'emoji'; close(); if (!open) return;
        panel.replaceChildren(); panel.dataset.kind = 'emoji';
        for (const point of [0x1f642, 0x1f44d, 0x2705, 0x1f4cc, 0x1f4dd, 0x1f389]) {
            const button = document.createElement('button'); button.type = 'button'; button.textContent = String.fromCodePoint(point);
            button.setAttribute('aria-label', `Insert ${button.textContent}`); button.addEventListener('click', () => { insert(button.textContent); close(); }); panel.append(button);
        }
        panel.hidden = false; emoji.setAttribute('aria-expanded', 'true'); panel.querySelector('button').focus();
    });
    link.addEventListener('click', () => {
        const open = panel.hidden || panel.dataset.kind !== 'link'; close(); if (!open) return;
        panel.replaceChildren(); panel.dataset.kind = 'link';
        const input = document.createElement('input'); input.type = 'url'; input.placeholder = 'https://example.com'; input.setAttribute('aria-label', 'Link address');
        const button = document.createElement('button'); button.type = 'button'; button.textContent = 'Insert';
        const error = document.createElement('small'); error.className = 'document-description-link-error'; error.setAttribute('role', 'alert');
        const add = () => {
            try { const url = new URL(input.value.trim()); if (!['http:', 'https:'].includes(url.protocol)) throw Error();
                if (!insert(url.href)) { error.textContent = 'This link exceeds the character limit.'; return; } close();
            } catch { error.textContent = 'Enter a valid http or https link.'; input.focus(); }
        };
        button.addEventListener('click', add); input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); add(); } });
        panel.append(input, button, error); panel.hidden = false; link.setAttribute('aria-expanded', 'true'); input.focus();
    });
    shell.addEventListener('keydown', event => { if (event.key === 'Escape' && !panel.hidden) { event.stopPropagation(); close(); textarea.focus(); } });
    document.addEventListener('click', event => { if (!shell.contains(event.target)) close(); });
    setupAutoGrowTextarea(textarea);
}
