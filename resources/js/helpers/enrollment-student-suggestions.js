import { studentPhotoUrl } from './studentPhotoUrl.js';

// Reuse the scoped, debounced enrollment response rather than issuing a second search.
export function setupEnrollmentStudentSuggestions(input, menu) {
    if (!input || !menu) return { update() {} };
    let students = [], active = -1, dismissed = false;
    const close = () => {
        menu.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const choose = student => {
        input.value = student.student_id || student.full_name_en || student.full_name_kh || '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        dismissed = true;
        close();
        input.focus();
    };
    const render = () => {
        menu.replaceChildren();
        active = -1;
        input.removeAttribute('aria-activedescendant');
        if (dismissed || !input.value.trim() || document.activeElement !== input) return close();
        students.forEach((student, index) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'enrollment-search-option';
            option.id = `enrollment-search-option-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            const photo = document.createElement('span');
            photo.className = 'enrollment-search-photo';
            const url = studentPhotoUrl(student);
            if (url) {
                const image = document.createElement('img');
                image.src = url;
                image.alt = '';
                image.addEventListener('error', () => { image.remove(); photo.textContent = '?'; });
                photo.append(image);
            } else photo.textContent = (student.full_name_en || '?').charAt(0);
            const info = document.createElement('span');
            info.className = 'enrollment-search-info';
            for (const [className, value] of [
                ['enrollment-search-id', student.student_id || student.student_no || '—'],
                ['enrollment-search-kh', student.full_name_kh],
                ['enrollment-search-en', student.full_name_en],
            ]) {
                const line = document.createElement('span');
                line.className = className;
                line.textContent = value || '—';
                line.title = value || '';
                info.append(line);
            }
            option.append(photo, info);
            option.addEventListener('mousedown', event => event.preventDefault());
            option.addEventListener('click', () => choose(student));
            menu.append(option);
        });
        if (!students.length) {
            const empty = document.createElement('div');
            empty.className = 'enrollment-search-empty';
            empty.textContent = 'No matching students.';
            menu.append(empty);
        }
        menu.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };
    input.addEventListener('input', () => { dismissed = false; students = []; close(); });
    input.addEventListener('focus', render);
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') { dismissed = true; close(); return; }
        if (menu.hidden) return;
        if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            event.stopImmediatePropagation();
            choose(students[active]);
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && students.length) {
            event.preventDefault();
            active = (active + (event.key === 'ArrowDown' ? 1 : -1) + students.length) % students.length;
            [...menu.children].forEach((option, index) => option.setAttribute('aria-selected', String(index === active)));
            input.setAttribute('aria-activedescendant', menu.children[active].id);
            menu.children[active].scrollIntoView({ block: 'nearest' });
        }
    });
    document.addEventListener('pointerdown', event => {
        if (!input.parentElement.contains(event.target)) close();
    });
    input.addEventListener('blur', () => setTimeout(() => {
        if (!input.parentElement.contains(document.activeElement)) close();
    }, 0));
    return {
        update(rows) {
            const seen = new Set();
            students = rows.map(row => row.student).filter(student => {
                if (!student || seen.has(student.id)) return false;
                seen.add(student.id);
                return true;
            });
            render();
        },
    };
}
