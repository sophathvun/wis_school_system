import {setupStorageSync} from './helpers/storageSync';
import {setupStorageCleanup} from './helpers/storageCleanup';
import {setupIdriveTest} from './helpers/idriveTest';
import {setupIdriveStorageUsage} from './helpers/idriveStorageUsage';

setupStorageSync();
setupStorageCleanup();
setupIdriveTest();
setupIdriveStorageUsage();

const usagePanel = document.querySelector('[data-storage-usage]');
if (usagePanel) {
    const button = usagePanel.querySelector('[data-storage-usage-refresh]');
    const status = usagePanel.querySelector('[data-storage-usage-status]');
    button.addEventListener('click', async () => {
        if (button.disabled) return;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        status.textContent = 'Calculating file usage… You can continue using this page.';
        try {
            const response = await fetch(usagePanel.dataset.usageUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
            });
            if (!response.ok || response.redirected) throw new Error('Unable to calculate file usage. Please try again.');
            const data = await response.json();
            if (!Number.isFinite(data.application_bytes) || !Number.isFinite(data.application_files)) throw new Error('Unable to read file usage. Please try again.');
            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
            let value = Math.max(0, data.application_bytes), unit = 0;
            while (value >= 1024 && unit < units.length - 1) {value /= 1024; unit++;}
            usagePanel.querySelector('[data-storage-usage-bytes]').textContent = `${value.toLocaleString(undefined, {minimumFractionDigits: unit ? 2 : 0, maximumFractionDigits: unit ? 2 : 0})} ${units[unit]}`;
            usagePanel.querySelector('[data-storage-usage-files]').textContent = `${data.application_files.toLocaleString()} files in storage/app`;
            status.textContent = `File usage last calculated: ${new Date(data.measured_at).toLocaleString(undefined, {timeZone: 'Asia/Phnom_Penh'})}`;
        } catch (error) {status.textContent = error.message;}
        finally {button.disabled = false; button.removeAttribute('aria-busy');}
    });
}

document.querySelectorAll("[data-database-backup-delete-form]").forEach((form) => {
    form.addEventListener("submit", async (event) => {
        if (form.dataset.confirmed === "true") return;

        event.preventDefault();

        const result = window.schoolShowConfirm
            ? await window.schoolShowConfirm(
                  "Delete Database Backup",
                  "Are you sure you want to delete this database backup file?",
                  "Delete",
                  "Cancel",
              )
            : { isConfirmed: confirm("Delete this database backup?") };

        if (!result.isConfirmed) return;

        form.dataset.confirmed = "true";
        form.submit();
    });
});
