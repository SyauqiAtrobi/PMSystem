import { initFilterChips } from '../filter-chips.js';
import { initFormControls } from '../form-controls.js';
import { initMobileToolbars } from '../mobile-toolbar.js';
import { closeModal, confirmAction, DataTable, initDropzones, initMoneyInputs, initPasswordToggles, initPhoneInputs, openModal, setMoney, setPhone } from '../app.js';
import { clearFieldErrors, formatRupiah, HttpError, request, submitForm, toast } from '../ajax-helpers.js';

/**
 * @param {string} id
 * @param {object} config
 * @returns {DataTable|null}
 */
export function table(id, config) {
    const root = document.getElementById(id);

    return root ? new DataTable(root, config) : null;
}

/**
 * Menangani submit form standar; method PUT/PATCH memakai _method pada FormData.
 *
 * @param {string} id
 * @param {{url?: string, onSuccess?: (payload:any)=>void, reset?: boolean}} [options]
 */
export function bindForm(id, options = {}) {
    const form = document.getElementById(id);

    if (!form) {
        return null;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const payload = await submitForm(form, {
            url: options.url ?? form.action,
            method: 'POST',
            onSuccess: (result) => options.onSuccess?.(result),
        });

        if (payload && options.reset !== false) {
            form.dataset.dirty = 'false';
        }
    });

    return form;
}

/**
 * Menjalankan aksi tulis dengan konfirmasi dan alasan opsional.
 *
 * @param {HTMLButtonElement|HTMLElement} trigger
 * @param {{url: string, method?: string, message: string, reason?: boolean, danger?: boolean, body?: Record<string, unknown>, onDone?: (payload:any)=>void, onError?: (error:any)=>void}} options
 */
export async function confirmRequest(trigger, options) {
    const answer = await confirmAction({
        message: options.message,
        danger: options.danger ?? true,
        requireReason: options.reason ?? false,
        acceptLabel: options.acceptLabel ?? 'Lanjutkan',
    });

    if (answer === null) {
        return null;
    }

    trigger.setAttribute('aria-disabled', 'true');

    try {
        const payload = await request(options.url, {
            method: options.method ?? 'PATCH',
            body: { ...(options.body ?? {}), ...(answer.reason ? { reason: answer.reason } : {}) },
        });

        toast(payload.message ?? 'Berhasil.', 'success');
        options.onDone?.(payload);

        return payload;
    } catch (error) {
        if (error instanceof HttpError) {
            options.onError?.(error);
            toast(error.message, 'error');

            const details = Object.values(error.errors ?? {}).flat().filter((message) => message !== error.message);

            if (details.length > 0) {
                toast(details.join(' '), 'warning');
            }
        }

        return null;
    } finally {
        trigger.removeAttribute('aria-disabled');
    }
}

/**
 * Memuat ulang satu bagian halaman dari server, sehingga izin dan angka selalu mengikuti kondisi terbaru.
 *
 * @param {string} selector
 */
export async function refreshSection(selector) {
    const response = await fetch(window.location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
    const fresh = response.ok
        ? new DOMParser().parseFromString(await response.text(), 'text/html').querySelector(selector)
        : null;

    if (!fresh) {
        toast('Data tersimpan, tetapi tampilan gagal diperbarui. Muat ulang halaman.', 'warning');
        return;
    }

    document.querySelector(selector).replaceWith(fresh);
    initMobileToolbars(fresh);
    initFilterChips(fresh);
    initFormControls(fresh);
    initMoneyInputs(fresh);
    initPhoneInputs(fresh);
    initDropzones(fresh);
}

/**
 * Tombol ber-atribut data-confirm-url. Opsi: data-method, data-message, data-accept, data-needs-reason, data-safe.
 *
 * @param {() => unknown} refresh
 */
export function initConfirmButtons(refresh) {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-confirm-url]');

        if (button) {
            confirmRequest(button, {
                url: button.dataset.confirmUrl,
                method: button.dataset.method ?? 'PATCH',
                message: button.dataset.message,
                reason: button.dataset.needsReason !== undefined,
                danger: button.dataset.safe === undefined,
                acceptLabel: button.dataset.accept,
                onDone: refresh,
                onError: refresh,
            });
        }
    });
}

/**
 * Form ber-atribut data-section-form pada halaman detail; bagian halaman dimuat ulang setelah berhasil.
 *
 * @param {() => Promise<void>} refresh
 */
