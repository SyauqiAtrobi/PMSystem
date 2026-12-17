import { appUrl, escapeHtml, formatNumber, HttpError, request, setLoading } from './ajax-helpers';
import './mobile-toolbar.js';
import './filter-chips.js';
import './form-controls.js';
import './keyboard.js';

const hasChartCanvas = document.querySelector('[data-chart]') !== null;

if (hasChartCanvas) {
    import('./charts.js')
        .then(({ initCharts }) => {
            initCharts();
        })
        .catch((error) => {
            console.error('Modul grafik gagal dimuat.', error);
        });
}

/* ------------------------------------------------------------------ Toast */

function renderToast({ message, tone = 'success' }) {
    const region = document.getElementById('toast-region');

    if (!region) {
        return;
    }

    const icons = {
        success: 'fa-circle-check',
        error: 'fa-circle-exclamation',
        warning: 'fa-triangle-exclamation',
        info: 'fa-circle-info',
    };

    const node = document.createElement('div');
    node.className = 'toast';
    node.dataset.tone = tone;
    node.innerHTML = `<i class="fa-solid ${icons[tone] ?? icons.info} mt-0.5" aria-hidden="true"></i><p class="flex-1">${escapeHtml(message)}</p>`;

    const lifetime = 4000;
    let timer = null;
    let endsAt = 0;

    const dismiss = () => {
        if (node.dataset.leaving === 'true') {
            return;
        }

        node.dataset.leaving = 'true';
        node.addEventListener('animationend', () => node.remove(), { once: true });
        // Cadangan bila animasi keluar tidak berjalan (tab tersembunyi atau gerak dikurangi).
        setTimeout(() => node.remove(), 400);
    };

    const schedule = (ms) => {
        clearTimeout(timer);
        endsAt = Date.now() + ms;
        timer = setTimeout(dismiss, ms);
    };

    schedule(lifetime);

    node.style.setProperty('--toast-life', lifetime + 'ms');
    node.addEventListener('mouseenter', () => {
        clearTimeout(timer);
        endsAt -= Date.now();
    });
    node.addEventListener('mouseleave', () => schedule(Math.max(endsAt, 800)));
    node.addEventListener('click', dismiss);
    // Animasi masuk hanya sekali, walau region popover dibuka ulang oleh toast berikutnya.
    node.addEventListener('animationend', (event) => {
        if (event.animationName === 'toast-in') {
            node.dataset.entered = 'true';
        }
    });

    region.appendChild(node);

    // Dialog modal berada di top layer. Popover dibuka ulang agar toast selalu di atasnya.
    if (region.showPopover) {
        if (region.matches(':popover-open')) {
            region.hidePopover();
        }

        region.showPopover();
    }
}

// Satu pendengar saja, walau modul ini termuat dua kali (HMR Vite) agar toast tidak ganda.
if (!window.__appToastBound) {
    window.__appToastBound = true;
    window.addEventListener('app:toast', (event) => window.__appRenderToast(event.detail));
}

window.__appRenderToast = renderToast;

/* --------------------------------------------------------------- Dialogs */

let lastTrigger = null;
let confirmResolver = null;

export function openModal(id, trigger = null) {
    const dialog = document.getElementById(id);

    if (!dialog) {
        return null;
    }

    lastTrigger = trigger ?? document.activeElement;
    dialog.showModal();

    // Di ponsel keyboard tidak boleh muncul sendiri saat dialog dibuka; pengguna memilih kolom yang ingin diisi.
    if (!window.matchMedia('(width < 768px)').matches) {
        dialog.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
    }

    return dialog;
}

export function closeModal(id) {
    const dialog = document.getElementById(id);

    if (dialog?.open) {
        dialog.close();
    }
}

function isDirty(dialog) {
    const form = dialog.querySelector('form[data-dirty-guard]');

    if (!form) {
        return false;
    }

    return form.dataset.dirty === 'true';
}

export function confirmAction({ message, danger = true, requireReason = false, acceptLabel = 'Lanjutkan', title = null }) {
    const dialog = document.getElementById('confirm-dialog');

    if (!dialog) {
        return Promise.resolve(null);
    }

    dialog.querySelector('[data-confirm-title]').textContent = title ?? (danger ? 'Yakin ingin melanjutkan?' : 'Konfirmasi tindakan');
    dialog.querySelector('[data-confirm-message]').textContent = message;
    const icon = dialog.querySelector('[data-confirm-icon]');
    icon.dataset.tone = danger ? 'danger' : 'brand';
    icon.querySelector('i').className = danger ? 'fa-solid fa-triangle-exclamation' : 'fa-solid fa-circle-question';
    const reasonWrap = dialog.querySelector('[data-confirm-reason-wrap]');
    const reason = dialog.querySelector('[data-confirm-reason]');
    const accept = dialog.querySelector('[data-confirm-accept]');

    reasonWrap.hidden = !requireReason;
    reason.value = '';
    reason.required = requireReason;
    accept.className = danger ? 'btn btn-danger' : 'btn btn-primary';
    accept.querySelector('[data-label]').textContent = acceptLabel;

    dialog.showModal();
    (requireReason ? reason : accept).focus();

    return new Promise((resolve) => {
        confirmResolver = resolve;
    });
}

