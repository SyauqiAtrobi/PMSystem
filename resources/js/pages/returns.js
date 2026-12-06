import { escapeHtml, formatDate, formatNumber, formatRupiah, appUrl } from '../ajax-helpers.js';
import {
    bindForm,
    closeModal,
    fillForm,
    initAttachments,
    initConfirmButtons,
    initSectionForms,
    initTabbedTables,
    openModal,
    refreshSection,
    request,
    resetForm,
    table,
} from './common.js';

const badge = (row) => `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>`;
const visibleColumns = (id, columns) => {
    const labels = [...document.getElementById(id).querySelectorAll('th')].map((header) => header.textContent.trim());

    return columns.filter((column) => labels.includes(column.label));
};

/**
 * Dipakai halaman Retur dan tab Retur & Refund pada proyek.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function returnTable(id, options = {}) {
    return table(id, {
        ...options,
        filters: ['type', 'project_id', 'status'],
        rowHref: (row) => appUrl(`/returns/${row.id}`),
        columns: visibleColumns(id, [
            { label: 'Kode', render: (row) => `<a class="code-chip" href="${appUrl(`/returns/${row.id}`)}">${escapeHtml(row.code)}</a>` },
            { label: 'Tanggal', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.return_date))}</span>` },
            {
                label: 'Jenis',
                render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid ${row.type === 'supplier' ? 'fa-truck' : 'fa-user'} text-muted" aria-hidden="true"></i>${escapeHtml(row.type_label)}</span>`,
            },
            { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
            { label: 'Barang', render: (row) => `<span class="line-clamp-2 font-medium">${escapeHtml(row.item ?? '-')}</span>` },
            { label: 'Qty', align: 'right', render: (row) => `<span class="tabular-nums">${formatNumber(row.qty)} ${escapeHtml(row.unit ?? '')}</span>` },
            { label: 'Penyelesaian', render: (row) => escapeHtml(row.resolution_label) },
            { label: 'Nilai', align: 'right', render: (row) => `<strong>${formatRupiah(row.value)}</strong>` },
            { label: 'Status', render: badge },
            {
                label: 'Aksi',
                align: 'right',
                render: (row) => (row.can_edit
                    ? `<a class="btn btn-secondary btn-sm" href="${escapeHtml(row.url)}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>`
                    : '<span class="text-muted">-</span>'),
            },
        ]),
    });
}

/**
 * @param {string} id
 * @param {object} [options]
 */