export function initSectionForms(refresh) {
    document.addEventListener('submit', async (event) => {
        if (event.target.matches('[data-section-form]')) {
            event.preventDefault();
            await submitForm(event.target, { method: 'POST', onSuccess: refresh });
        }
    });
}

/**
 * Unggah (form ber-atribut data-attachment-form) dan hapus lampiran pada halaman detail.
 *
 * @param {() => Promise<void>} refresh
 */
export function initAttachments(refresh) {
    document.addEventListener('submit', async (event) => {
        if (event.target.matches('[data-attachment-form]')) {
            event.preventDefault();
            await submitForm(event.target, { method: 'POST', onSuccess: refresh });
        }
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-attachment-delete]');

        if (button) {
            confirmRequest(button, {
                url: `/attachments/${button.dataset.attachmentDelete}`,
                method: 'DELETE',
                message: 'Hapus dokumen ini? File tidak dapat dikembalikan.',
                acceptLabel: 'Hapus',
                onDone: refresh,
            });
        }
    });
}

/**
 * Tab dengan satu tabel per panel. Tabel dibuat saat tabnya pertama kali dibuka, dan hanya
 * tabel pada tab aktif yang menulis filternya ke URL.
 *
 * @param {Record<string, () => DataTable>} loaders
 * @returns {Record<string, DataTable>} Tabel yang sudah dibuka.
 */
export function initTabbedTables(loaders) {
    const opened = {};
    const open = (tab) => {
        Object.values(opened).forEach((list) => {
            list.config.syncUrl = false;
        });

        if (opened[tab]) {
            opened[tab].config.syncUrl = true;
            opened[tab].load();
        } else {
            opened[tab] = loaders[tab]();
        }
    };

    document.addEventListener('app:tab-changed', ({ detail }) => {
        document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.tabPanel !== detail.tab;
        });
        history.replaceState(null, '', `${window.location.pathname}?tab=${detail.tab}`);
        open(detail.tab);
    });

    open(document.querySelector('[data-tab-panel]:not([hidden])').dataset.tabPanel);

    return opened;
}

/**
 * Spoof method untuk form (PUT/PATCH/DELETE) melalui FormData.
 *
 * @param {HTMLFormElement} form
 * @param {string} method
 */
export function setMethod(form, method) {
    let input = form.querySelector('input[name="_method"]');

    if (method === 'POST') {
        input?.remove();
        return;
    }

    if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = '_method';
        form.appendChild(input);
    }

    input.value = method;
}

/**
 * @param {HTMLFormElement} form
 * @param {Record<string, unknown>} values
 */
export function fillForm(form, values) {
    Object.entries(values).forEach(([key, value]) => {
        const fields = form.querySelectorAll(`[name="${key}"], [name="${key}[]"]`);

        fields.forEach((field) => {
            if (field.type === 'checkbox') {
                field.checked = Array.isArray(value) ? value.map(String).includes(field.value) : Boolean(value);
            } else if (field.type === 'radio') {
                field.checked = String(field.value) === String(value);
            } else if (field.dataset.phoneValue !== undefined) {
                setPhone(field, value);
            } else if (field.dataset.moneyValue !== undefined) {
                setMoney(field.parentElement.querySelector('[data-money-input]'), value);
            } else if (field.multiple && Array.isArray(value)) {
                [...field.options].forEach((option) => {
                    option.selected = value.map(String).includes(option.value);
                });
            } else {
                field.value = value ?? '';
                field.dispatchEvent(new CustomEvent('app:sync'));
            }
        });
    });
}

/**
 * @param {HTMLFormElement} form
 */
export function resetForm(form) {
    form.reset();
    form.dataset.dirty = 'false';
    form.querySelectorAll('[data-form-control]').forEach((control) => control.dispatchEvent(new CustomEvent('app:reset')));
    form.querySelectorAll('[data-money-input]').forEach((input) => {
        input.value = '';
        input.parentElement.querySelector('[data-money-value]').value = '';
    });
    clearFieldErrors(form);
}

/**
 * @param {string} selector
 * @param {string} html
 */
export function html(selector, html) {
    const element = document.querySelector(selector);

    if (element) {
        element.innerHTML = html;
    }
}

export { closeModal, formatRupiah, HttpError, openModal, request, submitForm, toast, initMoneyInputs, initPasswordToggles, initDropzones };
