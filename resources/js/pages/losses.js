import { escapeHtml, formatDate, formatNumber, formatRupiah, appUrl } from '../ajax-helpers.js';
import {
    bindForm,
    initAttachments,
    initConfirmButtons,
    initSectionForms,
    openModal,
    refreshSection,
    resetForm,
    table,
} from './common.js';

/**
 * Dipakai halaman Kerusakan dan tab Kerugian pada proyek. Kolom mengikuti judul tabel dari server.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function lossTable(id, options = {}) {
    const labels = [...document.getElementById(id).querySelectorAll('th')].map((header) => header.textContent.trim());
    const columns = [
        { label: 'Kode', render: (row) => `<a class="code-chip" href="${appUrl(`/damage-reports/${row.id}`)}">${escapeHtml(row.code)}</a>` },
        { label: 'Tanggal', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.incident_date))}</span>` },
        { label: 'Jenis', render: (row) => escapeHtml(row.type_label) },
        { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
        {
            label: 'Barang',
            render: (row) => `<span class="ship-name"><span class="ship-icon" data-tone="danger" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span><span class="min-w-0"><strong class="block break-words">${escapeHtml(row.item_name ?? row.lot ?? '-')}</strong>${row.cause ? `<span class="block text-label text-muted line-clamp-1">${escapeHtml(row.cause)}</span>` : ''}</span></span>`,
        },
        { label: 'Qty', align: 'right', render: (row) => (row.qty === null ? '-' : `<span class="tabular-nums">${formatNumber(row.qty)} ${escapeHtml(row.unit ?? '')}</span>`) },
        { label: 'Nilai', align: 'right', render: (row) => `<strong>${formatRupiah(row.amount)}</strong>` },
        { label: 'Pelapor', render: (row) => escapeHtml(row.reporter ?? '-') },
        {
            label: 'Status',
            render: (row) => (row.voided
                ? '<span class="badge badge-neutral">Dibatalkan</span>'
                : `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>`),
        },
        {
            label: 'Aksi',
            align: 'right',
            render: (row) => (row.can_edit
                ? `<a class="btn btn-secondary btn-sm" href="${appUrl(`/damage-reports/${row.id}`)}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>`
                : '<span class="text-muted">-</span>'),
        },
    ];

    return table(id, {
        ...options,
        filters: ['project_id', 'status', 'from', 'to'],
        rowClass: (row) => (row.voided ? 'opacity-60' : ''),
        rowHref: (row) => appUrl(`/damage-reports/${row.id}`),
        columns: columns.filter((column) => labels.includes(column.label)),
        onLoad: ({ summary }) => {
            if (summary) {
                document.querySelector('[data-loss-total] .stat-value')?.replaceChildren(formatNumber(summary.total));
                document.querySelector('[data-loss-waiting] .stat-value')?.replaceChildren(formatNumber(summary.waiting));
                document.querySelector('[data-loss-verified] .stat-value')?.replaceChildren(formatRupiah(summary.verified));
            }
        },
    });
}

export function initLossForm() {
    const form = document.getElementById('loss-form');

    if (!form) {
        return;
    }

    const lot = form.elements.stock_lot_id;
    const project = form.elements.project_id;
    const outside = form.querySelector('[data-loss-outside]');

    const sync = () => {
        const option = lot.selectedOptions[0];
        const isOutside = lot.value === '';
        outside.hidden = !isOutside;
        outside.querySelectorAll('input').forEach((input) => {
            input.disabled = !isOutside;
        });
        form.elements.qty.max = option.dataset.physical ?? '';
        form.querySelector('[data-loss-lot-help]').textContent = isOutside
            ? 'Pilih lot bila barang tercatat di stok.'
            : `Stok fisik ${formatNumber(option.dataset.physical)} ${option.dataset.unit}. Nilai dihitung dari harga lot. Stok baru turun setelah diverifikasi.`;

        // Kerusakan pada stok proyek selalu milik proyek itu.
        if (project && option.dataset.project) {
            project.value = option.dataset.project;
            project.dispatchEvent(new CustomEvent('app:sync'));
        }

        if (project) {
            project.disabled = Boolean(option.dataset.project);
            project.dispatchEvent(new CustomEvent('app:sync'));
        }
    };

    lot.addEventListener('change', sync);
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-loss-create]');

        if (button) {
            resetForm(form);
            sync();
            openModal('loss-modal', button);
            document.getElementById('loss-lot-trigger')?.focus();
        }
    });

    bindForm('loss-form', {
        onSuccess: ({ data }) => {
            form.dataset.dirty = 'false';
            window.location.assign(`/damage-reports/${data.id}`);
        },
    });
}

export function initDamageReports() {
    initLossForm();
    lossTable('damage-reports-table');
}

export function initDamageShow() {
    const refresh = () => refreshSection('#loss-detail');
    const edit = document.getElementById('loss-edit-form');

    if (edit) {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-loss-edit]');

            if (button) {
                openModal('loss-edit-modal', button);
            }
        });
        bindForm('loss-edit-form', {
            onSuccess: () => {
                edit.dataset.dirty = 'false';
                window.location.href = window.location.pathname;
            },
        });

        if (new URLSearchParams(window.location.search).get('edit') === '1') {
            setTimeout(() => openModal('loss-edit-modal', document.querySelector('[data-loss-edit]')), 100);
        }
    }

    initConfirmButtons(refresh);
    initSectionForms(refresh);
    initAttachments(refresh);
}