/**
 * Menutup dialog lewat Escape, latar, atau tombol. Diabaikan saat menyimpan; form yang berubah meminta konfirmasi.
 *
 * @param {HTMLDialogElement|null} dialog
 */
function requestClose(dialog) {
    if (!dialog || dialog.querySelector('[data-loading="true"]')) {
        return;
    }

    if (dialog.id === 'confirm-dialog') {
        settleConfirm(null);
        return;
    }

    if (isDirty(dialog)) {
        confirmAction({ title: 'Buang perubahan?', message: 'Perubahan belum disimpan. Tutup formulir?', acceptLabel: 'Tutup' }).then(
            (ok) => ok && dialog.close(),
        );
        return;
    }

    dialog.close();
}

function settleConfirm(value) {
    const dialog = document.getElementById('confirm-dialog');

    if (dialog?.open) {
        dialog.close();
    }

    confirmResolver?.(value);
    confirmResolver = null;
}

/* ------------------------------------------------------------- Dialog wiring */

document.addEventListener('click', (event) => {
    const openTrigger = event.target.closest('[data-modal-open]');

    if (openTrigger) {
        event.preventDefault();
        openModal(openTrigger.dataset.modalOpen, openTrigger);
        return;
    }

    const closeTrigger = event.target.closest('[data-modal-close]');

    if (closeTrigger) {
        requestClose(closeTrigger.closest('dialog'));
        return;
    }

    if (event.target.closest('[data-confirm-accept]')) {
        const dialog = document.getElementById('confirm-dialog');
        const requireReason = !dialog.querySelector('[data-confirm-reason-wrap]').hidden;
        const reason = dialog.querySelector('[data-confirm-reason]').value.trim();

        if (requireReason && reason === '') {
            dialog.querySelector('[data-confirm-reason]').focus();
            return;
        }

        settleConfirm({ reason });
        return;
    }

    const dialog = event.target.closest('dialog');

    if (dialog && event.target === dialog) {
        requestClose(dialog);
    }
});

document.addEventListener('close', (event) => {
    if (event.target instanceof HTMLDialogElement) {
        if (event.target.dataset.formWasDirty === 'true') {
            const form = event.target.querySelector('form[data-dirty-guard]');
            if (form) {
                form.dataset.dirty = 'false';
            }
            event.target.dataset.formWasDirty = 'false';
        }

        if (lastTrigger instanceof HTMLElement && document.contains(lastTrigger)) {
            lastTrigger.focus();
        }
    }
}, true);

document.addEventListener('input', (event) => {
    const form = event.target.closest('form[data-dirty-guard]');

    if (form) {
        form.dataset.dirty = 'true';
        form.closest('dialog')?.setAttribute('data-form-was-dirty', 'true');
    }
});

document.addEventListener('cancel', (event) => {
    if (event.target instanceof HTMLDialogElement) {
        event.preventDefault();
        requestClose(event.target);
    }
}, true);

/* ------------------------------------------------------------ Money input */

/**
 * Teks ketikan atau tempelan memakai format Indonesia: titik ribuan, koma desimal.
 * Titik yang diikuti satu atau dua angka di akhir dibaca sebagai desimal.
 *
 * @param {string} text
 * @returns {string} angka mentah, misalnya 1500000 atau 1500.5
 */
function parseMoney(text) {
    const clean = text.replace(/[^\d.,]/g, '').replace(/\.(\d{1,2})$/, (match, decimals, offset, whole) =>
        whole.includes(',') || whole.indexOf('.') !== offset ? match : `,${decimals}`,
    );
    const comma = clean.indexOf(',');
    const whole = (comma < 0 ? clean : clean.slice(0, comma)).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const decimals = comma < 0 ? '' : clean.slice(comma + 1).replace(/\D/g, '').slice(0, 2);

    return whole === '' && decimals === '' ? '' : `${whole || '0'}${decimals === '' ? '' : `.${decimals}`}`;
}

/**
 * @param {string} raw
 * @returns {string}
 */
function displayMoney(raw) {
    if (raw === '') {
        return '';
    }

    const [whole, decimals] = raw.split('.');

    return `Rp${whole.replace(/\B(?=(\d{3})+$)/g, '.')}${decimals && Number(decimals) > 0 ? `,${decimals}` : ''}`;
}

