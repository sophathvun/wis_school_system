import { dropdownTextMatches } from './helpers/dropdownSearch.js';
﻿import * as bootstrap from "bootstrap";

import { setupBackToTop } from "./helpers/backToTop.js";

document.addEventListener("DOMContentLoaded", () => {
    setupBackToTop(document.querySelector("[data-back-to-top]"));
    const successMessage = document.querySelector("[data-access-success-message]")?.dataset.accessSuccessMessage;
    if (successMessage && window.Swal) {
        window.Swal.fire({
            icon: "success",
            title: successMessage,
            toast: true,
            position: "top-end",
            timer: 1800,
            timerProgressBar: true,
            showConfirmButton: false,
        });
    }

    document.querySelectorAll('[data-premium-role-picker]').forEach((select,index)=>{
        const picker=document.createElement('div');picker.className='access-role-picker';select.before(picker);picker.append(select);select.hidden=true;
        const toggle=document.createElement('button');toggle.type='button';toggle.className='access-role-picker-toggle';toggle.setAttribute('aria-expanded','false');
        const label=document.createElement('span'),chevron=document.createElement('i');chevron.className='ti ti-chevron-down';chevron.setAttribute('aria-hidden','true');toggle.append(label,chevron);picker.append(toggle);
        const floatingLabel=document.createElement('span');floatingLabel.className='access-role-picker-floating-label';floatingLabel.textContent=select.dataset.premiumRolePicker;toggle.prepend(floatingLabel);
        toggle.setAttribute('aria-label',select.dataset.premiumRolePicker);
        select.closest('.access-role-selectors>div')?.querySelector('.form-label')?.classList.add('visually-hidden');
        const menu=document.createElement('div');menu.className='access-role-picker-menu';menu.hidden=true;menu.id='accessRolePickerMenu'+index;toggle.setAttribute('aria-controls',menu.id);picker.append(menu);
        const heading=document.createElement('div');heading.className='access-role-picker-heading';heading.textContent=select.dataset.premiumRolePicker;menu.append(heading);
        const search=document.createElement('input');search.type='search';search.className='form-control';search.placeholder='Search '+(index===0?'roles':'departments');search.setAttribute('aria-label',search.placeholder);menu.append(search);
        const list=document.createElement('div');list.className='access-role-picker-options';menu.append(list);
        const empty=document.createElement('div');empty.className='text-secondary small p-3 text-center';empty.textContent='No matching items.';empty.hidden=true;menu.append(empty);
        const close=()=>{menu.hidden=true;toggle.setAttribute('aria-expanded','false');};
        const sync=()=>{label.textContent=select.selectedOptions[0]?.textContent.trim()||'';picker.classList.toggle('has-value',Boolean(label.textContent));list.querySelectorAll('button').forEach(button=>{const active=button.dataset.value===select.value;button.classList.toggle('is-selected',active);button.setAttribute('aria-pressed',String(active));});};
        for(const option of select.options){const button=document.createElement('button');button.type='button';button.textContent=option.textContent.trim();button.dataset.value=option.value;button.disabled=option.disabled;list.append(button);button.addEventListener('click',()=>{select.value=option.value;sync();close();toggle.focus();select.dispatchEvent(new Event('change',{bubbles:true}));});}
        toggle.addEventListener('click',()=>{const open=menu.hidden;document.querySelectorAll('.access-role-picker-menu').forEach(other=>{if(other!==menu){other.hidden=true;other.parentElement.querySelector('button').setAttribute('aria-expanded','false');}});menu.hidden=!open;toggle.setAttribute('aria-expanded',String(open));if(open)search.focus();});
        search.addEventListener('input',()=>{let visible=0;for(const button of list.children){button.hidden=!dropdownTextMatches(button.textContent.toLowerCase(), search.value.trim().toLowerCase());if(!button.hidden)visible++;}empty.hidden=visible>0;});
        picker.addEventListener('keydown',event=>{if(event.key==='Escape'){close();toggle.focus();}if(event.key==='ArrowDown'||event.key==='ArrowUp'){event.preventDefault();const choices=[search,...list.querySelectorAll('button:not([hidden]):not(:disabled)')];const current=choices.indexOf(document.activeElement);choices[(current+(event.key==='ArrowDown'?1:-1)+choices.length)%choices.length]?.focus();}});
        document.addEventListener('click',event=>{if(!picker.contains(event.target))close();});select.addEventListener('change',sync);sync();
    });

    const nav = document.querySelector(".card-tabs .nav-tabs");
    const content = document.querySelector(".card-tabs .tab-content");
    const departmentLink = nav?.querySelector(
        'a[href="#department-permissions-tab"]',
    )?.closest(".nav-item");
    const roleLink = nav?.querySelector('a[href="#role-permissions-tab"]')?.closest(".nav-item");
    const departmentPane = document.getElementById("department-permissions-tab");
    const rolePane = document.getElementById("role-permissions-tab");
    if (nav && departmentLink && roleLink) nav.insertBefore(departmentLink, roleLink);
    if (content && departmentPane && rolePane) content.insertBefore(departmentPane, rolePane);

    const activateTab = (tabId) => {
        const tabLink = nav?.querySelector(`a[href="#${tabId}"]`);
        if (!tabLink) return;
        bootstrap.Tab.getOrCreateInstance(tabLink).show();
    };

    const urlParams = new URLSearchParams(window.location.search);
    const hashTabId = window.location.hash ? window.location.hash.slice(1) : "";
    const queryTabId = urlParams.has("role_id")
        ? "role-permissions-tab"
        : urlParams.has("department_id")
          ? "department-permissions-tab"
          : ["permissionSortBy", "permissionSortDir", "permission_page", "permission_search"].some((name) =>
                urlParams.has(name),
            )
            ? "permission-list-tab"
            : "";
    const activeTabId = hashTabId || queryTabId;
    if (activeTabId) activateTab(activeTabId);

    const inherited = button => button?.dataset.permissionInherited === 'true';
    const unavailable = button => button?.disabled && !inherited(button);
    const setToggle = (button, active) => {
        if (!button) return;
        if (inherited(button)) active = true;
        button.classList.toggle("is-active", active);
        button.dataset.status = active ? "1" : "0";
        button.setAttribute("aria-pressed", String(active));
        button.querySelector(".status-toggle-label").textContent = active ? "ON" : "OFF";
        const input =
            button.querySelector('input[type="checkbox"]') ||
            button.closest("[data-permission-group]")?.querySelector(
                `[data-permission-input="${button.dataset.permissionId}"]`,
            );
        if (input) input.checked = active;
    };

    const missingDependency = (form,button) => {
        const codes=[button.dataset.requiresPermission,...(button.dataset.requiresPermissions?.split(',')||[])].filter(Boolean);
        return codes.some(code => {
            const parent=form.querySelector(`[data-permission-code="${code}"]`);
            return !parent || unavailable(parent) || parent.dataset.status!=='1';
        });
    };
    const refreshHierarchy = (form) => {
        form.querySelectorAll('[data-permission-toggle]').forEach(button => {
            button.disabled = inherited(button);
        });
        const fullAccess = form.querySelector("[data-full-access]");
        if (fullAccess?.dataset.status === "1") {
            form.querySelectorAll("[data-permission-toggle]:not([data-full-access])").forEach((button) =>
                setToggle(button, true),
            );
            form.querySelectorAll("[data-permission-toggle]:not([data-full-access])").forEach((button) => {
                button.disabled = true;
            });
            return;
        }
        form.querySelectorAll('[data-permission-toggle][data-permission-level="main"]').forEach((main) => {
            const mainOn = main.dataset.status === "1";
            form.querySelectorAll(`[data-parent-permission="${main.dataset.permissionId}"]`).forEach((child) => {
                const childButton = child.matches("button")
                    ? child
                    : child.querySelector("[data-permission-toggle]");
                if (!childButton) return;
                childButton.disabled = inherited(childButton) || !mainOn;
                if (!mainOn) setToggle(childButton, false);
            });
        });
        form.querySelectorAll('[data-permission-level="submenu"][data-requires-permission],[data-permission-level="submenu"][data-requires-permissions]').forEach((button) => {
            button.disabled = button.disabled || missingDependency(form,button);
            if (button.disabled) setToggle(button, false);
        });
        form.querySelectorAll('[data-permission-level="submenu"][data-requires-permission]').forEach((button) => {
            const parent = form.querySelector(`[data-permission-code="${button.dataset.requiresPermission}"]`);
            button.disabled = button.disabled || !parent || unavailable(parent) || parent.dataset.status !== '1';
            if (button.disabled) setToggle(button, false);
        });
        form.querySelectorAll('[data-permission-toggle][data-permission-level="submenu"]').forEach((submenu) => {
            const submenuOn = submenu.dataset.status === "1";
            form.querySelectorAll(`[data-action-parent="${submenu.dataset.permissionId}"]`).forEach((action) => {
                const actionButton = action.querySelector("[data-permission-toggle]");
                if (!actionButton) return;
                actionButton.disabled = inherited(actionButton) || !submenuOn || unavailable(submenu);
                if (!submenuOn || unavailable(submenu)) setToggle(actionButton, false);
            });
        });
        form.querySelectorAll('[data-requires-permission],[data-requires-permissions]').forEach((button) => {
            button.disabled = button.disabled || missingDependency(form,button);
            if (button.disabled) setToggle(button, false);
        });
    };

    const initPermissionForms = (scope=document) => {
        scope.querySelectorAll("[data-permission-form]").forEach((form) => {
            form.querySelectorAll("[data-permission-toggle]:not([data-full-access])").forEach((button) =>
                button.addEventListener("click", (event) => {
                    event.preventDefault();
                    if (button.disabled) return;
                    setToggle(button, button.dataset.status !== "1");
                    refreshHierarchy(form);
                }),
            );
            refreshHierarchy(form);
            const fullAccess = form.querySelector("[data-full-access]");
            fullAccess?.addEventListener("click", (event) => {
                event.preventDefault();
                const enabled = fullAccess.dataset.status !== "1";
                setToggle(fullAccess, enabled);
                form.querySelectorAll("[data-permission-toggle]:not([data-full-access])").forEach((button) => setToggle(button, enabled));
                refreshHierarchy(form);
            });
        });

    };
    initPermissionForms();

    // Collapse action lists on phones so large permission trees stay readable.
    const mobilePermissionQuery = window.matchMedia("(max-width: 767px)");
    const setupMobilePermissionModules = (scope=document) => {
        scope.querySelectorAll("[data-permission-module]").forEach((module) => {
            const header = module.querySelector("[data-permission-module-toggle]");
            if (!header || header.dataset.mobileReady === "1") return;
            header.dataset.mobileReady = "1";
            if (mobilePermissionQuery.matches) module.classList.add("is-collapsed");
            header.addEventListener("click", (event) => {
                if (event.target.closest("button")) return;
                module.classList.toggle("is-collapsed");
            });
        });
    };
    setupMobilePermissionModules();
    mobilePermissionQuery.addEventListener?.("change", () => setupMobilePermissionModules());

    document.querySelectorAll("[data-user-permissions-toggle]").forEach((button) =>
        button.addEventListener("click", async () => {
            const row = document.getElementById(button.dataset.userPermissionsToggle);
            if (!row) return;
            const hidden = row.classList.toggle("d-none");
            button.querySelector(".user-permissions-toggle-label").textContent = hidden ? "Show Permissions" : "Hide Permissions";
            button.querySelector("i").className = hidden ? "ti ti-chevron-down me-1" : "ti ti-chevron-up me-1";
            const editor=row.querySelector('[data-user-permission-editor]');
            if(hidden||!editor||editor.dataset.loaded==='true'||editor.dataset.loading==='true')return;
            editor.dataset.loading='true';editor.setAttribute('aria-busy','true');
            editor.innerHTML='<div class="p-4 text-secondary" role="status"><span class="spinner-border spinner-border-sm me-2"></span>Loading permissions...</div>';
            try{
                const response=await fetch(editor.dataset.editorUrl,{headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'}});
                if(!response.ok||response.redirected)throw new Error('Unable to load permissions. Please refresh and try again.');
                editor.innerHTML=await response.text();initPermissionForms(editor);setupMobilePermissionModules(editor);initPermissionSearch(editor);initCampusPickers(editor);
                editor.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(element=>new bootstrap.Tooltip(element));editor.dataset.loaded='true';
            }catch(error){editor.replaceChildren();const message=document.createElement('div');message.className='alert alert-danger m-3';message.textContent=error.message+' Close and reopen to retry.';editor.append(message);}
            finally{editor.dataset.loading='false';editor.removeAttribute('aria-busy');}

        }),
    );

    const initPermissionSearch = (scope=document) => {
        scope.querySelectorAll("[data-permission-module-search]").forEach((search) => {
            const form = search.closest("[data-permission-form]");
            if (!form) return;
            const collapsedBeforeSearch = new Map();
            search.addEventListener("input", () => {
                const term = search.value.toLowerCase().trim();
                form.querySelectorAll("[data-permission-group]").forEach((group) => {
                    const groupMatches = !term || dropdownTextMatches(group.dataset.permissionGroupLabel || "", term);
                    let visibleModules = 0;
                    group.querySelectorAll("[data-permission-module]").forEach((module) => {
                        const moduleMatches = groupMatches || !term || dropdownTextMatches(module.dataset.permissionModuleLabel || "", term);
                        const matches =
                            moduleMatches ||
                            dropdownTextMatches(module.textContent.toLowerCase(), term);
                        module.classList.toggle("d-none", !matches);
                        module.querySelectorAll('[data-permission-tab]').forEach(tab => {
                            const header = tab.firstElementChild;
                            const tabMatches = moduleMatches || dropdownTextMatches(header?.textContent.toLowerCase(), term);
                            let matchingActions = 0;
                            tab.querySelectorAll('.permission-action').forEach(action => {
                                if (action === header) return;
                                const actionMatches = tabMatches || dropdownTextMatches(action.textContent.toLowerCase(), term);
                                action.classList.toggle('d-none', !actionMatches);
                                if (actionMatches) matchingActions++;
                            });
                            tab.classList.toggle('d-none', !tabMatches && matchingActions === 0);
                        });
                        if (term) {
                            if (!collapsedBeforeSearch.has(module)) collapsedBeforeSearch.set(module, module.classList.contains("is-collapsed"));
                            if (matches) module.classList.remove("is-collapsed");
                        } else if (collapsedBeforeSearch.has(module)) {
                            module.classList.toggle("is-collapsed", collapsedBeforeSearch.get(module));
                            collapsedBeforeSearch.delete(module);
                        }
                        if (matches) visibleModules += 1;
                    });
                    group.closest(".col-md-6")?.classList.toggle("d-none", Boolean(term) && !groupMatches && visibleModules === 0);
                });
                form.querySelectorAll('[data-gep-permission-card]').forEach(card => {
                    const hasVisibleGroup = Array.from(card.querySelectorAll('[data-permission-group]')).some(group => !group.closest('.col-md-6')?.classList.contains('d-none'));
                    card.classList.toggle('d-none', !hasVisibleGroup);
                });
            });
        });

    };
    initPermissionSearch();

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => new bootstrap.Tooltip(element));

    const initCampusPickers = (scope=document) => {
        scope.querySelectorAll("[data-campus-picker]").forEach((picker) => {
            const toggle = picker.querySelector("[data-campus-picker-toggle]");
            const menu = picker.querySelector("[data-campus-picker-menu]");
            const search = picker.querySelector("[data-campus-picker-search]");
            const label = picker.querySelector("[data-campus-picker-label]");
            const updateLabel = () => {
                const selected = [...picker.querySelectorAll('input[type="checkbox"]:checked')]
                    .map((input) => input.closest("label")?.querySelector("span")?.textContent.trim())
                    .filter(Boolean);
                picker.classList.toggle("has-value", selected.length > 0);
                label.textContent = selected.join(", ");
            };
            toggle?.addEventListener("click", () => {
                const open = menu.classList.toggle("d-none");
                toggle.setAttribute("aria-expanded", String(!open));
                toggle.querySelector("i")?.classList.toggle("ti-chevron-up", !open);
                toggle.querySelector("i")?.classList.toggle("ti-chevron-down", open);
                if (!open) search?.focus();
            });
            search?.addEventListener("input", () => {
                const term = search.value.toLowerCase().trim();
                picker.querySelectorAll("[data-campus-name]").forEach((option) => {
                    option.classList.toggle("d-none", Boolean(term) && !dropdownTextMatches(option.dataset.campusName, term));
                });
            });
            picker.querySelectorAll('input[type="checkbox"]').forEach((input) => input.addEventListener("change", updateLabel));
            updateLabel();
        });

    };
    initCampusPickers();

    document.querySelectorAll("[data-department-picker]").forEach((picker) => {
        const toggle = picker.querySelector("[data-department-picker-toggle]"), menu = picker.querySelector("[data-department-picker-menu]"), search = picker.querySelector("[data-department-picker-search]"), value = picker.querySelector("[data-department-picker-value]"), label = picker.querySelector("[data-department-picker-label]");
        toggle?.addEventListener("click", () => { const open = menu.classList.toggle("d-none"); toggle.setAttribute("aria-expanded", String(!open)); if (!open) search?.focus(); });
        search?.addEventListener("input", () => {
            const term = search.value.toLowerCase().trim();let visible=0;
            picker.querySelectorAll("[data-department-id]").forEach((option) => {const match=!term||dropdownTextMatches(option.textContent.toLowerCase(), term);option.classList.toggle("d-none",!match);if(match)visible++;});
            picker.querySelector('[data-department-picker-empty]')?.classList.toggle('d-none',visible>0);
        });
        picker.addEventListener('keydown',event=>{if(event.key==='Escape'){menu.classList.add('d-none');toggle.setAttribute('aria-expanded','false');toggle.focus();}});
        document.addEventListener('click',event=>{if(!picker.contains(event.target)){menu.classList.add('d-none');toggle.setAttribute('aria-expanded','false');}});
        picker.querySelectorAll("[data-department-id]").forEach((option) => option.addEventListener("click", () => {
            value.value = option.dataset.departmentId;
            label.textContent = option.textContent.trim();
            menu.classList.add("d-none");
            const form = picker.closest("form");
            const tab = picker.closest(".tab-pane");
            if (form && tab?.id) {
                form.action = `${form.action.split("#")[0]}#${tab.id}`;
            }
            form?.submit();
        }));
    });

    document.addEventListener("click", (event) => {
        document.querySelectorAll("[data-campus-picker]").forEach((picker) => {
            if (picker.contains(event.target)) return;
            const menu = picker.querySelector("[data-campus-picker-menu]");
            const toggle = picker.querySelector("[data-campus-picker-toggle]");
            if (!menu?.classList.contains("d-none")) {
                menu.classList.add("d-none");
                toggle?.setAttribute("aria-expanded", "false");
                toggle?.querySelector("i")?.classList.replace("ti-chevron-up", "ti-chevron-down");
            }
        });
    });

    document.querySelectorAll("[data-access-auto-submit]").forEach((select) => {
        select.addEventListener("change", () => {
            const tab = select.closest(".tab-pane");
            if (tab?.id) {
                select.form.action = `${select.form.action.split("#")[0]}#${tab.id}`;
            }
            select.form?.submit();
        });
    });


    document.querySelectorAll("[data-access-live-search]").forEach((input) => {
        let timer;
        input.addEventListener("input", () => {
            clearTimeout(timer);
            timer = setTimeout(() => input.form?.requestSubmit(), 350);
        });
    });

    document.querySelectorAll("[data-access-delete-trigger]").forEach((button) => {
        button.addEventListener("click", () => {
            button.closest("span")?.querySelector("form")?.requestSubmit();
        });
    });

    const usersTable = document.querySelector("#users-list-tab table");
    const emails = JSON.parse(usersTable?.dataset.userEmails || "[]");
    if (usersTable && !usersTable.dataset.emailColumnRendered) {
        usersTable.dataset.emailColumnRendered = "1";
        const header = usersTable.querySelector("thead tr");
        const usernameHeader = header?.children[2];
        if (usernameHeader) {
            const emailHeader = document.createElement("th");
            emailHeader.textContent = "Email";
            header.insertBefore(emailHeader, usernameHeader.nextSibling);
        }
        let index = 0;
        usersTable.querySelectorAll("tbody tr").forEach((row) => {
            if (row.id) {
                row.querySelector("td[colspan]")?.setAttribute("colspan", "9");
                return;
            }
            if (row.children.length === 1) {
                row.children[0].setAttribute("colspan", "9");
                return;
            }
            const emailCell = document.createElement("td");
            emailCell.textContent = emails[index++] || "-";
            row.insertBefore(emailCell, row.children[3]);
        });
    }

    const roleHeader = [...(usersTable?.querySelector("thead tr")?.children || [])].find((cell) =>
        cell.textContent.trim() === "Roles",
    );
    if (usersTable && roleHeader) {
        const roleIndex = [...usersTable.querySelector("thead tr").children].indexOf(roleHeader);
        usersTable.querySelectorAll("tbody tr").forEach((row) => {
            if (row.children.length === 1 || row.id) return;
            const cell = row.children[roleIndex];
            if (cell) {
                cell.textContent =
                    [...new Set(cell.textContent.split(",").map((role) => role.trim()).filter(Boolean))].join(", ") || "-";
            }
        });
    }
});

