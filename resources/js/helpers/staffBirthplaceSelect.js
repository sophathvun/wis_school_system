import {bindDropdownSearch, dropdownOptionMatches} from './dropdownSearch.js';

export function setupStaffLocationSelect(form, select, kind) {
    const field = select.closest('.staff-form-field');
    const multiple = select.multiple;
    const label = field.querySelector('.form-label');
    const {labelId,optionsId,locationLabel} = typeof kind === 'object' ? kind : {
        country: {labelId:'staffBirthCountryLabel',optionsId:'staffBirthCountryOptions',locationLabel:'Country'},
        province: {labelId:'staffBirthplaceLabel',optionsId:'staffBirthplaceOptions',locationLabel:'Province / City'},
        nationality: {labelId:'staffNationalityLabel',optionsId:'staffNationalityOptions',locationLabel:'Nationality'},
        marital: {labelId:'staffMaritalStatusLabel',optionsId:'staffMaritalStatusOptions',locationLabel:'Marital Status'},
    }[kind];
    label.id = labelId;
    const combo = document.createElement('div');
    combo.className = 'location-combobox staff-birthplace-combobox';
    if (kind === 'nationality') combo.classList.add('staff-nationality-combobox');
    if (kind === 'marital') combo.classList.add('staff-marital-status-combobox');
    combo.innerHTML = `<button type="button" class="location-combobox-toggle" aria-labelledby="${labelId}" aria-haspopup="listbox" aria-expanded="false" aria-controls="${optionsId}"><span class="location-combobox-selected"></span><i class="ti ti-chevron-down" aria-hidden="true"></i></button><div class="location-combobox-menu d-none"><input type="search" class="form-control location-combobox-search" placeholder="Search ${locationLabel}" aria-label="Search ${locationLabel}" data-search-normalized="true"><div class="location-combobox-results" id="${optionsId}" role="listbox" aria-labelledby="${labelId}"></div></div>`;
    select.after(combo);
    select.classList.add('d-none');
    const toggle = combo.querySelector('button');
    toggle.id = select.id+'-toggle';
    label.htmlFor = toggle.id;
    if (select.hasAttribute('aria-invalid')) toggle.setAttribute('aria-invalid',select.getAttribute('aria-invalid'));
    if (select.hasAttribute('aria-describedby')) toggle.setAttribute('aria-describedby',select.getAttribute('aria-describedby'));
    const selected = combo.querySelector('.location-combobox-selected');
    const menu = combo.querySelector('.location-combobox-menu');
    const search = combo.querySelector('input');
    const results = combo.querySelector('.location-combobox-results');
    const popover = typeof kind === 'object' && kind.popover === true && typeof menu.showPopover === 'function';
    if(popover)menu.setAttribute('popover','manual');
    const positionMenu = () => {
        if(!popover||menu.classList.contains('d-none'))return;
        const rect=toggle.getBoundingClientRect(),gap=6,viewport=window.innerHeight;
        Object.assign(menu.style,{position:'fixed',inset:'auto',margin:'0',width:`${rect.width}px`,left:`${Math.max(8,Math.min(rect.left,window.innerWidth-rect.width-8))}px`});
        const below=viewport-rect.bottom-gap-8,above=rect.top-gap-8;
        const desired=Math.min(480,search.offsetHeight+results.scrollHeight+28);
        const upward=below<desired&&above>below,available=Math.max(100,upward?above:below);
        menu.style.maxHeight=`${available}px`;
        results.style.maxHeight=`${Math.max(50,available-search.offsetHeight-28)}px`;
        menu.style.top=`${upward?Math.max(8,rect.top-gap-menu.offsetHeight):rect.bottom+gap}px`;
    };
    if (multiple) results.setAttribute('aria-multiselectable','true');
    const textFor = (option,inMenu=false) => {
        if(option?.dataset.student&&inMenu){
            const row=document.createElement('span');row.className='support-report-student-option';
            const avatar=document.createElement('span');avatar.className='support-report-student-result-photo';
            const fallback=()=>{const icon=document.createElement('i');icon.className='ti ti-user';icon.setAttribute('aria-hidden','true');avatar.replaceChildren(icon);};fallback();
            if(option.dataset.studentPhoto){const photo=document.createElement('img');photo.src=option.dataset.studentPhoto;photo.alt='';photo.loading='lazy';photo.addEventListener('error',fallback,{once:true});avatar.replaceChildren(photo);}
            const info=document.createElement('span');info.className='support-report-student-result-info';
            for(const [key,tag,lang] of [['studentCode','small',''],['studentKh','strong','km'],['studentEn','span','en']]){
                const line=document.createElement(tag);line.textContent=option.dataset[key]||'—';if(lang)line.lang=lang;info.append(line);
            }
            row.append(avatar,info);return row;
        }
        if(option?.dataset.person){
            const row=document.createElement('span');row.className='sr-staff-option';
            const avatar=document.createElement('span');avatar.className='sr-staff-option-avatar';
            const fallback=()=>{const icon=document.createElement('i');icon.className=option.dataset.person==='homeroom'?'ti ti-school':'ti ti-user';icon.setAttribute('aria-hidden','true');avatar.replaceChildren(icon);};
            fallback();
            if(option.dataset.photo){const photo=document.createElement('img');photo.src=option.dataset.photo;photo.alt='';photo.loading='lazy';photo.addEventListener('error',fallback,{once:true});avatar.replaceChildren(photo);}
            const details=document.createElement('span');details.className='sr-staff-option-details';
            if(option.dataset.person==='homeroom')details.textContent='Homeroom Teacher';
            else for(const [key,tag] of [['kh','strong'],['en','span'],['position','small']]){
                const line=document.createElement(tag);line.textContent=option.dataset[key]||(key==='position'?'Position not recorded':key==='kh'?'Khmer name not recorded':'English name not recorded');if(key==='kh')line.lang='km';details.append(line);
            }
            row.append(avatar,details);return row;
        }
        const text = document.createElement('span');
        text.className = 'staff-birth-location-text';
        for (const [language, tag] of [['kh','span'],['en','small']]) {
            if (!option?.dataset[language]) continue;
            const line = document.createElement(tag);
            line.className = language === 'kh' ? 'location-combobox-khmer staff-khmer' : 'location-combobox-english';
            line.textContent = option.dataset[language];
            text.appendChild(line);
        }
        if (!text.childNodes.length) text.textContent = option?.textContent || '';
        if (!option?.dataset.flag) return text;
        const flagged = document.createElement('span');
        flagged.className = 'staff-birth-country-label';
        const flag = document.createElement('img');
        flag.className = 'location-flag';
        flag.alt = '';
        flag.src = option.dataset.flag;
        flagged.append(flag,text);
        return flagged;
    };
    const render = () => {
        const term = search.value.trim().toLowerCase();
        results.replaceChildren();
        [...select.options].forEach((option,index) => {
            if (option.hidden || option.disabled) return;
            if (!dropdownOptionMatches(option, term)) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `location-combobox-option${option.selected ? ' is-selected' : ''}`;
            button.setAttribute('role','option');
            button.setAttribute('aria-selected',String(option.selected));
            button.dataset.index = index;
            if (multiple) {
                button.classList.add('staff-multi-campus-option');
                const check = document.createElement('i');
                check.className = option.selected ? 'ti ti-checkbox' : 'ti ti-square';
                check.setAttribute('aria-hidden','true');
                button.appendChild(check);
                button.disabled = option.dataset.locked === 'true';
            }
            if (option.dataset.student || option.dataset.person || option.dataset.en || option.dataset.kh) button.appendChild(textFor(option,true));
            else button.appendChild(document.createTextNode(option.textContent || `Clear ${locationLabel}`));
            if (multiple && option.dataset.locked === 'true') {
                const badge = document.createElement('small');
                badge.className = 'badge bg-primary-lt ms-auto';
                badge.textContent = 'Primary';
                button.appendChild(badge);
            }
            results.appendChild(button);
        });
        if (!results.children.length) {
            const empty = document.createElement('div');
            empty.className = 'text-secondary px-2 py-2';
            empty.textContent = 'No options found';
            results.appendChild(empty);
        }
    };
    const sync = () => {
        const option = select.selectedOptions[0];
        if (multiple) selected.textContent = [...select.selectedOptions].map(item => item.dataset.en || item.textContent).join(', ');
        else selected.replaceChildren(textFor(option));
        field.classList.toggle('has-value', multiple ? select.selectedOptions.length > 0 : Boolean(option?.dataset.en || option?.dataset.kh || option?.textContent));
        const fields = kind === 'nationality' ? [['en','nationality'],['kh','nationality_kh']] : kind === 'province' ? [['en','place_of_birth_en'],['kh','place_of_birth_kh']] : [];
        for (const [language,name] of fields) {
            const input = form.elements.namedItem(name);
            if (!input) continue;
            input.value = option?.dataset[language] || '';
            input.dispatchEvent(new Event('input',{bubbles:true}));
        }
        render();
    };
    const close = () => { if(popover&&menu.matches(':popover-open'))menu.hidePopover();combo.classList.remove('is-open'); menu.classList.add('d-none'); toggle.setAttribute('aria-expanded','false'); };
    const open = () => {
        combo.classList.add('is-open'); menu.classList.remove('d-none'); toggle.setAttribute('aria-expanded','true');
        search.value = ''; render();
        if(popover){menu.showPopover();positionMenu();}
        search.focus();
    };
    toggle.addEventListener('click', () => menu.classList.contains('d-none') ? open() : close());
    bindDropdownSearch(search,render);
    results.addEventListener('click', event => {
        const button = event.target.closest('[data-index]');
        if (!button) return;
        const index = Number(button.dataset.index);
        if (multiple) {
            const option = select.options[index];
            if (option.dataset.locked === 'true') return;
            option.selected = !option.selected;
        } else select.selectedIndex = index;
        select.dispatchEvent(new Event('change',{bubbles:true}));
        if (multiple) results.querySelector(`[data-index="${index}"]`)?.focus();
        else { close(); toggle.focus(); }
    });
    combo.addEventListener('keydown', event => {
        if (event.isComposing || event.keyCode === 229) return;
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(); toggle.focus(); return; }
        if (!['ArrowDown','ArrowUp','Home','End'].includes(event.key)) return;
        if (event.target === search && ['Home','End'].includes(event.key)) return;
        event.preventDefault(); event.stopPropagation();
        if (menu.classList.contains('d-none')) open();
        const options = [...results.querySelectorAll('[data-index]:not(:disabled)')];
        if (!options.length) return;
        const index = options.indexOf(document.activeElement);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? options.length - 1 : index < 0 ? (event.key === 'ArrowUp' ? options.length - 1 : 0) : (index + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
        options[next].focus();
    });
    select.addEventListener('change',sync);
    form.addEventListener('reset', () => window.setTimeout(sync,0));
    document.addEventListener('click',event => { if (!event.composedPath().includes(combo)) close(); });
    // Clicking a native scrollbar can focus the modal itself through Bootstrap's
    // focus trap. Keep the picker open for the entire pointer interaction.
    let interactingWithMenu = false;
    document.addEventListener('pointerdown',event => { interactingWithMenu = menu.contains(event.target); },true);
    const releaseMenuPointer = () => { interactingWithMenu = false; };
    document.addEventListener('pointerup',() => window.setTimeout(releaseMenuPointer,0),true);
    document.addEventListener('pointercancel',releaseMenuPointer,true);
    document.addEventListener('keydown',releaseMenuPointer,true);
    document.addEventListener('focusin',event => {
        if (!interactingWithMenu && !combo.contains(event.target)) close();
    });
    form.closest('.modal')?.addEventListener('hide.bs.modal',close);
    if(popover){
        window.addEventListener('resize',positionMenu);
        document.addEventListener('scroll',event=>{if(!menu.contains(event.target))positionMenu();},true);
    }
    sync();
    return { close, sync, toggle };
}

