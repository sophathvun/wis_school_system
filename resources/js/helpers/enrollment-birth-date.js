const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** Calendar age as of today, without parsing a date-only birthday in the browser timezone. */
export function enrollmentBirthDate(value, today = new Date()) {
    const match = /^(\d{4})-(\d{2})-(\d{2})(?:$|T| )/.exec(String(value ?? ''));
    if (!match || !Number.isFinite(today.getTime())) return null;
    const [, y, m, d] = match.map(Number);
    const birth = new Date(Date.UTC(y, m - 1, d));
    if (birth.getUTCFullYear() !== y || birth.getUTCMonth() !== m - 1 || birth.getUTCDate() !== d) return null;
    const now = new Date(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()));
    const date = `${String(d).padStart(2, '0')}-${months[m - 1]}-${y}`;
    if (birth > now) return { date, age: null };
    let elapsedMonths = (now.getUTCFullYear() - y) * 12 + now.getUTCMonth() - (m - 1);
    const anniversary = count => {
        const first = new Date(Date.UTC(y, m - 1 + count, 1));
        const lastDay = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
        return new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth(), Math.min(d, lastDay)));
    };
    if (anniversary(elapsedMonths) > now) elapsedMonths--;
    const days = Math.round((now - anniversary(elapsedMonths)) / 86400000);
    return { date, age: `${Math.floor(elapsedMonths / 12)}Y ${elapsedMonths % 12}M ${days}D` };
}
