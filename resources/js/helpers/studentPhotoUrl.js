// Callers still escape this URL when inserting it into HTML attributes.
export function studentPhotoUrl(student) {
    const supplied = student?.photo_url;
    if (typeof supplied === 'string' && (/^\/(?!\/)/.test(supplied) || /^https?:\/\//i.test(supplied))) return supplied;
    const path = student?.photo_path;
    return typeof path === 'string' && path ? '/storage/' + path.replace(/^\/+/, '').split('/').map(encodeURIComponent).join('/') : '';
}
