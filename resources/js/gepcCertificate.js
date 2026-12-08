import {createSeatPicker} from './scholarshipSeatPicker.js';
import { initGepCertificateEditor } from './gepcCertificateEditor';
import { showAlert, showConfirm } from './helpers/sweet-alert2';
import { curveTitle } from './gepcCertificateTitle';

function applyFieldStyle(field) {
    field.style.left = `${field.dataset.gepcX}%`;
    field.style.top = `${field.dataset.gepcY}%`;
    field.style.width = `${field.dataset.gepcWidth}%`;
    if (!field.dataset.gepcFontKey) {
        if (field.dataset.gepcHeight) field.style.height = `${field.dataset.gepcHeight}%`;
        return;
    }
    field.style.fontFamily = field.dataset.gepcFontFamily;
    field.style.fontSize = `${field.dataset.gepcFontSize}pt`;
    field.style.color = field.dataset.gepcFontColor;
    field.style.textAlign = field.dataset.gepcAlign;
    field.style.fontWeight = field.dataset.gepcBold === '1' ? 'bold' : 'normal';
}

function fitText(root = document) {
    const context = document.createElement('canvas').getContext('2d');
    if (!context) return;
    root.querySelectorAll('[data-gepc-font-key]').forEach((field) => {
        if (field.isContentEditable) return;
        const size = Number(field.dataset.gepcFontSize);
        field.style.fontSize = `${size}pt`;
        const style = getComputedStyle(field);
        // Measure the unscaled printed field, using the widest line.
        const lines = [...field.querySelectorAll('.gepc-certificate-line')];
        const width = Math.max(0,...lines.map((line) => {
            const lineStyle = getComputedStyle(line);
            context.font = `${lineStyle.fontStyle} ${lineStyle.fontWeight} ${style.fontSize} ${style.fontFamily}`;
            return context.measureText(line.textContent).width;
        }));
        const available = field.clientWidth - 4;
        if (available > 0 && width > available) field.style.fontSize = `${size * available / width}pt`;
        if (field.dataset.gepcFontKey === 'title') curveTitle(field, context);
    });
}

async function loadFontsAndFit(root = document) {
    const families = new Set([...root.querySelectorAll('[data-gepc-font-key]')].map((field) => field.dataset.gepcFontFamily));
    // A failed font request should retain the browser's fallback font and print action.
    await Promise.allSettled([...families].map((family) => document.fonts.load(`12px ${family}`)));
    fitText(root);
}

