import { escapeHtml, appUrl } from '../ajax-helpers.js';
import { bindForm, closeModal, confirmRequest, fillForm, openModal, resetForm, setMethod, table } from './common.js';

function initials(name) {
    return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('');
}

function userTable() {
    let rows = [];
    const list = table('users-table', {
        filters: ['role_id', 'status'],
        rowTarget: '[data-user-edit]',
        rowClass: (row) => (row.is_active ? '' : 'opacity-70'),
        columns: [
            {
                label: 'Nama',
                render: (row) => `<span class="ship-name"><span class="user-avatar" aria-hidden="true">${escapeHtml(initials(row.name))}</span><strong class="min-w-0 break-words">${escapeHtml(row.name)}</strong></span>`,
            },
            { label: 'Username', render: (row) => (row.username ? `<span class="code-chip">${escapeHtml(row.username)}</span>` : '-') },
            {
                label: 'Kontak (WA & Telegram)',
                render: (row) => {
                    const parts = [];
                    if (row.phone) {
                        parts.push(`<span class="inline-flex items-center gap-1"><i class="fa-brands fa-whatsapp text-success" aria-hidden="true"></i>${escapeHtml(row.phone)}</span>`);
                    }
                    if (row.telegram_username) {
                        parts.push(`<span class="inline-flex items-center gap-1"><i class="fa-brands fa-telegram text-brand" aria-hidden="true"></i>@${escapeHtml(row.telegram_username)}</span>`);
                    }
                    if (row.email) {
                        parts.push(`<span class="text-label text-muted break-all">${escapeHtml(row.email)}</span>`);
                    }
                    return parts.length > 0 ? `<span class="flex flex-col gap-0.5">${parts.join('')}</span>` : '<span class="text-muted">-</span>';
                },
            },
            { label: 'Peran', render: (row) => `<span class="badge badge-info"><i class="fa-solid fa-user-tag" aria-hidden="true"></i> ${escapeHtml(row.role_label)}</span>` },
            {
                label: 'Status',
                render: (row) =>
                    `<span class="badge ${row.is_active ? 'badge-success' : 'badge-neutral'}">${row.is_active ? 'Aktif' : 'Nonaktif'}</span>`,
            },
            {
                label: 'Aksi',
                align: 'right',
                render: (row) => (row.can_update ? `<span class="flex flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
                    <button type="button" class="btn btn-ghost btn-sm" data-user-password="${row.id}" title="Atur ulang password" aria-label="Atur ulang password ${escapeHtml(row.name)}"><i class="fa-solid fa-key" aria-hidden="true"></i></button>
                    <button type="button" class="btn btn-ghost btn-sm ${row.is_active ? 'text-danger' : 'text-success'}" data-user-status="${row.id}" title="${row.is_active ? 'Nonaktifkan' : 'Aktifkan'}"
                        aria-label="${row.is_active ? 'Nonaktifkan' : 'Aktifkan'} ${escapeHtml(row.name)}"><i class="fa-solid ${row.is_active ? 'fa-user-slash' : 'fa-user-check'}" aria-hidden="true"></i></button>
                    <button type="button" class="btn btn-secondary btn-sm" data-user-edit="${row.id}" aria-label="Ubah ${escapeHtml(row.name)}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button></span>` : '<span class="text-muted">-</span>'),
            },
        ],
        onLoad: ({ items, summary }) => {
            rows = items;

            if (summary) {
                document.querySelector('[data-user-total] .stat-value')?.replaceChildren(String(summary.total));
                document.querySelector('[data-user-active] .stat-value')?.replaceChildren(String(summary.active));
                document.querySelector('[data-user-inactive] .stat-value')?.replaceChildren(String(summary.inactive));
            }
        },
    });

    const form = document.getElementById('user-form');
    const passwordForm = document.getElementById('user-password-form');
    const passwordField = form.querySelector('[data-password-field]');

    const open = (user, trigger) => {
        resetForm(form);
        setMethod(form, user ? 'PUT' : 'POST');
        form.action = appUrl(user ? `/users/${user.id}` : '/users');
        document.getElementById('user-modal-title').textContent = user ? 'Ubah pengguna' : 'Tambah pengguna';
        passwordField.hidden = Boolean(user);
        form.elements.password.disabled = Boolean(user);

        if (user) {
            fillForm(form, {
                name: user.name,
                username: user.username,
                email: user.email ?? '',
                phone: user.phone ?? '',
                telegram_username: user.telegram_username ? `@${user.telegram_username}` : '',
                role_id: user.role_id,
            });
        }

        openModal('user-modal', trigger);
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-user-create], [data-user-edit], [data-user-password], [data-user-status]');

        if (!button) {
            return;
        }

        const { userEdit, userPassword, userStatus } = button.dataset;
        const user = rows.find((row) => row.id === Number(userEdit ?? userPassword ?? userStatus));

        if (userPassword) {
            resetForm(passwordForm);
            passwordForm.action = appUrl(`/users/${user.id}/password`);
            document.getElementById('user-password-name').textContent = user.name;
            openModal('user-password-modal', button);
        } else if (userStatus) {
            confirmRequest(button, {
                url: `/users/${user.id}/status`,
                message: user.is_active ? `Nonaktifkan ${user.name}? Sesinya langsung berakhir.` : `Aktifkan ${user.name}?`,
                danger: user.is_active,
                acceptLabel: user.is_active ? 'Nonaktifkan' : 'Aktifkan',
                body: { is_active: !user.is_active },
                onDone: () => list.load(),
            });
        } else {
            open(user, button);
        }
    });

    bindForm('user-form', {
        onSuccess: () => {
            form.dataset.dirty = 'false';
            closeModal('user-modal');
            list.load();
        },
    });
    bindForm('user-password-form', {
        onSuccess: () => {
            passwordForm.dataset.dirty = 'false';
            closeModal('user-password-modal');
        },
    });

    return list;
}

