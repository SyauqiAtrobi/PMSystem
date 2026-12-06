import { escapeHtml, formatDate, formatNumber } from '../ajax-helpers.js';
import { bindForm, closeModal, confirmRequest, openModal, request, resetForm, table } from './common.js';

/**
 * Daftar kedatangan beserta modal terima, riwayat, dan pembatalan.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function shipmentTable(id, options = {}) {
    const labels = [...document.getElementById(id).querySelectorAll('th')].map((header) => header.textContent.trim());
    const modal = document.getElementById('receipt-modal');
    const form = document.getElementById('receipt-form');
    const history = modal.querySelector('[data-receipt-history]');
    const qty = form.elements.qty;
    const all = form.querySelector('[data-receipt-all]');
    let rows = [];
    let current = null;

    const columns = [
        {
            label: 'Barang',
            render: (row) => `<span class="ship-name"><span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span><span class="min-w-0"><strong class="block break-words">${escapeHtml(row.name)}</strong><span class="block text-label text-muted">${formatNumber(row.qty)} ${escapeHtml(row.unit)} dibeli</span></span></span>`,
        },
        {
            label: 'Nota',
            render: (row) => (row.expense_url ? `<a class="code-chip" href="${escapeHtml(row.expense_url)}">${escapeHtml(row.expense)}</a>` : `<span class="code-chip">${escapeHtml(row.expense)}</span>`),
        },
        { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
        {
            label: 'Penerimaan',
            render: (row) => {
                const settled = Math.max(row.qty - row.undelivered, 1);
                const percent = Math.min(100, Math.round((row.received / settled) * 100));

                return `<span class="ship-progress"><span class="progress-bar" data-done="${row.remaining === 0}" style="--v:${percent}%"><span></span></span>
                    <span class="text-label tabular-nums">${formatNumber(row.received)} / ${formatNumber(settled)} ${escapeHtml(row.unit)}${row.remaining > 0 ? ` · sisa ${formatNumber(row.remaining)}` : ''}</span>${row.undelivered > 0 ? `<span class="block text-label text-muted">${formatNumber(row.undelivered)} tidak dikirim</span>` : ''}</span>`;
            },
        },
        { label: 'Status', render: (row) => `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>` },
        {
            label: 'Aksi',
            align: 'right',
            render: (row) => {
                const open = canReceive(row);

                return `<button type="button" class="btn btn-sm ${open ? 'btn-primary' : 'btn-secondary'}" data-receipt-open="${row.id}"
                    aria-label="${open ? 'Terima' : 'Riwayat'} ${escapeHtml(row.name)}"><i class="fa-solid ${open ? 'fa-box-open' : 'fa-clock-rotate-left'}" aria-hidden="true"></i> ${open ? 'Terima' : 'Riwayat'}</button>`;
            },
        },
    ];

    const list = table(id, {
        ...options,
        filters: ['project_id', 'pending'],
        rowClass: (row) => (row.voided ? 'opacity-60' : ''),
        rowTarget: '[data-receipt-open]',
        columns: columns.filter((column) => labels.includes(column.label)),
        onLoad: ({ items, summary }) => {
            rows = items;

            if (summary) {
                document.querySelector('[data-shipment-waiting] .stat-value')?.replaceChildren(formatNumber(summary.waiting));
                document.querySelector('[data-shipment-total] .stat-value')?.replaceChildren(formatNumber(summary.total));
            }
        },
    });

    const loadHistory = async () => {
        const item = current;
        history.innerHTML = '<li class="py-2"><span class="sr-only">Memuat riwayat…</span><span class="skeleton"></span></li>';

        try {
            const { data } = await request(`/expense-items/${item.id}/receipts`);

            if (current !== item) {
                return;
            }

            history.innerHTML = data.items.length === 0
                ? '<li class="py-3 text-muted">Belum ada penerimaan.</li>'
                : data.items.map((receipt) => historyRow(receipt, item)).join('');
        } catch (error) {
            history.innerHTML = `<li class="py-2 text-danger">${escapeHtml(error.message)}</li>`;
        }
    };

    const show = (row) => {
        current = row;
        resetForm(form);
        form.elements.expense_item_id.value = row.id;
        qty.value = row.remaining;
        all.checked = true;
        form.hidden = !canReceive(row);
        modal.querySelector('[data-receipt-name]').textContent = row.name;
        modal.querySelector('[data-receipt-bought]').textContent = `${formatNumber(row.qty)} ${row.unit}`;
        modal.querySelector('[data-receipt-received]').textContent = formatNumber(row.received);
        modal.querySelector('[data-receipt-remaining]').textContent = formatNumber(row.remaining);
        const closed = modal.querySelector('[data-receipt-closed]');
        closed.hidden = canReceive(row);
        closed.textContent = row.voided
            ? 'Pengeluaran sudah dibatalkan.'
            : row.locked
              ? 'Proyek sudah selesai atau dibatalkan, sehingga kedatangan terkunci.'
              : 'Tidak ada sisa yang ditunggu.';
        loadHistory();
    };

    document.getElementById(id).addEventListener('click', (event) => {
        const button = event.target.closest('[data-receipt-open]');

        if (button) {
            show(rows.find((row) => String(row.id) === button.dataset.receiptOpen));
            openModal('receipt-modal', button);

            if (!form.hidden) {
                qty.focus();
                qty.select();
            }
        }
    });

    all.addEventListener('change', () => {
        if (all.checked) {
            qty.value = current.remaining;
        } else {
            qty.value = '';
            qty.focus();
        }
    });
    qty.addEventListener('input', () => {
        all.checked = Number(qty.value) === current.remaining;
    });

    history.addEventListener('click', (event) => {
        const button = event.target.closest('[data-receipt-void]');

        if (button) {
            confirmRequest(button, {
                url: `/goods-receipts/${button.dataset.receiptVoid}/void`,
                message: 'Batalkan penerimaan ini? Stok berkurang lewat mutasi pembalik dan riwayatnya tetap tersimpan.',
                reason: true,
                acceptLabel: 'Batalkan penerimaan',
                onDone: async () => {
                    const itemId = current.id;
                    await list.load();
                    const fresh = rows.find((row) => row.id === itemId);

                    if (fresh) {
                        show(fresh);
                    } else {
                        closeModal('receipt-modal');
                    }
                },
            });
        }
    });

    bindForm('receipt-form', {
        onSuccess: () => {
            form.dataset.dirty = 'false';
            closeModal('receipt-modal');
            list.load();
        },
    });

    return list;
}

function canReceive(row) {
    return !row.voided && !row.locked && row.remaining > 0;
}

function historyRow(receipt, item) {
    const details = [
        receipt.received_by,
        receipt.replacement ? 'Pengganti retur' : null,
        receipt.notes,
        receipt.voided ? `Dibatalkan: ${receipt.void_reason}` : null,
    ].filter(Boolean);

    return `<li class="ship-history-row">
        <span class="ship-dot" data-voided="${receipt.voided}" aria-hidden="true"><i class="fa-solid ${receipt.voided ? 'fa-xmark' : 'fa-check'}"></i></span>
        <span class="min-w-0 flex-1 ${receipt.voided ? 'opacity-60' : ''}">
            <span class="font-medium ${receipt.voided ? 'line-through' : ''}">${formatNumber(receipt.qty)} ${escapeHtml(item.unit)} · ${escapeHtml(formatDate(receipt.received_date))}</span>
            <span class="block text-label break-words text-muted">${escapeHtml(details.join(' · '))}</span>
        </span>
        ${receipt.voided || item.locked ? '' : `<button type="button" class="btn btn-ghost btn-sm text-danger" data-receipt-void="${receipt.id}" aria-label="Batalkan penerimaan ${formatNumber(receipt.qty)} ${escapeHtml(item.unit)}">Batalkan</button>`}
    </li>`;
}

export function initShipments() {
    shipmentTable('shipments-table');
}