/**
 * Mengisi input nominal dari angka server, misalnya "100000.00".
 *
 * @param {HTMLInputElement} input
 * @param {string|number|null|undefined} value
 */
export function setMoney(input, value) {
    const raw = value === null || value === undefined || value === '' ? '' : String(Number(value));
    input.value = displayMoney(raw);
    input.parentElement.querySelector('[data-money-value]').value = raw;
}

export function initMoneyInputs(root = document) {
    root.querySelectorAll('[data-money-input]').forEach((input) => {
        if (input.dataset.ready === 'true') {
            return;
        }

        input.dataset.ready = 'true';
        const hidden = input.parentElement.querySelector('[data-money-value]');
        setMoney(input, input.dataset.value);

        input.addEventListener('input', () => {
            const digitsAfterCaret = input.value.slice(input.selectionStart ?? input.value.length).replace(/[^\d,]/g, '').length;
            const typingDecimal = /,$/.test(input.value);
            hidden.value = typingDecimal || /,\d*$/.test(input.value) || !/^Rp[\d.]*$/.test(input.value)
                ? parseMoney(input.value)
                : input.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            input.value = `${displayMoney(hidden.value)}${typingDecimal ? ',' : ''}`;

            let caret = input.value.length;

            for (let left = digitsAfterCaret; left > 0 && caret > 0; caret -= 1) {
                left -= /[\d,]/.test(input.value[caret - 1]) ? 1 : 0;
            }

            input.setSelectionRange(caret, caret);
        });
        input.form?.addEventListener('reset', () => setMoney(input, ''));
    });
}

/* ----------------------------------------------------------- Phone input */

/**
 * Mengisi input telepon dari nomor E.164 server, misalnya "+6281234567890".
 *
 * @param {HTMLInputElement} hidden
 * @param {string|null|undefined} value
 */
export function setPhone(hidden, value) {
    const row = hidden.closest('[data-phone-row]');
    const select = row.querySelector('[data-phone-country]');
    const input = row.querySelector('[data-phone-input]');
    const text = String(value ?? '');
    const codes = [...select.options].map((option) => option.value).sort((a, b) => b.length - a.length);
    const code = text.startsWith('+') ? codes.find((item) => text.slice(1).startsWith(item)) : undefined;

    select.value = code ?? '62';
    select.dispatchEvent(new CustomEvent('app:sync'));
    input.value = code ? text.slice(code.length + 1) : text;
    hidden.value = text;
}

export function initPhoneInputs(root = document) {
    root.querySelectorAll('[data-phone-input]').forEach((input) => {
        if (input.dataset.ready === 'true') {
            return;
        }

        input.dataset.ready = 'true';
        const row = input.closest('[data-phone-row]');
        const select = row.querySelector('[data-phone-country]');
        const hidden = row.querySelector('[data-phone-value]');

        const compose = () => {
            let local = input.value.replace(/\D/g, '').replace(/^0+/, '');

            if (select.value === '62' && local.startsWith('62')) {
                local = local.slice(2).replace(/^0+/, '');
            }

            hidden.value = local === '' ? '' : `+${select.value}${local}`;
        };

        input.addEventListener('input', compose);
        select.addEventListener('change', compose);
    });
}

/* ------------------------------------------------------- Password toggle */

export function initPasswordToggles(root = document) {
    root.querySelectorAll('[data-password-toggle]').forEach((button) => {
        if (button.dataset.ready === 'true') {
            return;
        }

        button.dataset.ready = 'true';

        const input = document.getElementById(button.getAttribute('aria-controls'));
        const toggle = (show) => {
            const { selectionStart, selectionEnd } = input;

            input.type = show ? 'text' : 'password';
            input.setSelectionRange(selectionStart, selectionEnd);
            button.setAttribute('aria-pressed', show ? 'true' : 'false');
            button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
            button.querySelector('i').className = `fa-solid ${show ? 'fa-eye-slash' : 'fa-eye'}`;
        };

        button.addEventListener('click', () => toggle(input.type === 'password'));
        input.form?.addEventListener('submit', () => toggle(false));
    });
}

/* -------------------------------------------------------------- Dropzone */