export function setupStaffBirthplaceSelect(form) {
    const province = form.querySelector('[data-staff-birth-province]');
    if (!province) return;
    const country = form.querySelector('[data-staff-birth-country]');
    const countryUi = country && setupStaffLocationSelect(form,country,'country');
    const provinceUi = setupStaffLocationSelect(form,province,'province');
    if (!country) return;
    let previousCountry = country.value;
    const filterProvinces = preserve => {
        for (const option of province.options) {
            option.hidden = option.disabled = option.dataset.country !== undefined && option.dataset.country !== country.value;
        }
        if (!preserve || province.selectedOptions[0]?.disabled) province.selectedIndex = 0;
        province.dispatchEvent(new Event('change',{bubbles:true}));
        provinceUi.close();
    };
    country.addEventListener('change', () => {
        filterProvinces(country.value === previousCountry);
        previousCountry = country.value;
    });
    form.addEventListener('reset', () => window.setTimeout(() => {
        previousCountry = country.value;
        filterProvinces(true);
        countryUi.sync();
    },0));
    filterProvinces(true);
}

export function setupStaffNationalitySelect(form) {
    const select = form.querySelector('[data-staff-nationality]');
    if (select) setupStaffLocationSelect(form,select,'nationality');
}

export function setupStaffMaritalStatusSelect(form) {
    const select = form.querySelector('[data-staff-marital-status]');
    if (select) setupStaffLocationSelect(form,select,'marital');
}