function initGepCertificate() {
    const gepFilters=document.querySelector('[data-gepc-filters]');
    const gepPickers=new Map();
    const changedMultiple=new Set();
    gepFilters?.querySelectorAll('select').forEach(select=>{
        const isStudents=select.name==='student_ids[]';
        select.dataset.placeholder=select.multiple?(isStudents?'All students':'Select Academic Year / Terms'):select.options[0]?.textContent??'';
        const picker=createSeatPicker(select,{selectionCountLabel:select.multiple?(isStudents?'students selected':'terms selected'):null});
        gepPickers.set(select,picker);
        if(select.multiple)new MutationObserver(()=>{
            if(changedMultiple.has(select)&&picker.button.getAttribute('aria-expanded')==='false'){
                changedMultiple.delete(select);gepFilters.requestSubmit();
            }
        }).observe(picker.button,{attributes:true,attributeFilter:['aria-expanded']});
    });
    gepFilters?.addEventListener('change',event=>{
        const chain=['term_assignment_ids[]','campus_id','level_class','student_ids[]'],index=chain.indexOf(event.target.name);
        if(index<0)return;
        chain.slice(index+1).forEach(name=>{const select=gepFilters.elements[name];if(select.multiple)[...select.options].forEach(option=>option.selected=false);else select.value='';changedMultiple.delete(select);gepPickers.get(select).refresh();});
        if(event.target.multiple){
            changedMultiple.add(event.target);
            if(gepPickers.get(event.target).button.getAttribute('aria-expanded')==='false'){changedMultiple.delete(event.target);gepFilters.requestSubmit();}
        }else{changedMultiple.clear();gepFilters.requestSubmit();}
    });
    const assignForm=document.querySelector('[data-gepc-assign-numbers]');
    let assigning=false;
    assignForm?.addEventListener('submit',async event=>{
        event.preventDefault();if(assigning)return;
        const result=await showConfirm('Assign certificate numbers?',`Assign ${assignForm.dataset.count} missing numbers to confirmed graduates in the current report, ordered by Campus, Term, Level / Class, then English student name A-Z. Existing numbers will stay unchanged.`,'Assign Numbers');
        if(!result.isConfirmed)return;
        assigning=true;assignForm.querySelector('button').disabled=true;HTMLFormElement.prototype.submit.call(assignForm);
    });
    const filterForm = document.querySelector('.report-filter-form-gepc-certificate-wis')||gepFilters;
    const qrToggle = document.querySelector('[data-gepc-qr-toggle]');
    const syncQrPreview = () => {
        if (!qrToggle) return;
        document.querySelectorAll('[data-gepc-certificate-preview] [data-gepc-layout-key="qr"]').forEach((node) => {
            node.hidden = !qrToggle.checked;
        });
    };
    syncQrPreview();
    qrToggle?.addEventListener('change', () => {
        const value = qrToggle.checked ? '1' : '0';
        syncQrPreview();
        filterForm.querySelector('[data-gepc-qr-value]').value = value;
        document.querySelectorAll('input[name="certificate_show_qr"]').forEach(input=>{input.value=value;});
        document.querySelectorAll('.gepc-certificate-settings, [data-gepc-template-editor]').forEach((form) => {
            const input = form.querySelector('[name="certificate_show_qr"]');
            if (input) input.value = value;
        });
        const withQr = (address) => {
            const url = new URL(address, window.location.href);
            url.searchParams.set('certificate_show_qr', value);
            return url.toString();
        };
        window.history.replaceState(null, '', withQr(window.location.href));
        document.querySelectorAll('.report-print-link,.report-pdf-link').forEach(link=>{link.href=withQr(link.href);});
        document.querySelectorAll('.premium-pagination a[href],.pagination a[href]').forEach((link) => {
            if (link.getAttribute('href') !== '#') link.href = withQr(link.href);
        });
        document.querySelectorAll('[data-preview-page-size] option[data-url]').forEach((option) => { option.dataset.url = withQr(option.dataset.url); });
        document.querySelectorAll('#gepc-page-size option').forEach(option=>{option.value=withQr(option.value);});
        document.querySelectorAll('[data-preview-goto-url]').forEach((input) => { input.dataset.previewGotoUrl = withQr(input.dataset.previewGotoUrl); });
    });
    filterForm?.addEventListener('change', (event) => {
        const id = event.target.id;
        if (['reportAcademicYearValue', 'reportCampusValue', 'reportGradeClassValue'].includes(id)) {
            filterForm.querySelector('#reportCertificateStudentValue').value = '';
        }
        if (id === 'reportAcademicYearValue') filterForm.querySelector('#reportCampusValue').value = '';
        if (['reportAcademicYearValue', 'reportCampusValue'].includes(id)) filterForm.querySelector('#reportGradeClassValue').value = '';
    });
    const feedback = document.querySelector('[data-gepc-action-feedback="error"]') || document.querySelector('[data-gepc-action-feedback]');
    if (feedback) {
        showAlert({ type: feedback.dataset.gepcActionFeedback, title: feedback.dataset.gepcActionTitle, message: feedback.textContent.trim() });
        document.querySelectorAll('[data-gepc-action-feedback]').forEach((node) => { node.hidden = true; });
    }

    document.querySelectorAll('.gepc-certificate-settings, [data-gepc-template-editor]').forEach((form) => {
        let showingValidation = false;
        const notifyInvalid = (event) => {
            if (showingValidation) return;
            showingValidation = true;
            showAlert({ type: 'error', title: 'Check Required Fields', message: event.target.validationMessage })
                .finally(() => { showingValidation = false; });
        };
        // Settings inputs share the filter row and belong to this form via form="".
        [...form.elements].forEach((field) => field.addEventListener('invalid', notifyInvalid));
    });

    document.querySelectorAll('[data-gepc-layout-key]').forEach(applyFieldStyle);
    document.querySelectorAll('.gepc-screen-preview').forEach((preview) => {
        const page = preview.querySelector('.gepc-certificate-page');
        if (!page) return;
        const fitPage = () => { page.style.transform = `scale(${preview.clientWidth / page.offsetWidth})`; };
        new ResizeObserver(fitPage).observe(preview);
        fitPage();
    });

    initGepCertificateEditor({ applyFieldStyle, loadFontsAndFit });

    document.querySelectorAll('[data-gepc-print]').forEach((button) => {
        button.addEventListener('click', async () => {
            await loadFontsAndFit();
            window.print();
        });
    });
    document.querySelectorAll('[data-gepc-close]').forEach((button) => {
        button.addEventListener('click', () => window.close());
    });
    loadFontsAndFit();
    window.addEventListener('beforeprint', () => fitText());
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initGepCertificate);
else initGepCertificate();
