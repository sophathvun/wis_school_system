import { Tooltip } from 'bootstrap';

/** Navigate daily registers through the existing date filter and change guards. */
export function initAttendanceDateNavigation(root, calendar) {
    const navigation = root.querySelector('[data-att-date-navigation]');
    const filters = root.querySelector('[data-att-filters]');
    const value = filters.elements.date;
    const input = root.querySelector('[data-premium-date-input]');
    const days = navigation.querySelector('[data-att-date-days]');
    const picker = root.querySelector('[data-att-date-picker]');
    const popup = picker?.querySelector('.date-picker-popup');
    const tooltips = new Map();
    const setTooltip = (element, text) => {
        element.removeAttribute('title');
        const current = tooltips.get(element);
        if (current?.text === text) return;
        current?.instance.dispose();
        tooltips.delete(element);
        if (!text) return;
        const instance = new Tooltip(element, {
            title: text, container: 'body', placement: 'top',
            customClass: 'att-date-premium-tooltip', trigger: 'hover focus',
            delay: {show: 180, hide: 0}, html: false,
        });
        tooltips.set(element, {instance, text});
    };
    const disposeDetachedTooltips = () => tooltips.forEach(({instance}, element) => {
        if (!element.isConnected) { instance.dispose(); tooltips.delete(element); }
    });
    let holidays=[],weekdays=[1,2,3,4,5];
    const holidayTitle = date => `Public holiday${holidayDescriptions[date] ? ': ' + holidayDescriptions[date] : ''} — attendance entry unavailable`;
    let holidayDescriptions = {};
    const decorateCalendar = () => {
        disposeDetachedTooltips();
        popup?.querySelectorAll('[data-premium-day]').forEach(button => {
        const holiday = holidays.includes(button.dataset.premiumDay);
        button.classList.toggle('is-public-holiday', holiday);
        setTooltip(button, holiday ? holidayTitle(button.dataset.premiumDay) : '');
        });
    };
    const pad = number => String(number).padStart(2, '0');
    const iso = date => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    const parse = raw => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(raw)) return null;
        const [year, month, day] = raw.split('-').map(Number);
        const date = new Date(year, month - 1, day);
        return iso(date) === raw ? date : null;
    };
    const render = () => {
        const selected = parse(value.value);
        if (!selected) return;
        // A cancelled filter change restores the hidden value; mirror it visibly.
        input.value = `${pad(selected.getDate())}-${pad(selected.getMonth() + 1)}-${selected.getFullYear()}`;
        const selectedHoliday = holidays.includes(value.value);
        picker?.classList.toggle('is-public-holiday', selectedHoliday);
        setTooltip(input, selectedHoliday ? holidayTitle(value.value) : '');
        decorateCalendar();
        navigation.querySelector('[data-att-date-month]').textContent = selected.toLocaleDateString('en-GB', {month: 'long', year: 'numeric'});
        days.querySelectorAll('button').forEach(button => setTooltip(button, ''));
        days.replaceChildren(...Array.from({length: 7}, (_, index) => {
            const date = new Date(selected);
            date.setDate(date.getDate() + index - 3);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `att-date-day${index === 3 ? ' is-selected' : ''}`;
            const closed=!weekdays.includes(date.getDay())||holidays.includes(iso(date));
            button.classList.toggle('is-non-school-day',closed);
            const holiday = holidays.includes(iso(date));
            button.classList.toggle('is-public-holiday', holiday);
            button.dataset.attDate = iso(date);
            button.setAttribute('aria-label', date.toLocaleDateString('en-GB', {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'}));
            if (index === 3) button.setAttribute('aria-current', 'date');
            const weekday = document.createElement('small');
            weekday.textContent = date.toLocaleDateString('en-GB', {weekday: 'short'});
            const label = document.createElement('strong');
            label.textContent = date.toLocaleDateString('en-GB', {day: '2-digit', month: 'short'});
            button.append(weekday, label);
            setTooltip(button, holiday ? holidayTitle(iso(date)) : closed ? 'Non-school day — attendance entry unavailable' : '');
            return button;
        }));
    };
    navigation.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        tooltips.get(button)?.instance.hide();
        let date = parse(value.value) || new Date();
        if (button.hasAttribute('data-att-date-today')) date = new Date();
        else if (button.dataset.attDate) date = parse(button.dataset.attDate);
        else if (button.dataset.attDateOffset) date.setDate(date.getDate() + Number(button.dataset.attDateOffset));
        else return;
        if (iso(date) !== value.value) calendar.setValue(iso(date));
        render();
    });
    // Capture runs even when unsaved-change guards cancel the filter event.
    filters.addEventListener('change', event => {
        if (event.target === value) queueMicrotask(render);
    }, true);
    render();
    popup?.addEventListener('click', event => {
        const button = event.target.closest('[data-premium-day]');
        if (button) tooltips.get(button)?.instance.hide();
    });
    // The calendar is portalled to the body while open. Keep its original
    // reference and decorate new month buttons after the date picker renders.
    if (popup) new MutationObserver(decorateCalendar).observe(popup, {childList:true,subtree:true});
    root.addEventListener('attendance-date-availability',event=>{holidays=event.detail.holidays||[];holidayDescriptions=event.detail.holiday_descriptions||{};weekdays=event.detail.weekdays||[1,2,3,4,5];render();});
}
