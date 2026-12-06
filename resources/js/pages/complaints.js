import { appUrl, escapeHtml, formatDate } from '../ajax-helpers.js';
import { bindForm, closeModal, fillForm, openModal, refreshSection, resetForm, setMethod, table } from './common.js';

/**
 * Tab Komplain pada detail proyek.
 *
 * @param {string} id
 */
export function initComplaints(id) {
    const form = document.getElementById('complaint-form');
    let rows = [];

    const list = table(id, {
        syncUrl: false,
        filters: ['status'],
        onLoad: (data) => {
            rows = data.items;
        },
        columns: [
            { label: 'Tanggal', render: (row) => escapeHtml(formatDate(row.complaint_date)) },
            {
                label: 'Pesanan',
                render: (row) => (row.order_url
                    ? `<a class="link-action" href="${escapeHtml(row.order_url)}">${escapeHtml(row.order)}</a>`
                    : escapeHtml(row.order ?? '-')),
            },
            {
                label: 'Isi komplain',
                render: (row) => `<div class="min-w-0 break-words">${escapeHtml(row.description)}
                    <span class="block text-label text-muted">Dicatat ${escapeHtml(row.creator ?? '-')}</span></div>`,
            },
            { label: 'Status', render: (row) => `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>` },
            { label: 'Penyelesaian', render: (row) => `<span class="min-w-0 break-words">${escapeHtml(row.resolution ?? '-')}</span>` },
            ...(form ? [{
                label: 'Aksi',
                render: (row) => `<button type="button" class="btn btn-ghost btn-sm" data-complaint-edit="${row.id}">Ubah status</button>`,
            }] : []),
        ],
    });

    if (!form) {
        return;
    }

    const createUrl = form.action;
    const newFields = form.querySelector('[data-complaint-new]');
    const text = form.querySelector('[data-complaint-text]');

    const open = (row, trigger) => {
        resetForm(form);
        setMethod(form, row ? 'PUT' : 'POST');
        form.action = appUrl(row ? `/complaints/${row.id}` : createUrl);
        document.getElementById('complaint-modal-title').textContent = row ? 'Ubah status komplain' : 'Catat komplain';
        newFields.hidden = Boolean(row);
        newFields.querySelectorAll('input, select, textarea').forEach((field) => {
            field.disabled = Boolean(row);
        });
        text.hidden = !row;
        text.textContent = row?.description ?? '';

        if (row) {
            fillForm(form, { status: row.status, resolution: row.resolution });
        }

        openModal('complaint-modal', trigger);
        (row ? form.elements.status : form.elements.description).focus();
    };

    document.addEventListener('click', (event) => {
        const create = event.target.closest('[data-complaint-create]');
        const edit = event.target.closest('[data-complaint-edit]');

        if (create) {
            open(null, create);
        } else if (edit) {
            open(rows.find((row) => row.id === Number(edit.dataset.complaintEdit)), edit);
        }
    });

    bindForm('complaint-form', {
        onSuccess: async () => {
            form.dataset.dirty = 'false';
            closeModal('complaint-modal');
            list.load();

            // Jumlah komplain dan penghalang penutupan pada Ringkasan ikut berubah (AC-COMPLAINT-001).
            const summary = '[data-tab-panel="ringkasan"]';
            const { hidden } = document.querySelector(summary);
            await refreshSection(summary);
            document.querySelector(summary).hidden = hidden;
            const count = Number(document.querySelector('[data-complaint-count]').dataset.complaintCount);
            document.querySelector('[data-tab="komplain"]').textContent = count > 0 ? `Komplain (${count})` : 'Komplain';
        },
    });
}
