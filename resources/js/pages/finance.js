import { appUrl, escapeHtml, formatDate, formatRupiah } from '../ajax-helpers.js';
import {
    bindForm,
    closeModal,
    fillForm,
    initAttachments,
    initConfirmButtons,
    initSectionForms,
    openModal,
    request,
    resetForm,
    setMethod,
    table,
    toast,
} from './common.js';

function showSummary(summary) {
    const notes = {
        income: `Termasuk refund supplier ${formatRupiah(summary.refund_in)}`,
        expense: `Proyek ${formatRupiah(summary.project_expenses)} · umum ${formatRupiah(summary.general_expenses)} · refund ${formatRupiah(summary.refund_out)}`,
        net: 'Kas masuk dikurangi kas keluar sesuai filter',
    };

    Object.entries(notes).forEach(([key, note]) => {
        document.querySelector(`[data-summary="${key}"]`).textContent = formatRupiah(summary[key]);
        document.querySelector(`[data-summary-note="${key}"]`).textContent = note;
    });
}

function fileLink(file) {
    return `<a class="link-action max-w-full" href="${escapeHtml(file.url)}" target="_blank" rel="noopener"><span class="truncate">${escapeHtml(file.name)}</span></a>`;
}

function describe(row) {
    const extra = [row.category, row.order ? `Pesanan ${row.order}` : null, row.creator ? `Dicatat ${row.creator}` : null].filter(Boolean).join(' · ');

    return `<div class="min-w-0">
        <span class="break-words">${escapeHtml(row.description ?? '-')}</span>
        ${extra ? `<span class="block text-label text-muted">${escapeHtml(extra)}</span>` : ''}
        ${row.files.map(fileLink).join('<br>')}
    </div>`;
}

function actions(row) {
    if (row.source !== 'umum') {
        return row.source_url
            ? `<a class="btn btn-secondary btn-sm" href="${escapeHtml(row.source_url)}"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Buka sumber</a>`
            : '<span class="text-muted">Dari modul lain</span>';
    }

    if (!row.can_edit) {
        return '<span class="text-muted">-</span>';
    }

    return `<div class="flex flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
        <button type="button" class="btn btn-ghost btn-sm text-danger" data-confirm-url="/financial-transactions/${row.id}/void" data-needs-reason
            data-accept="Batalkan transaksi" data-message="Batalkan ${escapeHtml(row.code)} sebesar ${formatRupiah(row.amount)}? Nilainya tidak dihitung lagi pada kas."
            aria-label="Batalkan ${escapeHtml(row.code)}" title="Batalkan"><i class="fa-solid fa-ban" aria-hidden="true"></i></button>
        <button type="button" class="btn btn-secondary btn-sm" data-finance-edit="${row.id}" aria-label="Ubah ${escapeHtml(row.code)}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>
    </div>`;
}

export function initFinance() {
    const form = document.getElementById('finance-form');
    let rows = [];

    const list = table('finance-table', {
        filters: ['project_id', 'source', 'type', 'category_id', 'from', 'to'],
        onLoad: (data) => {
            rows = data.items;
            showSummary(data.summary);
        },
        columns: [
            {
                label: 'Kode',
                render: (row) => (row.source_url
                    ? `<a class="code-chip" href="${escapeHtml(row.source_url)}">${escapeHtml(row.code)}</a>`
                    : `<span class="code-chip">${escapeHtml(row.code)}</span>`),
            },
            { label: 'Tanggal', render: (row) => `<span class="inline-flex items-center gap-1.5 whitespace-nowrap"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.date))}</span>` },
            {
                label: 'Sumber',
                render: (row) => `<span class="inline-flex flex-wrap gap-1"><span class="badge badge-neutral">${escapeHtml(row.source_label)}</span><span class="badge badge-${row.type === 'masuk' ? 'success' : 'warning'}">${escapeHtml(row.type_label)}</span></span>`,
            },
            { label: 'Proyek', render: (row) => (row.project ? `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project)}</span>` : '<span class="text-muted">-</span>') },
            { label: 'Keterangan', render: describe },
            {
                label: 'Nominal',
                align: 'right',
                render: (row) => `<strong class="whitespace-nowrap ${row.type === 'masuk' ? 'text-success' : 'text-danger'}">${row.type === 'masuk' ? '+' : '−'}${formatRupiah(row.amount)}</strong>`,
            },
            ...(form ? [{ label: 'Aksi', align: 'right', render: actions }] : []),
        ],
    });

    if (form) {
        initManage(form, list, () => rows);
    }
}

