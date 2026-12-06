import { escapeHtml, formatDate, formatNumber, formatRupiah } from '../ajax-helpers.js';
import { initFormControls, removeSearchable } from '../form-controls.js';
import { closeModal, confirmRequest, initAttachments, initMoneyInputs, openModal, refreshSection, request, resetForm, submitForm, table, toast } from './common.js';

/**
 * Dipakai halaman Pengeluaran dan tab Pengeluaran pada proyek.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function expenseTable(id, options = {}) {
    const root = document.getElementById(id);
    const labels = [...root.querySelectorAll('th')].map((header) => header.textContent.trim());
    const columns = [
        { label: 'Kode', render: (row) => `<a class="code-chip" href="${escapeHtml(row.url)}">${escapeHtml(row.code)}</a>` },
        {
            label: 'Tanggal',
            render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.expense_date))}</span>`,
        },
        { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
        {
            label: 'Keterangan',
            render: (row) => `<span class="line-clamp-2">${escapeHtml(row.description)}</span>${row.voided ? ' <span class="badge badge-danger">Dibatalkan</span>' : ''}`,
        },
        {
            label: 'Rincian',
            render: (row) => (row.items_count > 0 ? `<span class="badge badge-info">${row.items_count} barang</span>` : '<span class="text-muted">Tanpa rincian</span>'),
        },
        { label: 'Biaya langsung', align: 'right', render: (row) => formatRupiah(row.direct_cost) },
        { label: 'Nominal', align: 'right', render: (row) => `<strong>${formatRupiah(row.amount)}</strong>` },
        {
            label: 'Aksi',
            align: 'right',
            render: (row) =>
                row.can_edit
                    ? `<a class="btn btn-secondary btn-sm" href="${escapeHtml(row.url)}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>`
                    : '<span class="text-muted">-</span>',
        },
    ];

    return table(id, {
        ...options,
        filters: ['project_id', 'from', 'to', 'voided'],
        rowClass: (row) => (row.voided ? 'opacity-60' : ''),
        rowHref: (row) => row.url,
        columns: columns.filter((column) => labels.includes(column.label)),
        onLoad: ({ summary }) => {
            if (summary) {
                document.querySelector('[data-expense-total] .stat-value')?.replaceChildren(formatRupiah(summary.amount));
                document.querySelector('[data-expense-direct] .stat-value')?.replaceChildren(formatRupiah(summary.direct_cost));
            }
        },
    });
}

export function initExpenses() {
    expenseTable('expenses-table');
}

/**
 * Pratinjau saja; batas nominal tetap diperiksa server (AC-EXPENSE-003).
 *
 * @param {HTMLFormElement} form
 */
function previewExpense(form) {
    const rows = [...form.querySelectorAll('[data-item-row]')];
    let total = 0;

    rows.forEach((row) => {
        const subtotal = Number(row.querySelector('[data-item-qty]').value) * Number(row.querySelector('[data-money-value]').value);
        row.querySelector('[data-item-subtotal]').textContent = formatRupiah(subtotal);
        total += subtotal;
    });

    const rest = Math.round((Number(form.querySelector('[name="amount"]').value) - total) * 100) / 100;
    const label = form.querySelector('[data-direct-label]');
    form.querySelector('[data-items-total]').textContent = formatRupiah(total);
    form.querySelector('[data-direct-cost]').textContent = formatRupiah(Math.abs(rest));
    label.textContent = rest < 0 ? 'Rincian melebihi nominal nota' : 'Biaya langsung';
    label.parentElement.classList.toggle('text-danger', rest < 0);
    form.querySelector('[data-no-items]').hidden = rows.length > 0;
}

/**
 * Modal unggah nota pada halaman detail.
 *
 * @param {() => Promise<void>} refresh
 */
function initUpload(refresh) {
    const form = document.getElementById('expense-upload-form');

    if (!form) {
        return;
    }

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-upload-open]');

        if (trigger) {
            resetForm(form);
            openModal('expense-upload-modal', trigger);
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        await submitForm(form, {
            method: 'POST',
            onSuccess: () => {
                closeModal('expense-upload-modal');
                refresh();
            },
        });
    });
}