export function initDropzones(root = document) {
    root.querySelectorAll('[data-dropzone]').forEach((zone) => {
        if (zone.dataset.ready === 'true') {
            return;
        }

        zone.dataset.ready = 'true';
        const input = zone.querySelector('[data-dropzone-input]');
        const label = zone.querySelector('[data-dropzone-label]');
        const list = zone.querySelector('[data-dropzone-list]');
        const camera = zone.querySelector('[data-dropzone-camera]');
        const maxBytes = Number(zone.dataset.maxMb ?? 5) * 1024 * 1024;
        const accepted = (zone.dataset.accept ?? '').split(',').map((item) => item.trim()).filter(Boolean);
        const previews = [];

        const releasePreviews = () => previews.splice(0).forEach((url) => URL.revokeObjectURL(url));

        const showError = (message) => {
            list.innerHTML = `<li class="text-danger" role="alert">${escapeHtml(message)}</li>`;
        };

        const setFiles = (files) => {
            const transfer = new DataTransfer();
            [...files].forEach((file) => transfer.items.add(file));
            input.files = transfer.files;
        };

        const render = () => {
            releasePreviews();
            list.innerHTML = '';

            [...input.files].forEach((file, index) => {
                const url = URL.createObjectURL(file);
                previews.push(url);

                const item = document.createElement('li');
                item.className = 'flex items-center justify-between gap-2 rounded border border-line px-2 py-1';

                const isPdf = file.type === 'application/pdf';
                const preview = file.type.startsWith('image/')
                    ? `<img src="${url}" alt="Pratinjau ${escapeHtml(file.name)}" class="size-12 rounded object-cover">`
                    : '<i class="fa-solid fa-file-pdf text-muted" aria-hidden="true"></i>';
                const open = isPdf
                    ? `<a href="${url}" target="_blank" rel="noopener" class="link-action">Lihat</a>`
                    : '';
                item.innerHTML = `${preview}<span class="min-w-0 flex-1 truncate">${escapeHtml(file.name)}</span>
                    <span>${formatNumber(Math.ceil(file.size / 1024))} KB</span>${open}
                    <button type="button" class="btn btn-ghost btn-sm" data-dropzone-remove="${index}"
                        aria-label="Hapus ${escapeHtml(file.name)}">Hapus</button>`;
                list.appendChild(item);
            });
        };

        const problem = (file) => {
            if (file.size > maxBytes) {
                return `${file.name}: ukuran melebihi ${zone.dataset.maxMb} MB.`;
            }

            const name = file.name.toLowerCase();
            const typeOk = accepted.some((rule) => {
                if (rule.startsWith('.')) {
                    return name.endsWith(rule);
                }

                return rule.endsWith('/*') ? file.type.startsWith(rule.slice(0, -1)) : file.type === rule;
            });

            return accepted.length > 0 && !typeOk ? `${file.name}: jenis file tidak diizinkan.` : null;
        };

        /**
         * Foto dikecilkan di perangkat sebelum diunggah (sisi terpanjang 1920 px, kualitas 80%), jadi unggahan lebih cepat dan hemat.
         * Server mengompres lagi sebagai pengaman. File lain dan foto kecil tidak diubah.
         */
        const shrink = async (file) => {
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size < 300 * 1024) {
                return file;
            }

            try {
                const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
                const scale = Math.min(1, 1920 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(bitmap.width * scale));
                canvas.height = Math.max(1, Math.round(bitmap.height * scale));
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                bitmap.close?.();

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, file.type, 0.8));

                return blob && blob.size < file.size ? new File([blob], file.name, { type: blob.type, lastModified: Date.now() }) : file;
            } catch {
                return file;
            }
        };

        const prepare = async () => {
            const original = [...input.files];

            if (original.length === 0 || !original.some((file) => file.type.startsWith('image/'))) {
                return;
            }

            list.innerHTML = '<li class="text-muted" role="status"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Mengompres foto…</li>';
            const files = await Promise.all(original.map(shrink));

            if (files.some((file, index) => file !== original[index])) {
                setFiles(files);
            }
        };

        const validate = () => {
            const message = [...input.files].map(problem).find(Boolean);

            if (message) {
                showError(message);
                input.value = '';
                return false;
            }

            render();
            return true;
        };

        input.addEventListener('change', async () => {
            await prepare();
            validate();
        });
        input.form?.addEventListener('reset', () => {
            releasePreviews();
            list.innerHTML = '';
        });

        camera?.addEventListener('change', () => {
            if (camera.files.length > 0) {
                setFiles(camera.files);
                camera.value = '';
                prepare().then(validate);
            }
        });

        list.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-dropzone-remove]');

            if (!remove) {
                return;
            }

            const index = Number(remove.dataset.dropzoneRemove);
            setFiles([...input.files].filter((_, position) => position !== index));
            render();
            label?.focus();
        });

        label?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                input.click();
            }
        });

        ['dragenter', 'dragover'].forEach((name) => {
            label?.addEventListener(name, (event) => {
                event.preventDefault();
                zone.dataset.dragging = 'true';
            });
        });

        ['dragleave', 'drop'].forEach((name) => {
            label?.addEventListener(name, (event) => {
                event.preventDefault();
                zone.dataset.dragging = 'false';
            });
        });

        label?.addEventListener('drop', (event) => {
            setFiles(input.multiple ? event.dataTransfer.files : [...event.dataTransfer.files].slice(0, 1));
            prepare().then(validate);
        });
    });
}