function initManage(form, list, currentRows) {
    const fields = form.elements;
    const orderOptions = [...fields.order_id.options].slice(1);
    const redirect = form.querySelector('[data-finance-redirect]');
    const categoryList = document.getElementById('category-list');
    let categories = [];
    let editing = null;

    /** Pesanan mengikuti proyek, kategori mengikuti jenis, dan pengeluaran proyek diarahkan ke modul Pengeluaran. */
    const sync = () => {
        const isExpense = fields.type.value === 'keluar';
        const projectId = fields.project_id.value;
        const order = fields.order_id.value;
        const category = fields.category_id.value;
        const toExpense = isExpense && projectId !== '';

        fields.order_id.replaceChildren(
            fields.order_id.options[0],
            ...orderOptions.filter((option) => !isExpense && option.dataset.project === projectId),
        );
        fields.order_id.value = order;
        fields.order_id.selectedIndex = Math.max(fields.order_id.selectedIndex, 0);
        fields.order_id.dispatchEvent(new CustomEvent('app:sync'));
        form.querySelector('[data-finance-order]').hidden = isExpense || projectId === '';
        redirect.hidden = !toExpense;
        form.querySelector('[data-finance-fields]').hidden = toExpense;

        const link = redirect.querySelector('a');

        if (link && toExpense) {
            link.href = `${link.pathname}?project_id=${projectId}`;
        }

        fields.category_id.innerHTML = '<option value="">Pilih kategori</option>' + categories
            .filter((row) => row.type === fields.type.value && (row.is_active || row.id === editing?.category_id))
            .map((row) => `<option value="${row.id}">${escapeHtml(row.name)}${row.is_active ? '' : ' (nonaktif)'}</option>`)
            .join('');
        fields.category_id.value = category;
        fields.category_id.selectedIndex = Math.max(fields.category_id.selectedIndex, 0);
        fields.category_id.dispatchEvent(new CustomEvent('app:sync'));
    };

    const showCategories = () => {
        const filter = document.querySelector('[data-filter="category_id"]');
        const selected = filter.value;

        filter.replaceChildren(filter.options[0]);
        filter.insertAdjacentHTML('beforeend', categories
            .map((row) => `<option value="${row.id}">${escapeHtml(row.name)} (${escapeHtml(row.type_label)})</option>`)
            .join(''));
        filter.value = selected;

        categoryList.innerHTML = categories.map((row) => `
            <form method="POST" action="/financial-categories/${row.id}" data-section-form class="flex flex-wrap items-end gap-2" novalidate>
                <input type="hidden" name="_method" value="PUT">
                <input type="hidden" name="is_active" value="0">
                <div class="min-w-40 flex-1">
                    <label class="label" for="category-${row.id}">${escapeHtml(row.type_label)}</label>
                    <input id="category-${row.id}" name="name" class="input" value="${escapeHtml(row.name)}" required>
                </div>
                <label class="inline-flex min-h-11 items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" class="size-5" ${row.is_active ? 'checked' : ''}> Aktif
                </label>
                <button type="submit" class="btn btn-secondary" aria-label="Simpan kategori ${escapeHtml(row.name)}"><span data-label>Simpan</span></button>
            </form>`).join('');
        sync();
    };

    const loadCategories = async () => {
        try {
            categories = (await request(categoryList.dataset.url)).data.items;
            showCategories();
        } catch (error) {
            toast(error.message ?? 'Kategori gagal dimuat.', 'error');
        }
    };

    const showFiles = (files) => {
        form.querySelector('[data-finance-files]').innerHTML = files.map((file) => `
            <li class="flex items-center justify-between gap-2"><span class="min-w-0">${fileLink(file)}</span>
                <button type="button" class="btn btn-ghost btn-sm text-danger" data-attachment-delete="${file.id}" aria-label="Hapus ${escapeHtml(file.name)}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
            </li>`).join('');
    };

    const open = (row, trigger) => {
        editing = row;
        resetForm(form);
        setMethod(form, row ? 'PUT' : 'POST');
        form.action = appUrl(row ? `/financial-transactions/${row.id}` : '/financial-transactions');
        document.getElementById('finance-modal-title').textContent = row ? `Ubah ${row.code}` : 'Catat transaksi';
        showFiles(row?.files ?? []);

        if (row) {
            fillForm(form, { type: row.type, project_id: row.project_id });
        }

        sync();

        if (row) {
            fillForm(form, {
                order_id: row.order_id,
                category_id: row.category_id,
                transaction_date: row.date,
                amount: row.amount,
                description: row.description,
            });
        }

        form.dataset.dirty = 'false';
        openModal('finance-modal', trigger);
        document.getElementById('finance-type')?.focus();
    };

    fields.type.addEventListener('change', sync);
    fields.project_id.addEventListener('change', sync);
    redirect.querySelector('a')?.addEventListener('click', () => {
        form.dataset.dirty = 'false';
    });

    document.addEventListener('click', (event) => {
        const create = event.target.closest('[data-finance-create]');
        const edit = event.target.closest('[data-finance-edit]');
        const category = event.target.closest('[data-category-open]');

        if (create) {
            open(null, create);
        } else if (edit) {
            open(currentRows().find((row) => row.source === 'umum' && row.id === Number(edit.dataset.financeEdit)), edit);
        } else if (category) {
            openModal('category-modal', category);
        }
    });

    bindForm('finance-form', {
        onSuccess: () => {
            form.dataset.dirty = 'false';
            closeModal('finance-modal');
            list.load();
        },
    });
    bindForm('category-form', {
        onSuccess: () => {
            resetForm(document.getElementById('category-form'));
            loadCategories();
        },
    });

    initConfirmButtons(() => list.load());
    initSectionForms(async () => {
        await loadCategories();
        list.load();
    });
    initAttachments(async () => {
        await list.load();
        showFiles(currentRows().find((row) => row.source === 'umum' && row.id === editing?.id)?.files ?? []);
    });
    loadCategories();
}
