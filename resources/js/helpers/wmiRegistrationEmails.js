export function setupWmiRegistrationEmails() {
    document.querySelectorAll('.wmi-preregistration-list .wmi-list-email').forEach(row => {
        const link = row.querySelector('a');
        if (!link) return;
        const fit = () => {
            const size = parseFloat(getComputedStyle(row).fontSize) * .85;
            link.style.setProperty('--wmi-email-size', `${size}px`);
            if (link.clientWidth > 0 && link.scrollWidth > link.clientWidth) {
                link.style.setProperty('--wmi-email-size', `${size * link.clientWidth / link.scrollWidth * .98}px`);
            }
        };
        let frame;
        const schedule = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(fit);
        };
        new ResizeObserver(schedule).observe(row);
        document.fonts.ready.then(schedule);
        schedule();
    });
}