/* ------------------------------------------------------------------ Tabs */

function selectTab(tab, focus = false) {
    const container = tab.closest('[data-tabs]');
    const tabs = [...container.querySelectorAll('[role="tab"]')];

    tabs.forEach((item) => {
        const active = item === tab;
        item.setAttribute('aria-selected', active ? 'true' : 'false');
        item.tabIndex = active ? 0 : -1;
    });

    if (focus) {
        tab.focus();
    }

    const url = new URL(window.location.href);
    url.searchParams.set(container.dataset.param ?? 'tab', tab.dataset.tab);
    history.replaceState(null, '', url);

    document.dispatchEvent(new CustomEvent('app:tab-changed', { detail: { tab: tab.dataset.tab, container } }));
}

document.addEventListener('click', (event) => {
    const tab = event.target.closest?.('[data-tabs] [role="tab"]');

    if (tab) {
        event.preventDefault();
        selectTab(tab);
    }
});

document.addEventListener('keydown', (event) => {
    const tab = event.target.closest?.('[data-tabs] [role="tab"]');

    if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
        return;
    }

    event.preventDefault();
    const tabs = [...tab.closest('[data-tabs]').querySelectorAll('[role="tab"]')];
    const index = tabs.indexOf(tab);
    const target =
        event.key === 'Home'
            ? tabs[0]
            : event.key === 'End'
              ? tabs[tabs.length - 1]
              : tabs[(index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];

    selectTab(target, true);
});

/* --------------------------------------------------------------- Layout */

