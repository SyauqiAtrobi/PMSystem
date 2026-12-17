import { escapeHtml, formatDate, formatNumber, formatRupiah, appUrl } from '../ajax-helpers.js';
import { bindForm, closeModal, initTabbedTables, openModal, resetForm, table } from './common.js';

const lists = [];
let current = null;

const reload = (modalId) => () => {
    closeModal(modalId);
    lists.forEach((list) => list.load());
};

/**
 * Modal pindah, penyesuaian, dan stok manual. Cukup dipasang sekali per halaman.
 */
function initStockModals() {
    const transfer = document.getElementById('transfer-form');
    const adjust = document.getElementById('adjust-form');

    if (transfer) {
        const { qty } = transfer.elements;
        const all = transfer.querySelector('[data-transfer-all]');
        all.addEventListener('change', () => {
            qty.value = all.checked ? current.available : '';
            qty.focus();
        });
        qty.addEventListener('input', () => {
            all.checked = Number(qty.value) === current.available;
        });
        bindForm('transfer-form', { onSuccess: reload('transfer-modal') });
    }

    if (adjust) {
        adjust.elements.delta.addEventListener('input', () => {
            adjust.querySelector('[data-adjust-result]').textContent = formatNumber(current.qty_on_hand + Number(adjust.elements.delta.value));
        });
        bindForm('adjust-form', { onSuccess: reload('adjust-modal') });
        bindForm('manual-form', { onSuccess: reload('manual-modal') });
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-stock-manual]');

        if (button) {
            resetForm(document.getElementById('manual-form'));
            openModal('manual-modal', button);
            document.getElementById('manual-name').focus();
        }
    });
}

/**
 * @param {string} action
 * @param {any} row
 * @param {HTMLElement} trigger
 */
function openLotForm(action, row, trigger) {
    const form = document.getElementById(`${action}-form`);
    const amount = form.elements[action === 'transfer' ? 'qty' : 'delta'];
    const texts = {
        name: row.name,
        project: row.project ?? 'stok umum',
        available: `${formatNumber(row.available)} ${row.unit}`,
        physical: `${formatNumber(row.qty_on_hand)} ${row.unit}`,
        reserved: formatNumber(row.qty_reserved),
    };

    current = row;
    resetForm(form);
    form.elements.stock_lot_id.value = row.id;
    Object.entries(texts).forEach(([name, text]) => {
        form.querySelectorAll(`[data-lot-${name}]`).forEach((node) => {
            node.textContent = text;
        });
    });

    if (action === 'transfer') {
        amount.value = row.available;
        form.querySelector('[data-transfer-all]').checked = true;
    } else {
        form.querySelector('[data-adjust-result]').textContent = formatNumber(row.qty_on_hand);
    }

    openModal(`${action}-modal`, trigger);
    amount.focus();
    amount.select();
}