export function refundTable(id, options = {}) {
    return table(id, {
        ...options,
        filters: ['project_id', 'status', 'direction'],
        rowHref: (row) => row.url,
        columns: visibleColumns(id, [
            {
                label: 'Kode',
                render: (row) => `<span><a class="code-chip" href="${escapeHtml(row.url)}">${escapeHtml(row.code)}</a>${row.notes ? `<span class="block text-label break-words text-muted">${escapeHtml(row.notes)}</span>` : ''}</span>`,
            },
            { label: 'Proyek', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-open text-brand" aria-hidden="true"></i>${escapeHtml(row.project ?? '-')}</span>` },
            {
                label: 'Retur',
                render: (row) => (row.return_url ? `<a class="code-chip" href="${escapeHtml(row.return_url)}">${escapeHtml(row.return)}</a>` : `<span class="text-muted">${escapeHtml(row.return ?? '-')}</span>`),
            },
            { label: 'Jenis', render: (row) => escapeHtml(row.kind_label) },
            {
                label: 'Arah',
                render: (row) => `<span class="refund-dir" data-dir="${escapeHtml(row.direction)}"><i class="fa-solid ${row.direction === 'masuk' ? 'fa-arrow-down' : 'fa-arrow-up'}" aria-hidden="true"></i>${escapeHtml(row.direction_label)}</span>`,
            },
            { label: 'Nominal', align: 'right', render: (row) => `<strong>${formatRupiah(row.amount)}</strong>` },
            {
                label: 'Status',
                render: (row) => {
                    const files = row.files.map((file) => `<a class="link-action block" href="${escapeHtml(file.url)}" target="_blank" rel="noopener" title="${escapeHtml(file.name)}"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Lihat bukti</a>`);

                    return `<span>${badge(row)}${row.realized_date ? `<span class="block text-label text-muted">${escapeHtml(formatDate(row.realized_date))}</span>` : ''}${files.join('')}</span>`;
                },
            },
            {
                label: 'Aksi',
                align: 'right',
                render: (row) => (row.can_realize
                    ? `<span class="flex flex-nowrap items-center justify-end gap-1 whitespace-nowrap">
                        <button type="button" class="btn btn-ghost btn-sm text-danger" data-confirm-url="/refunds/${row.id}/cancel" data-accept="Batalkan refund"
                            data-message="Batalkan refund ${escapeHtml(row.code)}? Kas tidak berubah." aria-label="Batalkan ${escapeHtml(row.code)}" title="Batalkan"><i class="fa-solid fa-ban" aria-hidden="true"></i></button>
                        <a class="btn btn-secondary btn-sm" href="${escapeHtml(row.url)}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>
                        <button type="button" class="btn btn-primary btn-sm" data-refund-realize="${row.id}" data-direction="${row.direction}"
                            data-label="${escapeHtml(row.amount === undefined ? row.code : `${row.code} · ${formatRupiah(row.amount)}`)}" aria-label="Realisasikan ${escapeHtml(row.code)}"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Realisasikan</button>
                    </span>`
                    : '<span class="text-muted">-</span>'),
            },
        ]),
    });
}

/**
 * Teks dampak stok dan kas sesuai pilihan pada form retur.
 *
 * @param {{type: string, resolution: string, condition: string, undelivered: boolean}} choice
 */
function impactText({ type, resolution, condition, undelivered }) {
    if (type === 'supplier') {
        const stock = undelivered
            ? 'Stok tidak berubah. Sisa kiriman yang ditunggu berkurang.'
            : 'Stok tersedia langsung berkurang.';
        const settle = resolution === 'refund'
            ? 'Kas bertambah hanya setelah refund direalisasikan.'
            : 'Barang pengganti dicatat di halaman retur dan menambah stok tanpa pengeluaran baru.';

        return `${stock} ${settle}`;
    }

    const stock = {
        layak_stok: 'Barang kembali ke stok asal dan HPP berkurang.',
        rusak: 'Stok tersedia tidak bertambah. Harga modal barang dicatat sebagai kerugian.',
        tidak_kembali: 'Stok tidak berubah karena barang tidak kembali.',
    }[condition];
    const settle = resolution === 'refund'
        ? 'Pendapatan berkurang sekarang, sedangkan kas berkurang hanya setelah refund direalisasikan.'
        : 'Barang pengganti dikeluarkan dari stok di halaman retur.';

    return `${stock} ${settle}`;
}

function initReturnForm() {
    const form = document.getElementById('return-form');

    if (!form) {
        return;
    }

    const fields = form.elements;
    const item = document.getElementById('return-item');
    const credit = form.querySelector('[data-return-credit]');
    const help = document.getElementById('return-item-help');
    let items = [];
    let latest = 0;

    const selected = () => items.find((row) => String(row.id) === item.value);
    const undelivered = () => fields.type.value === 'supplier' && fields.is_undelivered.checked;
    const limit = () => (undelivered() ? selected()?.undelivered : selected()?.available) ?? 0;

    const sync = () => {
        const isSupplier = fields.type.value === 'supplier';
        const row = selected();
        item.name = isSupplier ? 'expense_item_id' : 'order_item_id';
        form.querySelector('[data-return-undelivered]').hidden = !isSupplier || !row?.undelivered;
        form.querySelector('[data-return-condition]').hidden = isSupplier;
        fields.condition.disabled = isSupplier;
        fields.is_undelivered.disabled = !isSupplier;

        const replacement = fields.resolution.querySelector('[value="penggantian"]');
        replacement.disabled = undelivered();

        if (undelivered()) {
            fields.resolution.value = 'refund';
        }

        if (credit) {
            const isRefund = fields.resolution.value === 'refund';
            credit.hidden = !isRefund;
            credit.querySelectorAll('input').forEach((input) => {
                input.disabled = !isRefund;
            });
        }

        fields.qty.max = limit();
        help.textContent = row
            ? `Dapat diretur ${formatNumber(limit())} ${row.unit}${row.undelivered > 0 && !undelivered() ? `, belum dikirim ${formatNumber(row.undelivered)}` : ''}.`
            : 'Pilih barang untuk melihat batas qty.';
        form.querySelector('[data-return-impact]').textContent = impactText({
            type: fields.type.value,
            resolution: fields.resolution.value,
            condition: fields.condition.value,
            undelivered: undelivered(),
        });
    };

    const prefillCredit = () => {
        if (credit) {
            fillForm(form, { credit_amount: Math.round(Number(fields.qty.value || 0) * (selected()?.unit_price ?? 0)) });
        }
    };

    const chooseItem = () => {
        const row = selected();
        // Barang yang belum datang sama sekali hanya dapat diretur sebagai kiriman yang dibatalkan.
        fields.is_undelivered.checked = Boolean(row && row.available === 0 && row.undelivered > 0);
        sync();
        prefillCredit();
    };

    const loadItems = async () => {
        const ticket = ++latest;
        items = [];
        item.disabled = true;
        item.innerHTML = `<option value="">${fields.project_id.value ? 'Memuat barang…' : 'Pilih proyek dahulu'}</option>`;
        item.dispatchEvent(new CustomEvent('app:sync'));
        chooseItem();

        if (!fields.project_id.value) {
            return;
        }

        try {
            const { data } = await request(`/projects/${fields.project_id.value}/returnable-items?type=${fields.type.value}`);

            if (ticket !== latest) {
                return;
            }

            items = data.items;
            item.innerHTML = items.length === 0
                ? `<option value="">${fields.type.value === 'supplier' ? 'Tidak ada pembelian yang dapat diretur' : 'Tidak ada pesanan selesai yang dapat diretur'}</option>`
                : `<option value="">Pilih barang</option>${items.map((row) => `<option value="${row.id}">${escapeHtml(row.label)}</option>`).join('')}`;
            item.disabled = items.length === 0;
            item.dispatchEvent(new CustomEvent('app:sync'));
        } catch (error) {
            if (ticket === latest) {
                item.innerHTML = '<option value="">Barang gagal dimuat, pilih ulang proyek</option>';
                item.dispatchEvent(new CustomEvent('app:sync'));
            }
        }
    };

    form.addEventListener('change', ({ target }) => {
        if (target === fields.project_id || target === fields.type) {
            loadItems();
        } else if (target === item) {
            chooseItem();
        } else if (target !== fields.qty) {
            sync();

            if (target === fields.is_undelivered) {
                prefillCredit();
            }
        }
    });
    fields.qty.addEventListener('input', prefillCredit);

    const open = (type, trigger, projectId = '') => {
        resetForm(form);
        fields.type.value = type;

        if (projectId) {
            fields.project_id.value = projectId;
            fields.project_id.dispatchEvent(new CustomEvent('app:sync'));
        }

        loadItems();
        openModal('return-modal', trigger);
        document.getElementById(fields.project_id.value ? 'return-item-trigger' : 'return-project-trigger')?.focus();
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-return-create]');

        if (button) {
            open(button.dataset.returnCreate, button);
        }
    });

    bindForm('return-form', {
        onSuccess: ({ data }) => {
            form.dataset.dirty = 'false';
            window.location.assign(`/returns/${data.id}`);
        },
    });

    const query = new URLSearchParams(window.location.search);

    if (['supplier', 'pelanggan'].includes(query.get('create'))) {
        open(query.get('create'), null, query.get('project_id') ?? '');
    }
}

