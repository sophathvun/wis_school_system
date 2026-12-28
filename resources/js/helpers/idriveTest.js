export function setupIdriveTest() {
    const page = document.querySelector('[data-idrive-test]');
    if (!page) return;
    const status = page.querySelector('[data-idrive-status]');
    let busy = false;
    page.querySelectorAll('[data-idrive-form]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        const buttons = [...page.querySelectorAll('button:not(:disabled)')];
        buttons.forEach(button => button.disabled = true);
        status.textContent = 'Testing IDrive… Please keep this page open.';
        status.classList.remove('text-danger');
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: {Accept: 'application/json'}});
            const result = await response.json().catch(() => ({}));
            if (!response.ok || response.redirected) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Test failed. Refresh the page and check your server configuration.');
            status.textContent = result.message + (result.elapsed_ms !== undefined ? ` (${result.elapsed_ms.toLocaleString()} ms server-to-IDrive round trip)` : '');
            window.Swal?.fire({toast: true, position: 'top-end', icon: 'success', title: result.message, showConfirmButton: false, timer: 4000});
            if (!form.action.endsWith('/probe')) {
                const refresh = document.createElement('a'); refresh.href = location.href; refresh.className = 'btn btn-sm btn-outline-primary ms-2'; refresh.textContent = 'Refresh Test File List'; status.append(refresh);
                form.reset();
            }
        } catch (error) {status.textContent = error.message; status.classList.add('text-danger');}
        finally {busy = false; buttons.forEach(button => button.disabled = false);}
    }));
}