export function initExpenseShow() {
    let orderItems = [];

    const fillOrderItems = (select) => {
        const selected = select.value;
        // Item yang terpilih tetap ada walaupun pesanannya sudah dibatalkan.
        const kept = select.selectedOptions[0];
        select.replaceChildren(select.options[0], ...orderItems.map((item) => new Option(`${item.order} · ${item.name}`, item.id)));

        if (selected && ![...select.options].some((option) => option.value === selected)) {
            select.append(kept);
        }

        select.value = selected;
        select.dispatchEvent(new CustomEvent('app:sync'));
    };

    const loadOrderItems = async (form) => {
        const projectId = form.dataset.project ?? form.querySelector('[name="project_id"]').value;
        orderItems = [];

        if (projectId) {
            try {
                orderItems = (await request(`/projects/${projectId}/order-items`)).data.items;
            } catch (error) {
                toast(error.message, 'error');
            }
        }

        form.querySelectorAll('[data-item-order]').forEach(fillOrderItems);
    };

    const initForm = () => {
        const form = document.getElementById('expense-form');

        if (form) {
            initMoneyInputs(form);
            previewExpense(form);
            loadOrderItems(form);
        }
    };

    const refresh = async () => {
        await refreshSection('#expense-detail');
        initForm();
    };

    const suggest = async (select) => {
        const row = select.closest('[data-item-row]');
        const note = row.querySelector('[data-item-suggestion]');
        const item = orderItems.find((option) => String(option.id) === select.value);
        note.hidden = true;

        if (!item) {
            return;
        }

        row.querySelector('[data-item-name]').value = item.name;
        row.querySelector('[data-item-unit]').value = item.unit;

        try {
            const { data } = await request(`/order-items/${item.id}/purchase-suggestion`);

            // Pilihan bisa sudah berganti selama menunggu server.
            if (select.value !== String(item.id)) {
                return;
            }

            row.querySelector('[data-item-qty]').value = Math.max(1, data.suggested);
            const incoming = data.incoming > 0 ? ` − ${formatNumber(data.incoming)} sudah dibeli dan belum datang` : '';
            const spare = data.reserve_covered > 0 ? ` − ${formatNumber(data.reserve_covered)} cadangan sudah ada` : '';
            note.textContent = data.suggested > 0
                ? `Saran ${formatNumber(data.suggested)} = kebutuhan yang belum terpenuhi ${formatNumber(data.need)} + cadangan ${formatNumber(data.reserve)}${spare}${incoming}. Boleh diubah.`
                : 'Tidak perlu membeli lagi: barang yang sudah ada dan yang belum datang mencukupi kebutuhan beserta cadangan.';
            note.hidden = false;
            previewExpense(select.form);
        } catch (error) {
            toast(error.message, 'error');
        }
    };

    initForm();
    initAttachments(refresh);
    initUpload(refresh);

    // Tombol "Ubah" di daftar membuka halaman ini langsung dalam mode edit.
    const query = new URLSearchParams(window.location.search);

    if (query.get('edit') === '1') {
        query.delete('edit');
        history.replaceState(null, '', `${window.location.pathname}${query.size ? `?${query}` : ''}`);
        // Dijalankan setelah pendengar klik di bawah terpasang.
        setTimeout(() => document.querySelector('[data-expense-edit]')?.click());
    }

    document.addEventListener('input', (event) => {
        const form = event.target.closest('#expense-form');

        if (form) {
            previewExpense(form);
        }
    });

    document.addEventListener('change', async (event) => {
        if (event.target.matches('[data-item-order]')) {
            suggest(event.target);
        } else if (event.target.matches('#expense-form [name="project_id"]')) {
            event.target.form.querySelectorAll('[data-item-order]').forEach((select) => {
                select.value = '';
                select.dispatchEvent(new CustomEvent('app:sync'));
                select.closest('[data-item-row]').querySelector('[data-item-suggestion]').hidden = true;
            });
            await loadOrderItems(event.target.form);
        }
    });

    document.addEventListener('click', async (event) => {
        const target = event.target.closest('button');

        if (!target) {
            return;
        }

        if (target.matches('[data-expense-edit]')) {
            const form = document.getElementById('expense-form');
            form.hidden = false;
            form.scrollIntoView({ block: 'start' });
            form.querySelector('[data-money-input]').focus({ preventScroll: true });
        } else if (target.matches('[data-expense-edit-cancel]')) {
            await refresh();
            document.querySelector('[data-expense-edit]')?.focus();
        } else if (target.matches('[data-expense-void]')) {
            confirmRequest(target, {
                url: target.dataset.expenseVoid,
                message: 'Batalkan pengeluaran ini? Datanya tetap tersimpan, tetapi keluar dari total.',
                reason: true,
                acceptLabel: 'Batalkan pengeluaran',
                onDone: refresh,
            });
        } else if (target.matches('[data-item-add]')) {
            const rows = document.getElementById('expense-items');
            const index = Math.max(-1, ...[...rows.children].map((row) => Number(row.dataset.itemRow))) + 1;
            rows.insertAdjacentHTML('beforeend', document.getElementById('expense-item-template').innerHTML.replaceAll('__INDEX__', index));
            const row = rows.lastElementChild;
            initMoneyInputs(row);
            initFormControls(row);
            fillOrderItems(row.querySelector('[data-item-order]'));
            previewExpense(target.form);
            row.querySelector('[data-ss-trigger]').focus();
        } else if (target.matches('[data-item-remove]')) {
            const form = target.form;
            const row = target.closest('[data-item-row]');
            removeSearchable(row);
            row.remove();
            previewExpense(form);
            form.querySelector('[data-item-add]').focus();
        }
    });

    document.addEventListener('submit', async (event) => {
        if (event.target.id !== 'expense-form') {
            return;
        }

        event.preventDefault();
        await submitForm(event.target, {
            method: 'POST',
            onSuccess: (payload) => {
                if (payload.data?.id) {
                    window.location.href = payload.data.url;
                } else {
                    refresh();
                }
            },
        });
    });
}