/**
 * Perubahan hak akses ditandai sampai disimpan, termasuk saat halaman akan ditinggalkan.
 */
function initRoleForms() {
    const forms = [...document.querySelectorAll('[data-role-permissions]')];
    const selected = (form) => [...form.querySelectorAll('input[type="checkbox"]:checked')].map((box) => box.value).join();
    const saved = new Map(forms.map((form) => [form, selected(form)]));
    const isChanged = (form) => selected(form) !== saved.get(form);
    const mark = (form) => {
        form.querySelector('[data-unsaved]').hidden = !isChanged(form);
    };

    forms.forEach((form) => {
        form.addEventListener('change', () => mark(form));
        bindForm(form.id, {
            onSuccess: () => {
                saved.set(form, selected(form));
                mark(form);
            },
        });
    });

    window.addEventListener('beforeunload', (event) => {
        if (forms.some(isChanged)) {
            event.preventDefault();
        }
    });
}

export function initUsers() {
    let list = null;
    const open = (tab) => {
        document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.tabPanel !== tab;
        });

        if (tab === 'users') {
            list ??= userTable();
        }
    };

    document.addEventListener('app:tab-changed', ({ detail }) => open(detail.tab));
    open(document.querySelector('[data-tab-panel]:not([hidden])').dataset.tabPanel);
    initRoleForms();
}

/**
 * @param {string} selector
 * @param {string} text
 */
function replaceText(selector, text) {
    document.querySelectorAll(selector).forEach((node) => {
        node.textContent = text;
    });
}

export function initSettings() {
    const form = bindForm('settings-form', {
        onSuccess: ({ data }) => {
            // Isian yang dikosongkan menampilkan nilai bawaan yang kini berlaku.
            fillForm(form, data);
            replaceText('[data-app-name]', data.app_name);
            document.title = `Pengaturan · ${data.app_name}`;
        },
    });
}

export function initProfile() {
    bindForm('profile-form', { onSuccess: ({ data }) => replaceText('[data-user-name]', data.name) });

    const passwordForm = bindForm('password-form', { onSuccess: () => passwordForm.reset() });
}
