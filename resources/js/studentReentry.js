import { studentPhotoUrl } from './helpers/studentPhotoUrl.js';
import { dropdownTextMatches } from './helpers/dropdownSearch.js';
import { renderPagination } from './helpers/pagination.js';

document.addEventListener('DOMContentLoaded', () => {
    const modalElement = document.getElementById('reentryModal');
    if (!modalElement || modalElement.dataset.enhanced === '1') return;
    modalElement.dataset.enhanced = '1';

    const field = id => document.getElementById(id);
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    const state = {
        withdrawals: [],
        academicYears: [],
        campuses: [],
        grades: [],
        classes: [],
        groups: [],
    };
    const optionsUrl = modalElement.dataset.optionsUrl;
    const saveUrl = modalElement.dataset.saveUrl;
    const csrf = modalElement.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const requiredFields = {
        'reentry-source': 'Returning Student',
        'reentry-year': 'Academic Year',
        'reentry-campus': 'Campus',
        'reentry-grade': 'Grade',
        'reentry-class': 'Class',
        'reentry-group': 'Group',
        'reentry-date': 'Re-entry Date',
    };
    const serverFieldMap = {
        source_enrollment_id: 'reentry-source',
        source_history_id: 'reentry-source',
        academic_year_id: 'reentry-year',
        campus_id: 'reentry-campus',
        grade_id: 'reentry-grade',
        class_id: 'reentry-class',
        session_id: 'reentry-group',
        effective_on: 'reentry-date',
    };
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    }[char]));

    const formatDate = value => {
        if (!value) return '-';
        const raw = String(value);
        const date = new Date(raw.includes('T') ? raw : `${raw}T00:00:00`);
        if (Number.isNaN(date.getTime())) return value;
        const day = String(date.getDate()).padStart(2, '0');
        const month = date.toLocaleString('en-US', { month: 'short' });
        return `${day}-${month}-${date.getFullYear()}`;
    };
    const name = item => item.student?.full_name_en || item.student?.full_name_kh || '-';
    const label = item => [item.student?.student_id || item.student?.student_no, name(item)].filter(Boolean).join(' - ');
    const grade = item => `${item.grade?.grade || '-'}${item.school_class?.class_name || ''}`;
    const withdrawnClassLabel = item => [
        item.academic_year?.academic_year,
        item.campus?.campus_name_en,
        grade(item),
        item.session?.session_short_name,
    ].filter(value => value && value !== '-').join('-') || '-';
    const fill = (id, items, key, empty) => {
        field(id).innerHTML = `<option value="">${empty}</option>` + (items || []).map(item =>
            `<option value="${item.id}" data-grade-id="${item.grade_id || ''}">${escapeHtml(item[key])}</option>`).join('');
    };

    const searchable = {};
    const setupSearchable = (id, labelText) => {
        const select = field(id);
        if (!select || searchable[id]) return;
        select.classList.add('d-none');
        const wrapper = document.createElement('div');
        wrapper.className = 'location-combobox reentry-search-combobox';
        wrapper.innerHTML = `<button type="button" class="location-combobox-toggle"><span class="location-combobox-selected">${labelText}</span><i class="ti ti-chevron-down"></i></button><div class="location-combobox-menu d-none"><input type="search" class="form-control location-combobox-search" placeholder="Search ${labelText}"><div class="location-combobox-results"></div></div>`;
        select.after(wrapper);
        const menu = wrapper.querySelector('.location-combobox-menu');
        const selected = wrapper.querySelector('.location-combobox-selected');
        const search = wrapper.querySelector('.location-combobox-search');
        const results = wrapper.querySelector('.location-combobox-results');
        const sync = () => {
            selected.textContent = select.value ? (select.selectedOptions[0]?.textContent || labelText) : labelText;
        };
        const render = () => {
            const term = search.value.toLowerCase().trim();
            const options = Array.from(select.options).slice(1).filter(option => !option.hidden && (!term || dropdownTextMatches(option.textContent.toLowerCase(), term)));
            results.innerHTML = options.length ? options.map(option =>
                `<button type="button" class="location-combobox-option" data-searchable-value="${escapeHtml(option.value)}">${escapeHtml(option.textContent)}</button>`).join('') : '<div class="text-secondary px-2 py-3">No options found</div>';
        };
        wrapper.querySelector('.location-combobox-toggle').addEventListener('click', () => {
            document.querySelectorAll('.reentry-search-combobox .location-combobox-menu').forEach(other => {
                if (other !== menu) other.classList.add('d-none');
            });
            menu.classList.toggle('d-none');
            if (!menu.classList.contains('d-none')) {
                search.value = '';
                render();
                search.focus();
            }
        });
        search.addEventListener('input', render);
        results.addEventListener('click', event => {
            const option = event.target.closest('[data-searchable-value]');
            if (!option) return;
            select.value = option.dataset.searchableValue;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            menu.classList.add('d-none');
        });
        select.addEventListener('change', () => {
            sync();
            render();
        });
        searchable[id] = { sync, render };
    };

    const visibleControl = id => {
        const element = field(id);
        if (!element) return null;
        if (element.classList.contains('d-none')) {
            return element.nextElementSibling?.querySelector('.location-combobox-toggle') || element.nextElementSibling || element;
        }
        return element;
    };

    const errorAnchor = id => {
        const element = field(id);
        if (!element) return null;
        return element.classList.contains('d-none') ? element.nextElementSibling || element : element;
    };

    const clearFieldError = id => {
        const control = visibleControl(id);
        const anchor = errorAnchor(id);
        control?.classList.remove('is-invalid');
        anchor?.parentElement?.querySelector(`.reentry-validation-error[data-error-for="${id}"]`)?.remove();
    };

    const clearValidation = () => {
        field('reentryForm')?.querySelectorAll('.is-invalid').forEach(item => item.classList.remove('is-invalid'));
        field('reentryForm')?.querySelectorAll('.reentry-validation-error').forEach(item => item.remove());
    };

    const showFieldError = (id, message) => {
        const control = visibleControl(id);
        const anchor = errorAnchor(id);
        if (!control || !anchor) return;
        control.classList.add('is-invalid');
        anchor.parentElement?.querySelector(`.reentry-validation-error[data-error-for="${id}"]`)?.remove();
        anchor.insertAdjacentHTML('afterend', `<div class="invalid-feedback reentry-validation-error d-block" data-error-for="${id}">${escapeHtml(message)}</div>`);
    };

    const showValidationAlert = errors => {
        const messages = Object.values(errors).filter(Boolean);
        if (window.Swal) {
            window.Swal.fire({
                icon: 'error',
                title: 'Please complete required fields',
                html: `<div class="text-start">${messages.map(message => `<div>• ${escapeHtml(message)}</div>`).join('')}</div>`,
                position: 'top',
                confirmButtonText: 'OK',
                confirmButtonColor: '#d63939',
                backdrop: false,
                allowOutsideClick: true,
                customClass: {
                    popup: 'reentry-validation-swal',
                },
            });
        } else {
            field('reentry-error').textContent = messages.join(' ');
            field('reentry-error').classList.remove('d-none');
        }
    };

    const showSuccessAlert = message => {
        if (!window.Swal) return;
        window.Swal.fire({
            toast: true,
            icon: 'success',
            title: message || 'Student re-entered successfully.',
            position: 'top-end',
            showConfirmButton: false,
            timer: 2600,
            timerProgressBar: true,
        });
    };

    const validateReentryForm = () => {
        clearValidation();
        const errors = {};
        Object.entries(requiredFields).forEach(([id, labelText]) => {
            if (!String(field(id)?.value || '').trim()) {
                errors[id] = `${labelText} is required.`;
                showFieldError(id, errors[id]);
            }
        });
        if (Object.keys(errors).length) {
            showValidationAlert(errors);
            visibleControl(Object.keys(errors)[0])?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return false;
        }
        return true;
    };

    const showServerErrors = errors => {
        const mappedErrors = {};
        Object.entries(errors || {}).forEach(([serverField, messages]) => {
            const id = serverFieldMap[serverField];
            if (!id) return;
            const message = Array.isArray(messages) ? messages[0] : messages;
            mappedErrors[id] = message || `${requiredFields[id] || 'This field'} is invalid.`;
            showFieldError(id, mappedErrors[id]);
        });
        if (Object.keys(mappedErrors).length) {
            showValidationAlert(mappedErrors);
        }
    };

    setupSearchable('reentry-source', 'Returning Student');
    setupSearchable('reentry-year', 'Academic Year');
    setupSearchable('reentry-campus', 'Campus');
    setupSearchable('reentry-grade', 'Grade');
    setupSearchable('reentry-class', 'Class');
    setupSearchable('reentry-group', 'Group');

    const renderSource = () => {
        const select = field('reentry-source');
        select.innerHTML = '<option value=""></option>' + state.withdrawals.map(item => `<option value="${item.id}">${escapeHtml(label(item))}</option>`).join('');
        searchable['reentry-source']?.sync();
        searchable['reentry-source']?.render();
    };

    const photoMarkup = item => item.student?.photo_path
        ? `<img class="reentry-table-photo" src="${escapeHtml(studentPhotoUrl(item.student))}" alt="Student photo">`
        : '<span class="reentry-table-photo d-grid place-items-center"><i class="ti ti-user"></i></span>';
    const returnReason = item => ({'study_gap':'Study gap','completed_year':'Completed previous year','withdrawn':'Withdrawn'}[item.return_type] || 'Returning student');

    const studentNameMarkup = item => `<div>
        <div class="school-profile-khmer text-secondary small">${escapeHtml(item.student?.full_name_kh || '-')}</div>
        <div class="fw-semibold">${escapeHtml(item.student?.full_name_en || '-')}</div>
        <div class="text-secondary small">${escapeHtml(item.student?.student_id || item.student?.student_no || '-')}</div>
    </div>`;

    const renderMobileCards = rows => {
        const container = field('reentry-mobile-cards');
        if (!container) return;
        container.innerHTML = rows.length ? rows.map(item => `
            <article class="reentry-mobile-card">
                <div class="reentry-mobile-card-top">
                    ${photoMarkup(item)}
                    <div class="flex-fill">
                        <div class="reentry-mobile-id">${escapeHtml(item.student?.student_id || item.student?.student_no || '-')}</div>
                        <div class="reentry-mobile-name">${escapeHtml(name(item))}</div>
                        <div class="school-profile-khmer text-secondary small">${escapeHtml(item.student?.full_name_kh || '-')}</div>
                    </div>
                    <span class="badge bg-success-lt text-success">${returnReason(item)}</span>
                </div>
                <div class="reentry-mobile-details">
                    <div class="reentry-mobile-detail-wide"><span>Previous Class</span><strong>${escapeHtml(withdrawnClassLabel(item))}</strong></div>
                    <div><span>Previous End Date</span><strong>${escapeHtml(formatDate(item.effective_on))}</strong></div>
                </div>
                <button type="button" class="btn btn-primary w-100" data-reentry-student="${item.id}">
                    <i class="ti ti-user-check me-1"></i>Re-entry
                </button>
            </article>
        `).join('') : '<div class="reentry-empty">No eligible returning students found.</div>';
    };

    const renderTable = (page = 1) => {
        const term = field('reentry-search').value.toLowerCase().trim();
        const rows = state.withdrawals.filter(item => !term || dropdownTextMatches(`${label(item)} ${item.student?.full_name_kh || ''}`.toLowerCase(), term));
        const perPage = Number(field('reentry-per-page').value) || 10;
        const lastPage = Math.max(1, Math.ceil(rows.length / perPage));
        const currentPage = Math.min(lastPage, Math.max(1, Number(page) || 1));
        const start = (currentPage - 1) * perPage;
        const pageRows = rows.slice(start, start + perPage);
        field('reentry-count').textContent = rows.length;
        field('reentry-table').innerHTML = pageRows.length ? pageRows.map(item =>
            `<tr><td>${photoMarkup(item)}</td><td>${studentNameMarkup(item)}</td><td>${escapeHtml(item.academic_year?.academic_year || '-')}</td><td>${escapeHtml(item.campus?.campus_name_en || '-')}</td><td>${escapeHtml(grade(item))}</td><td>${escapeHtml(item.session?.session_short_name || '-')}</td><td>${escapeHtml(formatDate(item.effective_on))}</td><td><span class="badge bg-success-lt text-success">${returnReason(item)}</span></td><td class="text-center"><button type="button" class="btn btn-sm btn-primary" data-reentry-student="${item.id}"><i class="ti ti-user-check me-1"></i>Re-entry</button></td></tr>`
        ).join('') : '<tr><td colspan="9"><div class="reentry-empty">No eligible returning students found.</div></td></tr>';
        renderMobileCards(pageRows);
        renderPagination({
            current_page: currentPage,
            last_page: lastPage,
            from: rows.length ? start + 1 : 0,
            to: Math.min(start + perPage, rows.length),
            total: rows.length,
        }, 'reentry-pagination-container', 'reentry-per-page', renderTable);
    };

    const showSource = () => {
        const item = state.withdrawals.find(row => String(row.id) === field('reentry-source').value);
        const card = field('reentry-source-card');
        if (!item) {
            card.classList.add('d-none');
            return;
        }
        card.classList.remove('d-none');
        field('reentry-source-photo').src = item.student?.photo_path ? studentPhotoUrl(item.student) : '';
        field('reentry-source-id').textContent = item.student?.student_id || item.student?.student_no || '';
        field('reentry-source-name').textContent = name(item);
        field('reentry-source-info').textContent = [returnReason(item), formatDate(item.effective_on), item.academic_year?.academic_year || '-', item.campus?.campus_name_en || '-', grade(item), item.session?.session_short_name || '-'].join(' · ');
    };

    const filterClasses = () => {
        const gradeId = field('reentry-grade').value;
        Array.from(field('reentry-class').options).forEach(option => {
            option.hidden = Boolean(option.value && gradeId && option.dataset.gradeId && option.dataset.gradeId !== gradeId);
        });
        if (field('reentry-class').selectedOptions[0]?.hidden) field('reentry-class').value = '';
        searchable['reentry-class']?.sync();
        searchable['reentry-class']?.render();
    };

    const load = async (yearId = '') => {
        const url = new URL(optionsUrl, window.location.origin);
        if (yearId) url.searchParams.set('academic_year_id', yearId);
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Unable to load re-entry data.');
        Object.assign(state, await response.json());
        renderSource();
        fill('reentry-year', state.academicYears, 'academic_year', '');
        field('reentry-year').value = state.target_academic_year_id || '';
        fill('reentry-campus', state.campuses, 'campus_name_en', '');
        fill('reentry-grade', state.grades, 'grade', '');
        fill('reentry-class', state.classes, 'class_name', '');
        fill('reentry-group', state.groups, 'session_short_name', '');
        filterClasses();
        Object.values(searchable).forEach(combo => {
            combo.sync();
            combo.render();
        });
        renderTable();
    };

    field('reentry-search').addEventListener('input', () => renderTable(1));
    field('reentry-source').addEventListener('change', () => {
        clearFieldError('reentry-source');
        showSource();
    });
    field('reentry-grade').addEventListener('change', () => {
        clearFieldError('reentry-grade');
        filterClasses();
    });
    field('reentry-year').addEventListener('change', async () => {
        const sourceId = field('reentry-source').value;
        try {
            await load(field('reentry-year').value);
            if (state.withdrawals.some(item => String(item.id) === sourceId)) field('reentry-source').value = sourceId;
            searchable['reentry-source']?.sync();
            showSource();
        } catch (error) {
            field('reentry-error').textContent = error.message;
            field('reentry-error').classList.remove('d-none');
        }
    });
    Object.keys(requiredFields).forEach(id => {
        field(id)?.addEventListener('change', () => clearFieldError(id));
        field(id)?.addEventListener('input', () => clearFieldError(id));
    });

    const openReentry = async (sourceId = '') => {
        field('reentryForm').reset();
        field('reentry-year').value = state.target_academic_year_id || '';
        filterClasses();
        Object.values(searchable).forEach(combo => combo.sync());
        field('reentry-error').classList.add('d-none');
        clearValidation();
        field('reentry-source-card').classList.add('d-none');
        field('reentry-date').value = new Date().toISOString().slice(0, 10);
        try {
            if (!state.withdrawals.length) await load();
            if (sourceId) {
                field('reentry-source').value = String(sourceId);
                searchable['reentry-source']?.sync();
                showSource();
            }
            modal.show();
        } catch (error) {
            field('reentry-error').textContent = error.message;
            field('reentry-error').classList.remove('d-none');
            modal.show();
        }
    };

    field('newReentry').addEventListener('click', () => openReentry());
    field('reentry-table').addEventListener('click', event => {
        const button = event.target.closest('[data-reentry-student]');
        if (button) openReentry(button.dataset.reentryStudent);
    });
    field('reentry-mobile-cards')?.addEventListener('click', event => {
        const button = event.target.closest('[data-reentry-student]');
        if (button) openReentry(button.dataset.reentryStudent);
    });
    field('reentryForm').addEventListener('submit', async event => {
        event.preventDefault();
        field('reentry-error').classList.add('d-none');
        if (!validateReentryForm()) return;
        const button = field('saveReentry');
        button.disabled = true;
        const payload = {
            source_enrollment_id: field('reentry-source').value,
            academic_year_id: field('reentry-year').value,
            campus_id: field('reentry-campus').value,
            grade_id: field('reentry-grade').value,
            class_id: field('reentry-class').value,
            session_id: field('reentry-group').value,
            effective_on: field('reentry-date').value,
            notes: field('reentry-notes').value,
        };
        try {
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify(payload),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                if (result.errors) showServerErrors(result.errors);
                throw new Error(result.message || Object.values(result.errors || {})[0]?.[0] || 'Unable to save re-entry.');
            }
            modal.hide();
            state.withdrawals = [];
            await load();
            showSuccessAlert(result.message);
        } catch (error) {
            field('reentry-error').textContent = error.message;
            field('reentry-error').classList.remove('d-none');
        } finally {
            button.disabled = false;
        }
    });
    document.addEventListener('click', event => {
        if (!event.target.closest('.reentry-search-combobox')) document.querySelectorAll('.reentry-search-combobox .location-combobox-menu').forEach(menu => menu.classList.add('d-none'));
    });
    load().catch(error => {
        field('reentry-table').innerHTML = `<tr><td colspan="9"><div class="reentry-empty text-danger">${escapeHtml(error.message)}</div></td></tr>`;
        const mobileCards = field('reentry-mobile-cards');
        if (mobileCards) mobileCards.innerHTML = `<div class="reentry-empty text-danger">${escapeHtml(error.message)}</div>`;
    });
});
