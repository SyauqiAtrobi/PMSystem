import { appUrl, escapeHtml, formatDate, formatNumber } from '../ajax-helpers.js';
import { bindForm, closeModal, confirmRequest, openModal, request, resetForm, setMethod, table, toast } from './common.js';

function parseDecimal(val) {
    const raw = String(val ?? '').trim();
    if (!raw) return 0;
    const normalized = raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
    const num = Number(normalized);
    return Number.isFinite(num) ? num : 0;
}

/**
 * Daftar kedatangan beserta modal terima, ubah penerimaan, retur/refund, riwayat, dan bulk receive.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function shipmentTable(id, options = {}) {
    const root = document.getElementById(id);
    const labels = [...root.querySelectorAll('th')].map((header) => header.textContent.trim());
    const modal = document.getElementById('receipt-modal');
    const form = document.getElementById('receipt-form');
    const returnForm = document.getElementById('receipt-return-form');
    const history = modal.querySelector('[data-receipt-history]');
    const qty = form.elements.qty;
    const all = form.querySelector('[data-receipt-all]');
    const allWrap = form.querySelector('[data-receipt-all-wrap]');
    const editBanner = modal.querySelector('[data-receipt-editing-banner]');
    let rows = [];
    let current = null;
    let currentHistory = [];
    let editingReceiptId = null;

    const columns = [
        {
            label: 'Barang',
            render: (row) => `<span class="ship-name"><span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span><span class="min-w-0"><strong class="block break-words">${escapeHtml(row.name)}</strong><span class="block text-label text-muted">${formatNumber(row.qty)} ${escapeHtml(row.unit)} dibeli</span></span></span>`,
        },
        { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
        {
            label: 'Penerimaan',
            render: (row) => {
                const settled = Math.max(row.qty - row.undelivered, 0.001);
                const percent = Math.min(100, Math.round((row.received / settled) * 100));

                return `<span class="ship-progress"><span class="progress-bar" data-done="${row.remaining <= 0.0001}" style="--v:${percent}%"><span></span></span>
                    <span class="text-label tabular-nums">${formatNumber(row.received)} / ${formatNumber(row.qty - row.undelivered)} ${escapeHtml(row.unit)}${row.remaining > 0.0001 ? ` · sisa ${formatNumber(row.remaining)}` : ''}</span>${row.undelivered > 0.0001 ? `<span class="block text-label text-muted">${formatNumber(row.undelivered)} tidak dikirim</span>` : ''}</span>`;
            },
        },
        { label: 'Status', render: (row) => `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>` },
        {
            label: 'Aksi',
            align: 'right',
            render: (row) => {
                const open = canReceive(row);

                return `<button type="button" class="btn btn-sm ${open ? 'btn-primary' : 'btn-secondary'}" data-receipt-open="${row.id}"
                    aria-label="${open ? 'Terima' : 'Kelola'} ${escapeHtml(row.name)}"><i class="fa-solid ${open ? 'fa-box-open' : 'fa-pen-to-square'}" aria-hidden="true"></i> ${open ? 'Terima' : 'Kelola'}</button>`;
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

    const switchTab = (tabName) => {
        modal.querySelectorAll('[data-receipt-tab]').forEach((btn) => {
            const active = btn.dataset.receiptTab === tabName;
            btn.className = `btn btn-sm ${active ? 'btn-primary' : 'btn-secondary'}`;
        });
        modal.querySelectorAll('[data-receipt-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.receiptPanel !== tabName;
        });
    };

    const setCreateMode = (row) => {
        editingReceiptId = null;
        resetForm(form);
        setMethod(form, 'POST');
        form.action = appUrl('/goods-receipts');
        form.elements.expense_item_id.value = row.id;
        qty.value = row.remaining > 0 ? formatNumber(row.remaining) : '';
        all.checked = true;
        if (allWrap) allWrap.hidden = false;
        if (editBanner) editBanner.hidden = true;
        form.querySelector('[data-label]').textContent = 'Simpan penerimaan';
        form.hidden = !canReceive(row);
    };

    const setEditMode = (receipt) => {
        editingReceiptId = receipt.id;
        resetForm(form);
        setMethod(form, 'PUT');
        form.action = appUrl(`/goods-receipts/${receipt.id}`);
        form.elements.expense_item_id.value = current.id;
        qty.value = formatNumber(receipt.qty);
        form.elements.received_date.value = receipt.received_date ?? '';
        form.elements.notes.value = receipt.notes ?? '';
        if (allWrap) allWrap.hidden = true;
        if (editBanner) editBanner.hidden = false;
        form.querySelector('[data-label]').textContent = 'Simpan perubahan';
        form.hidden = false;
        modal.querySelector('[data-receipt-closed]').hidden = true;
        switchTab('receive');
        qty.focus();
        qty.select();
    };

    const loadHistory = async () => {
        const item = current;
        history.innerHTML = '<li class="py-2"><span class="sr-only">Memuat riwayat…</span><span class="skeleton"></span></li>';

        try {
            const { data } = await request(`/expense-items/${item.id}/receipts`);

            if (current !== item) {
                return;
            }

            currentHistory = data.items;
            history.innerHTML = data.items.length === 0
                ? '<li class="py-3 text-muted">Belum ada penerimaan.</li>'
                : data.items.map((receipt) => historyRow(receipt, item)).join('');
        } catch (error) {
            history.innerHTML = `<li class="py-2 text-danger">${escapeHtml(error.message)}</li>`;
        }
    };

    const show = (row) => {
        current = row;
        switchTab('receive');
        setCreateMode(row);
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
              : 'Tidak ada sisa yang ditunggu. Anda masih bisa mengubah atau membatalkan riwayat di bawah.';

        const returnTab = modal.querySelector('[data-receipt-return-tab]');
        if (returnTab && returnForm) {
            returnTab.hidden = !row.can_return;
            resetForm(returnForm);
            returnForm.elements.expense_item_id.value = row.id;
            const defaultUndelivered = row.remaining > 0.0001 ? '1' : '0';
            returnForm.elements.is_undelivered.value = defaultUndelivered;
            returnForm.elements.qty.value = formatNumber(defaultUndelivered === '1' ? row.remaining : row.available_stock);
        }

        loadHistory();
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-receipt-open]');

        if (button) {
            show(rows.find((row) => String(row.id) === button.dataset.receiptOpen));
            openModal('receipt-modal', button);

            if (!form.hidden) {
                qty.focus();
                qty.select();
            }
        }

        const bulkBtn = event.target.closest('[data-shipment-bulk-receive]');
        if (bulkBtn) {
            const ids = list.getSelectedIds();
            if (ids.length === 0) {
                return;
            }
            confirmRequest(bulkBtn, {
                url: '/shipments/bulk-receive',
                method: 'POST',
                danger: false,
                message: `Catat penerimaan semua sisa barang untuk ${ids.length} item terpilih?`,
                acceptLabel: 'Terima terpilih',
                body: { ids },
                onDone: () => {
                    list.clearSelection();
                    list.load();
                },
            });
        }
    });

    modal.addEventListener('click', (event) => {
        const tabBtn = event.target.closest('[data-receipt-tab]');
        if (tabBtn) {
            switchTab(tabBtn.dataset.receiptTab);
            return;
        }

        if (event.target.closest('[data-receipt-edit-cancel]') && current) {
            show(current);
        }
    });

    all.addEventListener('change', () => {
        if (all.checked) {
            qty.value = formatNumber(current.remaining);
        } else {
            qty.value = '';
            qty.focus();
        }
    });
    qty.addEventListener('input', () => {
        all.checked = Math.abs(parseDecimal(qty.value) - current.remaining) < 0.0001;
    });

    returnForm?.querySelector('[data-return-undelivered]')?.addEventListener('change', (event) => {
        if (!current) return;
        const undelivered = event.target.value === '1';
        returnForm.elements.qty.value = formatNumber(undelivered ? current.remaining : current.available_stock);
        if (undelivered) {
            returnForm.elements.resolution.value = 'refund';
        }
    });

    history.addEventListener('click', (event) => {
        const editBtn = event.target.closest('[data-receipt-edit]');
        if (editBtn) {
            const receipt = currentHistory.find((r) => String(r.id) === editBtn.dataset.receiptEdit);
            if (receipt) {
                setEditMode(receipt);
            }
            return;
        }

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
        onSuccess: async () => {
            form.dataset.dirty = 'false';
            const wasEditing = editingReceiptId !== null;
            if (wasEditing) {
                const itemId = current.id;
                await list.load();
                const fresh = rows.find((row) => row.id === itemId);
                if (fresh) {
                    show(fresh);
                } else {
                    closeModal('receipt-modal');
                }
            } else {
                closeModal('receipt-modal');
                list.load();
            }
        },
    });

    if (returnForm) {
        bindForm('receipt-return-form', {
            onSuccess: () => {
                returnForm.dataset.dirty = 'false';
                closeModal('receipt-modal');
                list.load();
            },
        });
    }

    return list;
}

function canReceive(row) {
    return !row.voided && !row.locked && row.remaining > 0.0001;
}

function historyRow(receipt, item) {
    const details = [
        receipt.received_by,
        receipt.replacement ? 'Pengganti retur' : null,
        receipt.notes,
        receipt.voided ? `Dibatalkan: ${receipt.void_reason}` : null,
    ].filter(Boolean);

    const actions = receipt.voided || item.locked
        ? ''
        : `<span class="flex items-center gap-1 shrink-0">
            ${receipt.replacement ? '' : `<button type="button" class="btn btn-ghost btn-sm" data-receipt-edit="${receipt.id}" aria-label="Ubah penerimaan ${formatNumber(receipt.qty)} ${escapeHtml(item.unit)}">Ubah</button>`}
            <button type="button" class="btn btn-ghost btn-sm text-danger" data-receipt-void="${receipt.id}" aria-label="Batalkan penerimaan ${formatNumber(receipt.qty)} ${escapeHtml(item.unit)}">Batalkan</button>
           </span>`;

    return `<li class="ship-history-row">
        <span class="ship-dot" data-voided="${receipt.voided}" aria-hidden="true"><i class="fa-solid ${receipt.voided ? 'fa-xmark' : 'fa-check'}"></i></span>
        <span class="min-w-0 flex-1 ${receipt.voided ? 'opacity-60' : ''}">
            <span class="font-medium ${receipt.voided ? 'line-through' : ''}">${formatNumber(receipt.qty)} ${escapeHtml(item.unit)} · ${escapeHtml(formatDate(receipt.received_date))}</span>
            <span class="block text-label break-words text-muted">${escapeHtml(details.join(' · '))}</span>
        </span>
        ${actions}
    </li>`;
}

export function initShipments() {
    shipmentTable('shipments-table');
}