/**
 * Dipakai halaman Stok dan tab Stok pada proyek. Kolom mengikuti judul tabel dari server.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function stockTable(id, options = {}) {
    const root = document.getElementById(id);
    const labels = [...root.querySelectorAll('th')].map((header) => header.textContent.trim());
    const button = (action, row, label, icon) =>
        `<button type="button" class="btn btn-secondary btn-sm" data-lot-action="${action}" data-lot="${row.id}" aria-label="${label} ${escapeHtml(row.name)}"><i class="fa-solid ${icon}" aria-hidden="true"></i> ${label}</button>`;
    let rows = [];

    if (lists.length === 0) {
        initStockModals();
    }

    const columns = [
        {
            label: 'Barang',
            render: (row) => `<span class="ship-name"><span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span><span class="min-w-0"><strong class="block break-words">${escapeHtml(row.name)}</strong>
                <span class="block text-label text-muted">Lot #${row.id} · ${escapeHtml(row.unit)}${row.notes ? ` · ${escapeHtml(row.notes)}` : ''}</span></span></span>`,
        },
        { label: 'SKU', render: (row) => (row.sku ? `<span class="code-chip">${escapeHtml(row.sku)}</span>` : '<span class="text-muted">-</span>') },
        { label: 'Kategori', render: (row) => (row.category ? `<span class="badge badge-info">${escapeHtml(row.category)}</span>` : '<span class="text-muted">-</span>') },
        { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
        { label: 'Asal proyek', render: (row) => escapeHtml(row.origin_project ?? '-') },
        { label: 'Fisik', align: 'right', render: (row) => `<span class="tabular-nums">${formatNumber(row.qty_on_hand)} ${escapeHtml(row.unit)}</span>` },
        { label: 'Dialokasikan', align: 'right', render: (row) => `<span class="tabular-nums">${formatNumber(row.qty_reserved)}</span>` },
        {
            label: 'Tersedia',
            align: 'right',
            render: (row) => `<span class="badge badge-${row.available > 0 ? 'success' : 'neutral'} tabular-nums">${formatNumber(row.available)}</span>`,
        },
        { label: 'Harga modal', align: 'right', render: (row) => formatRupiah(row.unit_cost) },
        { label: 'Nilai', align: 'right', render: (row) => `<strong>${formatRupiah(row.value)}</strong>` },
        {
            label: 'Aksi',
            align: 'right',
            render: (row) => {
                const actions = [
                    row.can_transfer && button('transfer', row, 'Pindahkan', 'fa-right-left'),
                    row.can_adjust && button('adjust', row, 'Sesuaikan', 'fa-sliders'),
                ].filter(Boolean);

                return actions.length > 0 ? `<span class="flex flex-wrap justify-end gap-1">${actions.join('')}</span>` : '<span class="text-muted">-</span>';
            },
        },
    ];

    const list = table(id, {
        ...options,
        filters: ['project_id', 'category', 'available'],
        rowHref: (row) => row.url,
        columns: columns.filter((column) => labels.includes(column.label)),
        onLoad: ({ items, summary }) => {
            rows = items;

            if (summary) {
                document.querySelector('[data-stock-lots] .stat-value')?.replaceChildren(formatNumber(summary.lots));
                document.querySelector('[data-stock-available] .stat-value')?.replaceChildren(formatNumber(summary.available));
                document.querySelector('[data-stock-value] .stat-value')?.replaceChildren(formatRupiah(summary.value));
            }
        },
    });
    lists.push(list);

    root.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-lot-action]');

        if (trigger) {
            openLotForm(trigger.dataset.lotAction, rows.find((row) => String(row.id) === trigger.dataset.lot), trigger);
        }
    });

    return list;
}

function movementTable(id) {
    const labels = [...document.getElementById(id).querySelectorAll('th')].map((header) => header.textContent.trim());
    const columns = [
        { label: 'Tanggal', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.date))}</span>` },
        {
            label: 'Jenis',
            render: (row) => `<span class="badge badge-${row.qty < 0 ? 'danger' : 'success'}"><i class="fa-solid ${row.qty < 0 ? 'fa-arrow-up' : 'fa-arrow-down'}" aria-hidden="true"></i> ${escapeHtml(row.type_label)}</span>`,
        },
        {
            label: 'Barang',
            render: (row) => `<span><strong>${escapeHtml(row.lot)}</strong>${row.notes ? `<span class="block text-label break-words text-muted">${escapeHtml(row.notes)}</span>` : ''}</span>`,
        },
        {
            label: 'Qty',
            align: 'right',
            render: (row) => `<span class="tabular-nums"><strong class="${row.qty < 0 ? 'text-danger' : 'text-success'}">${row.qty > 0 ? '+' : ''}${formatNumber(row.qty)}</strong> ${escapeHtml(row.unit)}</span>`,
        },
        { label: 'Nilai', align: 'right', render: (row) => formatRupiah(row.value) },
        { label: 'Proyek', render: (row) => escapeHtml(row.project ?? 'Stok umum') },
        {
            label: 'Sumber',
            render: ({ reference }) => {
                if (!reference) {
                    return '-';
                }

                return reference.url ? `<a class="code-chip" href="${escapeHtml(reference.url)}">${escapeHtml(reference.label)}</a>` : `<span class="code-chip">${escapeHtml(reference.label)}</span>`;
            },
        },
        { label: 'Oleh', render: (row) => escapeHtml(row.user ?? '-') },
    ];

    return table(id, {
        filters: ['type', 'project_id', 'from', 'to', 'stock_lot_id'],
        columns: columns.filter((column) => labels.includes(column.label)),
    });
}

export function initInventory() {
    document.querySelectorAll('[data-tabs] [data-tab]').forEach((tab) => {
        tab.addEventListener('click', () => {
            document.querySelector('[data-stock-summary]')?.toggleAttribute('hidden', tab.dataset.tab === 'movements');
        });
    });

    initTabbedTables({
        general: () => stockTable('stock-general', { params: { scope: 'general' } }),
        project: () => stockTable('stock-project', { params: { scope: 'project' } }),
        movements: () => movementTable('movements-table'),
    });
}