/**
 * Realisasi dan pembatalan refund, serta refund tanpa retur.
 *
 * @param {() => unknown} refresh
 */
function initRefundActions(refresh) {
    initConfirmButtons(refresh);

    const form = document.getElementById('realize-form');

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-refund-realize], [data-refund-create]');

        if (!button) {
            return;
        }

        if (button.dataset.refundRealize) {
            resetForm(form);
            form.action = appUrl(`/refunds/${button.dataset.refundRealize}/realize`);
            form.querySelector('[data-dropzone-list]')?.replaceChildren();
            form.querySelector('[data-realize-label]').textContent = button.dataset.label;
            form.querySelector('[data-realize-impact]').textContent = button.dataset.direction === 'masuk'
                ? 'Kas bertambah pada tanggal realisasi. Stok dan pendapatan tidak berubah lagi.'
                : 'Kas berkurang pada tanggal realisasi. Stok dan pendapatan tidak berubah lagi.';
            openModal('realize-modal', button);
            form.elements.realized_date.focus();
        } else {
            resetForm(document.getElementById('refund-form'));
            openModal('refund-modal', button);
        }
    });

    [['realize-form', 'realize-modal'], ['refund-form', 'refund-modal']].forEach(([formId, modalId]) => {
        bindForm(formId, {
            onSuccess: () => {
                document.getElementById(formId).dataset.dirty = 'false';
                closeModal(modalId);
                refresh();
            },
        });
    });
}

/**
 * Form dan modal retur; cukup dipasang sekali per halaman.
 *
 * @param {() => unknown} refresh
 */
export function initReturnActions(refresh) {
    initReturnForm();
    initRefundActions(refresh);
}

export function initReturns() {
    let opened = {};

    // Dipasang lebih dulu karena tabel menulis ulang URL, sehingga parameter create hilang.
    initReturnActions(() => Object.values(opened).forEach((list) => list.load()));
    opened = initTabbedTables({
        returns: () => returnTable('returns-table'),
        refunds: () => refundTable('refunds-table'),
    });
}

export function initRefundShow() {
    const reload = () => window.location.reload();

    initRefundActions(reload);

    const edit = document.getElementById('refund-edit-form');

    if (edit) {
        document.querySelector('[data-refund-edit]')?.addEventListener('click', (event) => {
            openModal('refund-edit-modal', event.currentTarget);
        });
        if (new URLSearchParams(window.location.search).get('edit') === '1') {
            setTimeout(() => openModal('refund-edit-modal', document.querySelector('[data-refund-edit]')), 100);
        }

        bindForm('refund-edit-form', {
            onSuccess: () => {
                edit.dataset.dirty = 'false';
                reload();
            },
        });
    }
}

export function initReturnShow() {
    const refresh = () => refreshSection('#return-detail');
    const edit = document.getElementById('return-edit-form');

    if (edit) {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-return-edit]');

            if (button) {
                openModal('return-edit-modal', button);
            }
        });
        bindForm('return-edit-form', {
            onSuccess: () => {
                edit.dataset.dirty = 'false';
                window.location.href = window.location.pathname;
            },
        });

        if (new URLSearchParams(window.location.search).get('edit') === '1') {
            setTimeout(() => openModal('return-edit-modal', document.querySelector('[data-return-edit]')), 100);
        }
    }

    initRefundActions(refresh);
    initAttachments(refresh);

    initSectionForms(refresh);
}
