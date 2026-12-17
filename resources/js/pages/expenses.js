import { escapeHtml, formatDate, formatNumber, formatRupiah } from '../ajax-helpers.js';
import { initFormControls, removeSearchable } from '../form-controls.js';
import { closeModal, confirmRequest, initAttachments, initMoneyInputs, openModal, refreshSection, request, resetForm, submitForm, table, toast } from './common.js';

function parseDecimal(val) {
    const raw = String(val ?? '').trim();
    if (!raw) return 0;
    const normalized = raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
    const num = Number(normalized);
    return Number.isFinite(num) ? num : 0;
}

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
        {
            label: 'Proyek',
            render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>`,
        },
        {
            label: 'Nama Item',
            render: (row) => (row.items_summary ? `<span class="line-clamp-2 font-medium">${escapeHtml(row.items_summary)}</span>` : '<span class="text-muted">-</span>'),
        },
        {
            label: 'Keterangan',
            render: (row) => `<span class="line-clamp-2">${escapeHtml(row.description)}</span>${row.voided ? ' <span class="badge badge-danger">Dibatalkan</span>' : ''}`,
        },
        {
            label: 'Rincian',
            render: (row) => (row.items_count > 0 ? `<span class="badge badge-info">${row.items_count} barang</span>` : `<span class="badge badge-${row.category_badge ?? 'neutral'}">${escapeHtml(row.category_label ?? 'Langsung')}</span>`),
        },
        { label: 'Biaya langsung', align: 'right', render: (row) => formatRupiah(row.direct_cost) },
        {
            label: 'Nominal',
            align: 'right',
            render: (row) => `<strong>${formatRupiah(row.amount)}</strong>${row.dp_percentage > 0 ? `<span class="block text-label text-muted">DP ${formatNumber(row.dp_percentage)}%: ${formatRupiah(row.dp_amount)}</span>` : ''}`,
        },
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
        filters: ['project_id', 'category', 'from', 'to', 'voided'],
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
 * Pratinjau grand total, ongkir, diskon, dan DP.
 *
 * @param {HTMLFormElement} form
 */
function previewExpense(form) {
    const rows = [...form.querySelectorAll('#expense-items [data-item-row]')];
    let itemsTotal = 0;

    rows.forEach((row) => {
        const subtotal = parseDecimal(row.querySelector('[data-item-qty]').value) * Number(row.querySelector('[data-money-value]').value || 0);
        row.querySelector('[data-item-subtotal]').textContent = formatRupiah(subtotal);
        itemsTotal += subtotal;
    });

    const shipping = Number(form.querySelector('[name="shipping_cost"]')?.value || 0);
    const discount = Number(form.querySelector('[name="discount_amount"]')?.value || 0);
    const directWrap = form.querySelector('[data-direct-amount-wrap]');
    const amountHidden = form.querySelector('[name="amount"]');
    const hasItems = rows.length > 0;

    if (directWrap) {
        directWrap.hidden = hasItems;
    }

    let grandTotal = 0;
    if (hasItems) {
        grandTotal = Math.max(0, Math.round((itemsTotal + shipping - discount) * 100) / 100);
        if (amountHidden) {
            amountHidden.value = grandTotal > 0 ? String(grandTotal) : '';
        }
    } else {
        const manualAmount = Number(amountHidden?.value || 0);
        grandTotal = manualAmount > 0 ? manualAmount : Math.max(0, Math.round((shipping - discount) * 100) / 100);
    }

    const dpPct = parseDecimal(form.querySelector('[name="dp_percentage"]')?.value);
    const dpAmount = dpPct > 0 ? Math.round(grandTotal * (dpPct / 100) * 100) / 100 : 0;
    const restAmount = Math.max(0, Math.round((grandTotal - dpAmount) * 100) / 100);

    form.querySelector('[data-items-total]')?.replaceChildren(formatRupiah(itemsTotal));
    form.querySelector('[data-expense-shipping]')?.replaceChildren(formatRupiah(shipping));
    form.querySelector('[data-expense-discount]')?.replaceChildren(`-${formatRupiah(discount)}`);
    form.querySelector('[data-expense-grand]')?.replaceChildren(formatRupiah(grandTotal));
    form.querySelector('[data-expense-bar-total]')?.replaceChildren(formatRupiah(grandTotal));

    const dpRow = form.querySelector('[data-expense-dp-row]');
    const restRow = form.querySelector('[data-expense-rest-row]');
    if (dpRow && restRow) {
        dpRow.hidden = dpPct <= 0;
        restRow.hidden = dpPct <= 0;
        form.querySelector('[data-expense-dp-pct]')?.replaceChildren(formatNumber(dpPct));
        form.querySelector('[data-expense-dp-val]')?.replaceChildren(formatRupiah(dpAmount));
        form.querySelector('[data-expense-rest-val]')?.replaceChildren(formatRupiah(restAmount));
    }

    const noItems = form.querySelector('[data-no-items]');
    if (noItems) {
        noItems.hidden = hasItems;
    }
}

function syncCategoryUi(form) {
    const category = form.querySelector('[data-expense-category]')?.value ?? 'proyek';
    const isMulti = category === 'multi_proyek';
    const multiHint = form.querySelector('[data-multi-project-hint]');
    if (multiHint) {
        multiHint.hidden = !isMulti;
    }

    form.querySelectorAll('[data-item-project-wrap]').forEach((wrap) => {
        wrap.hidden = !isMulti;
    });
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
    let orderItemsByProject = new Map();

    const fetchOrderItems = async (projectId) => {
        if (!projectId) {
            return [];
        }
        if (orderItemsByProject.has(String(projectId))) {
            return orderItemsByProject.get(String(projectId));
        }

        try {
            const items = (await request(`/projects/${projectId}/order-items`)).data.items;
            orderItemsByProject.set(String(projectId), items);
            return items;
        } catch (error) {
            toast(error.message, 'error');
            return [];
        }
    };

    const fillOrderItems = async (select, projectId) => {
        const items = await fetchOrderItems(projectId);
        const selected = select.value;
        const kept = select.selectedOptions[0];
        select.replaceChildren(select.options[0], ...items.map((item) => new Option(`${item.order} · ${item.name}`, item.id)));

        if (selected && ![...select.options].some((option) => option.value === selected)) {
            select.append(kept);
        }

        select.value = selected;
        select.dispatchEvent(new CustomEvent('app:sync'));
    };

    const resolveRowProject = (form, row) => {
        const rowProject = row?.querySelector('[data-item-project]')?.value;
        if (rowProject) {
            return rowProject;
        }
        return form.querySelector('[name="project_id"]')?.value || form.dataset.project || '';
    };

    const loadAllOrderItems = async (form) => {
        const rows = [...form.querySelectorAll('#expense-items [data-item-row]')];
        await Promise.all(rows.map((row) => fillOrderItems(row.querySelector('[data-item-order]'), resolveRowProject(form, row))));
    };

    const initForm = () => {
        const form = document.getElementById('expense-form');

        if (form) {
            initMoneyInputs(form);
            syncCategoryUi(form);
            previewExpense(form);
            loadAllOrderItems(form);
        }
    };

    const refresh = async () => {
        orderItemsByProject = new Map();
        await refreshSection('#expense-detail');
        initForm();
    };

    const suggest = async (select) => {
        const row = select.closest('[data-item-row]');
        const note = row.querySelector('[data-item-suggestion]');
        const projectId = resolveRowProject(select.form, row);
        const items = await fetchOrderItems(projectId);
        const item = items.find((option) => String(option.id) === select.value);
        note.hidden = true;

        if (!item) {
            return;
        }

        row.querySelector('[data-item-name]').value = item.name;
        row.querySelector('[data-item-unit]').value = item.unit;

        try {
            const { data } = await request(`/order-items/${item.id}/purchase-suggestion`);

            if (select.value !== String(item.id)) {
                return;
            }

            // Jangan otomatis melebihkan qty dengan cadangan; isi sesuai kebutuhan aktual, tampilkan rekomendasi saja.
            const exactNeed = Math.max(0, Number(data.exact_need ?? (data.need - data.incoming)));
            row.querySelector('[data-item-qty]').value = exactNeed > 0 ? formatNumber(exactNeed) : '1';

            const incoming = data.incoming > 0 ? ` − ${formatNumber(data.incoming)} sudah dibeli dan belum datang` : '';
            const spare = data.reserve_covered > 0 ? ` − ${formatNumber(data.reserve_covered)} cadangan sudah ada` : '';
            note.textContent = data.suggested > 0
                ? `Kebutuhan belum terpenuhi: ${formatNumber(exactNeed)}${incoming}. Rekomendasi dengan cadangan (+${formatNumber(data.reserve)}${spare}): ${formatNumber(data.suggested)}. Qty tidak dilebihkan otomatis, silakan ubah bila perlu.`
                : 'Tidak perlu membeli lagi: barang yang sudah ada dan yang belum datang mencukupi kebutuhan.';
            note.hidden = false;
            previewExpense(select.form);
        } catch (error) {
            toast(error.message, 'error');
        }
    };

    initForm();
    initAttachments(refresh);
    initUpload(refresh);

    const query = new URLSearchParams(window.location.search);

    if (query.get('edit') === '1') {
        query.delete('edit');
        history.replaceState(null, '', `${window.location.pathname}${query.size ? `?${query}` : ''}`);
        setTimeout(() => document.querySelector('[data-expense-edit]')?.click());
    }

    document.addEventListener('input', (event) => {
        const form = event.target.closest('#expense-form');

        if (form) {
            previewExpense(form);
        }
    });

    document.addEventListener('change', async (event) => {
        const form = event.target.closest('#expense-form');
        if (!form) {
            return;
        }

        if (event.target.matches('[data-expense-category]')) {
            syncCategoryUi(form);
        } else if (event.target.matches('[data-item-order]')) {
            suggest(event.target);
        } else if (event.target.matches('[data-item-project]')) {
            const row = event.target.closest('[data-item-row]');
            const orderSelect = row.querySelector('[data-item-order]');
            orderSelect.value = '';
            row.querySelector('[data-item-suggestion]').hidden = true;
            await fillOrderItems(orderSelect, resolveRowProject(form, row));
        } else if (event.target.matches('#expense-form [name="project_id"]')) {
            form.querySelectorAll('#expense-items [data-item-row]').forEach((row) => {
                if (!row.querySelector('[data-item-project]')?.value) {
                    const select = row.querySelector('[data-item-order]');
                    select.value = '';
                    select.dispatchEvent(new CustomEvent('app:sync'));
                    row.querySelector('[data-item-suggestion]').hidden = true;
                }
            });
            await loadAllOrderItems(form);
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
            syncCategoryUi(form);
            previewExpense(form);
            form.scrollIntoView({ block: 'start' });
            form.querySelector('[name="description"]')?.focus({ preventScroll: true });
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
            const form = target.form;
            const rows = document.getElementById('expense-items');
            const index = Math.max(-1, ...[...rows.children].map((row) => Number(row.dataset.itemRow))) + 1;
            rows.insertAdjacentHTML('beforeend', document.getElementById('expense-item-template').innerHTML.replaceAll('__INDEX__', index));
            const row = rows.lastElementChild;
            initMoneyInputs(row);
            initFormControls(row);
            syncCategoryUi(form);
            await fillOrderItems(row.querySelector('[data-item-order]'), resolveRowProject(form, row));
            previewExpense(form);
            row.querySelector('[data-item-name]')?.focus();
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
        previewExpense(event.target);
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