function initLayout() {
    const sidebar = document.getElementById('sidebar');
    const toggle = document.getElementById('sidebar-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');

    const menuFocusTarget = () => (toggle && toggle.offsetParent !== null ? toggle : document.getElementById('bottom-menu'));

    const closeDrawer = () => {
        sidebar.dataset.open = 'false';
        toggle?.setAttribute('aria-expanded', 'false');
        backdrop.hidden = true;
        menuFocusTarget()?.focus();
    };

    toggle?.addEventListener('click', () => {
        const open = sidebar.dataset.open !== 'true';
        sidebar.dataset.open = open ? 'true' : 'false';
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        backdrop.hidden = !open;
        (open ? sidebar.querySelector('a') : menuFocusTarget())?.focus();
    });

    backdrop?.addEventListener('click', closeDrawer);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar?.dataset.open === 'true') {
            closeDrawer();
        }
    });

    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (event.matches && sidebar) {
            sidebar.dataset.open = 'false';
            toggle?.setAttribute('aria-expanded', 'false');
            backdrop.hidden = true;
        }
    });

    // Bilah bawah ponsel: tombol Menu membuka laci yang sama; bilah selalu tampak saat menggulir.
    const bottomBar = document.getElementById('bottom-bar');
    const bottomMenu = document.getElementById('bottom-menu');

    if (bottomBar && bottomMenu && sidebar) {
        bottomMenu.addEventListener('click', () => toggle?.click());

        new MutationObserver(() => {
            bottomMenu.setAttribute('aria-expanded', sidebar.dataset.open === 'true' ? 'true' : 'false');
        }).observe(sidebar, { attributes: true, attributeFilter: ['data-open'] });
    }

    const menuToggle = document.getElementById('user-menu-toggle');
    const menu = document.getElementById('user-menu');

    menuToggle?.addEventListener('click', () => {
        const open = menu.hidden;
        menu.hidden = !open;
        menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.addEventListener('click', (event) => {
        if (menu && !menu.hidden && !event.target.closest('#user-menu, #user-menu-toggle')) {
            menu.hidden = true;
            menuToggle.setAttribute('aria-expanded', 'false');
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu && !menu.hidden) {
            menu.hidden = true;
            menuToggle.focus();
        }
    });
}

/* ------------------------------------------------------------- DataTable */

export class DataTable {
    /**
     * @param {HTMLElement} root
     * @param {{columns: {label: string, key?: string, align?: string, render?: (row: any) => string}[], filters?: string[], rowClass?: (row:any)=>string, rowHref?: (row:any)=>string, rowTarget?: string, params?: Record<string, string|number>, syncUrl?: boolean, onLoad?: (data:any)=>void}} config
     * `params` selalu dikirim ke server. `syncUrl: false` untuk tabel di dalam tab, agar tidak mengubah URL halaman.
     */
    constructor(root, config) {
        this.root = root;
        this.url = root.dataset.url;
        this.config = config;
        this.search = root.querySelector('[data-datatable-search]');
        this.body = root.querySelector('[data-datatable-body]');
        this.info = root.querySelector('[data-datatable-info]');
        this.pages = root.querySelector('[data-datatable-pages]');
        this.perPage = root.querySelector('[data-datatable-per-page]');
        this.selectable = root.dataset.selectable === 'true';
        this.selectAll = root.querySelector('[data-select-all]');
        this.bulkBar = root.querySelector('[data-bulk-bar]');
        this.bulkCount = root.querySelector('[data-bulk-count]');
        this.selected = new Set();
        this.controller = null;
        this.state = { page: 1, per_page: 25, search: '' };

        this.restore();
        this.bind();
        this.load();
    }

    getSelectedIds() {
        return [...this.selected];
    }

    clearSelection() {
        this.selected.clear();
        this.syncSelectionUi();
    }

    syncSelectionUi() {
        if (!this.selectable) {
            return;
        }

        const boxes = [...this.body.querySelectorAll('[data-row-select]')];
        boxes.forEach((box) => {
            box.checked = this.selected.has(Number(box.value));
        });

        if (this.selectAll) {
            const total = boxes.length;
            const checked = boxes.filter((box) => box.checked).length;
            this.selectAll.checked = total > 0 && checked === total;
            this.selectAll.indeterminate = checked > 0 && checked < total;
        }

        if (this.bulkBar) {
            this.bulkBar.hidden = this.selected.size === 0;
        }

        if (this.bulkCount) {
            this.bulkCount.textContent = String(this.selected.size);
        }
    }

    /**
     * Kunci localStorage untuk filter dan paginasi tabel ini.
     *
     * @returns {string}
     */
    storageKey() {
        return `pms.table.${window.location.pathname}#${this.root.id}`;
    }

    /**
     * Parameter awal: tautan dengan parameter (mis. dari dashboard) didahulukan, selebihnya dari localStorage.
     *
     * @returns {URLSearchParams}
     */
    storedParams() {
        if (this.config.syncUrl === false) {
            return new URLSearchParams();
        }

        const keys = ['page', 'per_page', 'search', 'sort', ...(this.config.filters ?? [])];
        const fromUrl = new URLSearchParams(window.location.search);

        if (keys.some((key) => fromUrl.has(key))) {
            return fromUrl;
        }

        try {
            return new URLSearchParams(JSON.parse(localStorage.getItem(this.storageKey()) ?? '{}'));
        } catch {
            return new URLSearchParams();
        }
    }

    restore() {
        const params = this.storedParams();

        ['page', 'per_page', 'search', 'sort'].forEach((key) => {
            if (params.get(key)) {
                this.state[key] = ['search', 'sort'].includes(key) ? params.get(key) : Number(params.get(key));
            }
        });

        this.config.filters?.forEach((name) => {
            if (params.get(name)) {
                this.state[name] = params.get(name);
            }
        });

        if (this.search) {
            this.search.value = this.state.search;
        }

        if (this.perPage) {
            this.perPage.value = String(this.state.per_page);
        }

        this.config.filters?.forEach((name) => {
            const input = this.root.querySelector(`[data-filter="${name}"]`);

            if (input && this.state[name] !== undefined) {
                if (input.type === 'checkbox') {
                    input.checked = this.state[name] === input.value;
                } else {
                    input.value = this.state[name];
                }
            }
        });
    }

    bind() {
        if (this.search) {
            let timer = null;
            this.search.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => {
                    this.state.search = this.search.value.trim();
                    this.state.page = 1;
                    this.load();
                }, 400);
            });
        }

        this.perPage?.addEventListener('change', () => {
            this.state.per_page = Number(this.perPage.value);
            this.state.page = 1;
            this.load();
        });

        this.config.filters?.forEach((name) => {
            const input = this.root.querySelector(`[data-filter="${name}"]`);

            input?.addEventListener('change', () => {
                this.state[name] = input.type === 'checkbox' && !input.checked ? '' : input.value;
                this.state.page = 1;
                this.load();
            });
        });

        this.root.querySelectorAll('th[data-sort]').forEach((header) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'th-sort';
            button.append(...header.childNodes);
            button.insertAdjacentHTML('beforeend', '<i class="fa-solid fa-sort" aria-hidden="true"></i>');
            header.replaceChildren(button);

            button.addEventListener('click', () => {
                this.state.sort = this.state.sort === header.dataset.sort ? `-${header.dataset.sort}` : header.dataset.sort;
                this.state.page = 1;
                this.load();
            });
        });

        // Seluruh baris membuka detail; kontrol di dalam baris (tautan, tombol, isian) tetap bekerja sendiri.
        this.body.addEventListener('click', (event) => {
            const target = event.target.closest('tr[data-row-target]');

            if (target && !event.target.closest('a, button, input, select, textarea, label') && !window.getSelection()?.toString()) {
                target.querySelector(target.dataset.rowTarget)?.click();

                return;
            }

            const row = event.target.closest('tr[data-href]');

            if (!row || event.target.closest('a, button, input, select, textarea, label') || window.getSelection()?.toString()) {
                return;
            }

            if (event.ctrlKey || event.metaKey) {
                window.open(row.dataset.href, '_blank', 'noopener');
            } else {
                window.location.href = row.dataset.href;
            }
        });

        this.root.querySelectorAll('[data-refresh]').forEach((button) => {
            button.addEventListener('click', () => this.load());
        });

        if (this.selectable) {
            this.selectAll?.addEventListener('change', () => {
                const boxes = [...this.body.querySelectorAll('[data-row-select]')];
                boxes.forEach((box) => {
                    const id = Number(box.value);
                    if (this.selectAll.checked) {
                        this.selected.add(id);
                    } else {
                        this.selected.delete(id);
                    }
                });
                this.syncSelectionUi();
            });

            this.body.addEventListener('change', (event) => {
                const box = event.target.closest('[data-row-select]');
                if (!box) {
                    return;
                }
                const id = Number(box.value);
                if (box.checked) {
                    this.selected.add(id);
                } else {
                    this.selected.delete(id);
                }
                this.syncSelectionUi();
            });

            this.root.querySelector('[data-bulk-clear]')?.addEventListener('click', () => this.clearSelection());
        }
    }

    markSort() {
        this.root.querySelectorAll('th[data-sort]').forEach((header) => {
            const descending = this.state.sort === `-${header.dataset.sort}`;
            const active = descending || this.state.sort === header.dataset.sort;
            header.setAttribute('aria-sort', active ? (descending ? 'descending' : 'ascending') : 'none');
            header.querySelector('i').className = `fa-solid ${active ? (descending ? 'fa-sort-down' : 'fa-sort-up') : 'fa-sort'}`;
        });
    }

    query() {
        const params = new URLSearchParams();

        Object.entries(this.state).forEach(([key, value]) => {
            if (value !== '' && value !== null && value !== undefined) {
                params.set(key, String(value));
            }
        });

        if (this.config.syncUrl !== false) {
            try {
                localStorage.setItem(this.storageKey(), JSON.stringify(Object.fromEntries(params)));
            } catch {
                // Penyimpanan penuh atau dinonaktifkan: filter tetap bekerja, hanya tidak diingat.
            }

            // URL dibiarkan bersih; parameter tabel hanya tinggal di localStorage.
            const url = new URL(window.location.href);
            ['page', 'per_page', 'search', 'sort', ...(this.config.filters ?? [])].forEach((key) => url.searchParams.delete(key));
            history.replaceState(null, '', url);
        }

        Object.entries(this.config.params ?? {}).forEach(([key, value]) => params.set(key, String(value)));

        return params;
    }

    async load() {
        this.controller?.abort();
        const controller = new AbortController();
        this.controller = controller;
        this.markSort();
        this.root.dispatchEvent(new CustomEvent('datatable:load'));

        this.body.setAttribute('aria-busy', 'true');
        this.body.innerHTML = `<tr class="table-data-empty"><td colspan="${this.config.columns.length}">
            <span class="sr-only">Memuat data…</span>${'<span class="skeleton"></span>'.repeat(4)}</td></tr>`;

        try {
            const params = this.query();
            params.set('per_page', String(this.state.per_page));

            const payload = await request(`${this.url}?${params.toString()}`, {
                signal: controller.signal,
            });

            this.render(payload.data.items ?? [], payload.data.meta ?? {});
            this.config.onLoad?.(payload.data);
        } catch (error) {
            if (controller.signal.aborted) {
                return;
            }

            this.body.innerHTML = `<tr class="table-data-empty"><td colspan="${this.config.columns.length}">
                <p class="mb-2">${escapeHtml(error.message ?? 'Gagal memuat data.')}</p>
                <button type="button" class="btn btn-secondary btn-sm" data-retry>Coba lagi</button>
            </td></tr>`;
            this.body.querySelector('[data-retry]')?.addEventListener('click', () => this.load());
            this.info.textContent = 'Gagal memuat data.';
            this.pages.innerHTML = '';
        } finally {
            if (this.controller === controller) {
                this.body.removeAttribute('aria-busy');
            }
        }
    }

    render(items, meta) {
        const colSpan = this.config.columns.length + (this.selectable ? 1 : 0);

        if (items.length === 0) {
            this.body.innerHTML = `<tr class="table-data-empty"><td colspan="${colSpan}">${escapeHtml(this.root.dataset.empty ?? 'Belum ada data.')}</td></tr>`;
        } else {
            this.body.innerHTML = items
                .map((row) => {
                    const selectCell = this.selectable
                        ? `<td class="w-10 !pr-0" data-label="Pilih"><input type="checkbox" class="size-4 cursor-pointer" data-row-select value="${escapeHtml(String(row.id))}" ${this.selected.has(Number(row.id)) ? 'checked' : ''} aria-label="Pilih baris"></td>`
                        : '';
                    const cells = selectCell + this.config.columns
                        .map((column) => {
                            const value = column.render ? column.render(row) : escapeHtml(row[column.key] ?? '-');
                            return `<td class="${column.align === 'right' ? 'num' : ''}" data-label="${escapeHtml(column.label)}">${value}</td>`;
                        })
                        .join('');

                    const classes = [this.config.rowClass?.(row), this.config.rowHref || this.config.rowTarget ? 'row-link' : ''].filter(Boolean).join(' ');
                    const href = this.config.rowHref?.(row);
                    const target = this.config.rowTarget;
                    return `<tr${classes ? ` class="${classes}"` : ''}${href ? ` data-href="${escapeHtml(href)}"` : ''}${target ? ` data-row-target="${escapeHtml(target)}"` : ''}>${cells}</tr>`;
                })
                .join('');
        }

        const from = meta.from ?? 0;
        const to = meta.to ?? 0;
        const total = meta.total ?? 0;

        this.info.textContent = `${formatNumber(to)} / ${formatNumber(total)} data`;
        this.renderPages(meta);
        this.syncSelectionUi();
    }

    renderPages(meta) {
        const current = Number(meta.current_page ?? 1);
        const last = Number(meta.last_page ?? 1);
        this.pages.innerHTML = '';

        const button = (label, page, disabled = false, active = false) => {
            const node = document.createElement('button');
            node.type = 'button';
            node.className = `btn btn-sm ${active ? 'btn-primary' : 'btn-ghost'}`;
            node.innerHTML = label;
            node.disabled = disabled;
            node.setAttribute('aria-label', page < current && label === '&lsaquo;' ? 'Halaman sebelumnya' : label === '&rsaquo;' ? 'Halaman berikutnya' : `Halaman ${page}`);

            if (active) {
                node.setAttribute('aria-current', 'page');
            }

            node.addEventListener('click', () => {
                this.state.page = page;
                this.load();
            });

            this.pages.appendChild(node);
        };

        button('&lsaquo;', current - 1, current <= 1);

        const pages = new Set([1, last, current, current - 1, current + 1]);

        if (current <= 3) {
            [2, 3].forEach((page) => pages.add(page));
        }

        if (current >= last - 2) {
            [last - 1, last - 2].forEach((page) => pages.add(page));
        }

        [...pages].filter((page) => page >= 1 && page <= last).sort((a, b) => a - b).forEach((page, index, list) => {
            if (index > 0 && page - list[index - 1] > 1) {
                const gap = document.createElement('span');
                gap.textContent = '…';
                gap.className = 'px-1';
                this.pages.appendChild(gap);
            }

            button(String(page), page, false, page === current);
        });

        button('&rsaquo;', current + 1, current >= last);
    }
}

