/** Keep validation failures distinct from authentication failures; never display server HTML. */
export async function readG9CertificateResponse(response) {
    if ([401, 419].includes(response.status) ||
        (response.redirected && /\/login(?:[/?#]|$)/.test(response.url || ''))) {
        throw new Error('Your session expired. Refresh the page and sign in again.');
    }
    if (response.status === 413) {
        throw new Error('The selected files exceed the server upload limit. Try smaller files or upload one file at a time.');
    }
    if (response.redirected) {
        throw new Error('The server redirected the certificate request unexpectedly. Your changes have not been confirmed as saved. Refresh and try again.');
    }
    let data;
    try {
        data = await response.json();
    } catch {
        throw new Error(response.status === 403
            ? 'You do not have permission to complete this certificate action.'
            : 'The server could not complete the certificate request. Please retry; if it continues, ask your administrator to check the upload error.');
    }
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        throw new Error('The server did not return a valid certificate response. Please try again.');
    }
    if (!response.ok) {
        throw new Error(Object.values(data.errors ?? {}).flat().join('\n') || data.message || 'Unable to load certificate tracking.');
    }
    return data;
}