export function initDataTable(root, config) {
    return new DataTable(root, config);
}

/* -------------------------------------------------------- Session expiry */

window.addEventListener('app:session-expired', () => {
    if (window.__sessionExpiredShown) {
        return;
    }

    window.__sessionExpiredShown = true;
    renderToast({ message: 'Sesi berakhir. Mengarahkan ke halaman masuk…', tone: 'warning' });

    setTimeout(() => {
        window.location.href = appUrl(`/login?redirect=${encodeURIComponent(window.location.pathname)}`);
    }, 1500);
});

/* ----------------------------------------------------- Progress bar atas */

(() => {
    let timer = null;

    window.addEventListener('app:pending', (event) => {
        const bar = document.getElementById('top-progress');

        if (!bar) {
            return;
        }

        if (event.detail.pending > 0) {
            timer ??= setTimeout(() => {
                bar.hidden = false;
            }, 150);
        } else {
            clearTimeout(timer);
            timer = null;
            bar.hidden = true;
        }
    });
})();

/* ---------------------------------------------------------------- Boot */

document.addEventListener('DOMContentLoaded', () => {
    initLayout();
    initMoneyInputs();
    initPhoneInputs();
    initPasswordToggles();
    initDropzones();

    import('./pages/index.js')
        .then(({ initPage }) => initPage(document.body.dataset.page ?? ''))
        .catch((error) => console.error('Modul halaman gagal dimuat.', error));
});

export { HttpError, request, setLoading };
