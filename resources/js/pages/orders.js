import { appUrl, escapeHtml, formatNumber, formatRupiah, setLoading } from '../ajax-helpers.js';
import { confirmAction } from '../app.js';
import { closeModal, confirmRequest, fillForm, HttpError, initAttachments, initMoneyInputs, openModal, refreshSection, request, resetForm, setMethod, submitForm, table, toast } from './common.js';

function parseDecimal(val) {
    const raw = String(val ?? '').trim();
    if (!raw) return 0;
    const normalized = raw.includes(',') ? raw.replace(/\./g, '').replace(',', '.') : raw;
    const num = Number(normalized);
    return Number.isFinite(num) ? num : 0;
}

/**
 * Dipakai halaman Pesanan dan tab Pesanan pada proyek.
 *
 * @param {string} id
 * @param {object} [options]
 */
export function orderTable(id, options = {}) {
    const root = document.getElementById(id);
    const showTotal = [...root.querySelectorAll('th')].some((header) => header.textContent.trim() === 'Total');
    const showActions = [...root.querySelectorAll('th')].some((header) => header.textContent.trim() === 'Aksi');
    const showProject = [...root.querySelectorAll('th')].some((header) => header.textContent.trim() === 'Proyek');

    return table(id, {
        ...options,
        filters: ['project_id', 'status', 'cancelled'],
        rowClass: (row) => (row.cancelled ? 'opacity-60' : ''),
        rowHref: (row) => row.url,
        columns: [
            { label: 'Kode', render: (row) => `<a class="link-action" href="${escapeHtml(row.url)}">${escapeHtml(row.code)}</a>` },
            { label: 'Perusahaan', key: 'company_name' },
            { label: 'PIC', key: 'pic_name' },
            ...(showProject ? [{ label: 'Proyek', key: 'project' }] : []),
            {
                label: 'Status',
                render: (row) =>
                    `<span class="flex flex-wrap justify-end gap-1 md:justify-start">${[
                        [row.status_badge, row.status_label],
                        row.cancelled && ['danger', 'Dibatalkan'],
                        row.invoice_sent && ['success', 'Invoice terkirim'],
                        row.is_self_pickup && ['info', 'Ambil sendiri'],
                    ]
                        .filter(Boolean)
                        .map(([tone, label]) => `<span class="badge badge-${tone}">${escapeHtml(label)}</span>`)
                        .join('')}</span>`,
            },
            { label: 'Checklist', render: (row) => `${row.checked_count}/${row.items_count}` },
            ...(showTotal ? [{ label: 'Total', align: 'right', render: (row) => formatRupiah(row.total) }] : []),
            ...(showActions
                ? [
                      {
                          label: 'Aksi',
                          align: 'right',
                          render: (row) =>
                              row.can_edit
                                  ? `<a class="btn btn-secondary btn-sm" href="${escapeHtml(row.url)}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>`
                                  : '<span class="text-muted">-</span>',
                      },
                  ]
                : []),
        ],
    });
}

export function initOrders() {
    const list = orderTable('orders-table');
    const root = document.getElementById('orders-table');

    root?.addEventListener('click', (event) => {
        const printBtn = event.target.closest('[data-order-bulk-labels]');
        if (printBtn) {
            const ids = list.getSelectedIds();
            if (ids.length === 0) return;
            window.open(appUrl(`/orders/print/labels?ids=${ids.join(',')}`), '_blank', 'noopener');
            return;
        }

        const bulkBtn = event.target.closest('[data-order-bulk]');
        if (bulkBtn) {
            const ids = list.getSelectedIds();
            if (ids.length === 0) return;
            const action = bulkBtn.dataset.orderBulk;
            const map = {
                advance: ['Lanjut Status', `Majukan status ${ids.length} pesanan terpilih ke tahap berikutnya?`],
                invoice_sent: ['Tandai Terkirim', `Tandai invoice sudah dikirim untuk ${ids.length} pesanan terpilih?`],
                physical_invoice_sent: ['Tandai Fisik Terkirim', `Tandai invoice fisik sudah dikirim untuk ${ids.length} pesanan terpilih?`],
            };
            const [acceptLabel, message] = map[action];
            confirmRequest(bulkBtn, {
                url: '/orders/bulk',
                method: 'POST',
                danger: false,
                message,
                acceptLabel,
                body: { ids, action },
                onDone: () => {
                    list.clearSelection();
                    list.load();
                },
            });
        }
    });
}

/**
 * Pratinjau subtotal dan total. Angka resmi tetap dihitung server.
 *
 * @param {HTMLFormElement} form
 */
function previewTotals(form) {
    let itemsSum = 0;

    form.querySelectorAll('[data-item-row]').forEach((row) => {
        const subtotal = parseDecimal(row.querySelector('[data-item-qty]').value) * Number(row.querySelector('[data-money-value]').value || 0);
        row.querySelector('[data-item-subtotal]').textContent = formatRupiah(subtotal);
        itemsSum += subtotal;
    });

    const packagePrice = Number(form.querySelector('[name="package_price"]')?.value || 0);
    const packageQty = parseDecimal(form.querySelector('[name="package_qty"]')?.value) || 1;
    const goodsTotal = packagePrice > 0 ? packagePrice * packageQty : itemsSum;
    const shipping = Number(form.querySelector('[name="shipping_cost"]')?.value || 0);
    const subtotal = goodsTotal + shipping;
    const taxPercent = parseDecimal(form.querySelector('[name="tax_percent"]')?.value);
    const taxAmount = Math.round(subtotal * (taxPercent / 100) * 100) / 100;
    const grandTotal = subtotal + taxAmount;

    form.querySelector('[data-order-goods]')?.replaceChildren(formatRupiah(goodsTotal));
    form.querySelector('[data-order-shipping]')?.replaceChildren(formatRupiah(shipping));
    form.querySelector('[data-order-subtotal]')?.replaceChildren(formatRupiah(subtotal));
    form.querySelector('[data-order-tax]')?.replaceChildren(formatRupiah(taxAmount));
    form.querySelector('[data-order-grand]')?.replaceChildren(formatRupiah(grandTotal));
    form.querySelector('[data-order-total]').textContent = formatRupiah(grandTotal);
}

function syncPaymentTerms(form) {
    const preset = form.querySelector('[data-payment-preset]');
    const customWrap = form.querySelector('[data-payment-custom-wrap]');
    const custom = form.querySelector('[data-payment-custom]');
    const hidden = form.querySelector('[data-payment-value]');

    if (!preset || !hidden) {
        return;
    }

    const isOther = preset.value === '__other__';
    if (customWrap) {
        customWrap.hidden = !isOther;
    }
    hidden.value = isOther ? (custom?.value?.trim() ?? '') : preset.value;
}

function initOrderForm() {
    const form = document.getElementById('order-form');

    if (form) {
        initMoneyInputs(form);
        syncPaymentTerms(form);
        previewTotals(form);
    }
}

function initDeliveries(orderUrl, refresh) {
    const form = document.getElementById('delivery-form');

    if (!form) {
        return;
    }

    document.addEventListener('click', (event) => {
        const addBtn = event.target.closest('[data-delivery-add]');
        if (addBtn) {
            resetForm(form);
            setMethod(form, 'POST');
            form.action = appUrl(`${orderUrl}/deliveries`);
            document.getElementById('delivery-modal-title').textContent = 'Tambah detail pengiriman';
            openModal('delivery-modal', addBtn);
            return;
        }

        const editBtn = event.target.closest('[data-delivery-edit]');
        if (editBtn) {
            const data = JSON.parse(editBtn.dataset.delivery);
            resetForm(form);
            setMethod(form, 'PUT');
            form.action = appUrl(`${orderUrl}/deliveries/${data.id}`);
            document.getElementById('delivery-modal-title').textContent = 'Ubah detail pengiriman';
            fillForm(form, data);
            openModal('delivery-modal', editBtn);
            return;
        }

        const delBtn = event.target.closest('[data-delivery-delete]');
        if (delBtn) {
            confirmRequest(delBtn, {
                url: `${orderUrl}/deliveries/${delBtn.dataset.deliveryDelete}`,
                method: 'DELETE',
                message: 'Hapus detail pengiriman ini beserta bukti kirimnya?',
                acceptLabel: 'Hapus',
                onDone: refresh,
            });
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        await submitForm(form, {
            method: 'POST',
            onSuccess: () => {
                form.dataset.dirty = 'false';
                closeModal('delivery-modal');
                refresh();
            },
        });
    });
}

/**
 * Modal alokasi. Angka selalu diambil ulang dari server, termasuk setelah kiriman ditolak (AC-STOCK-003).
 *
 * @param {() => Promise<void>} refresh
 * @returns {(itemId: string, trigger: HTMLElement) => Promise<void>}
 */
function initAllocation(refresh) {
    const form = document.getElementById('allocate-form');

    if (!form) {
        return async () => {};
    }

    const { qty, order_item_id: itemInput, stock_lot_id: select } = form.elements;
    let need = 0;

    const fillQty = () => {
        const available = Number(select.selectedOptions[0]?.dataset.available ?? 0);
        qty.value = available > 0 ? Math.min(need, available) : '';
    };

    const load = async () => {
        const keep = select.value;
        const { data } = await request(`${window.location.pathname}/stock`);
        const item = data.items.find((row) => String(row.id) === itemInput.value);
        const sameName = (lot) => lot.name.trim().toLowerCase() === item.name.trim().toLowerCase();
        const option = (lot) => `<option value="${lot.id}" data-available="${lot.available}">${escapeHtml(lot.name)} · lot #${lot.id} · ${lot.project_id ? 'stok proyek' : 'stok umum'} · tersedia ${formatNumber(lot.available)} ${escapeHtml(lot.unit)}</option>`;
        const group = (label, lots) => (lots.length > 0 ? `<optgroup label="${label}">${lots.map(option).join('')}</optgroup>` : '');
        const matches = data.lots.filter(sameName);

        need = Math.max(0, item.qty - item.allocated);
        form.querySelector('[data-allocate-name]').textContent = item.name;
        form.querySelector('[data-allocate-need]').textContent = `Teralokasi ${formatNumber(item.allocated)} dari ${formatNumber(item.qty)} ${item.unit}, kurang ${formatNumber(need)}`;
        select.innerHTML = `<option value="">${data.lots.length > 0 ? 'Pilih lot' : 'Tidak ada stok tersedia'}</option>${group('Nama sama', matches)}${group('Barang lain', data.lots.filter((lot) => !sameName(lot)))}`;
        select.value = keep !== '' && data.lots.some((lot) => String(lot.id) === keep) ? keep : String(matches[0]?.id ?? '');
        select.dispatchEvent(new CustomEvent('app:sync'));
        fillQty();
    };

    select.addEventListener('change', fillQty);
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        await submitForm(form, {
            method: 'POST',
            onSuccess: () => {
                form.dataset.dirty = 'false';
                closeModal('allocate-modal');
                refresh();
            },
            onError: () => {
                load().catch((error) => toast(error.message, 'error'));
                refresh();
            },
        });
    });

    return async (itemId, trigger) => {
        resetForm(form);
        itemInput.value = itemId;
        select.value = '';
        setLoading(trigger, true);

        try {
            await load();
            openModal('allocate-modal', trigger);
            (select.value === '' ? document.getElementById('allocate-lot-trigger') : qty).focus();
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            setLoading(trigger, false);
        }
    };
}

/**
 * Modal unggah dokumen: jenis dipilih lewat tombol, dan jenis "Lainnya" meminta nama dokumen.
 *
 * @param {() => Promise<void>} refresh
 */
function initUpload(refresh) {
    const form = document.getElementById('order-upload-form');

    if (!form) {
        return;
    }

    const labelWrap = form.querySelector('[data-upload-label]');
    const category = form.elements.category;
    const syncLabel = () => {
        labelWrap.hidden = category.value !== 'lainnya';
    };

    category.addEventListener('change', () => {
        syncLabel();

        if (!labelWrap.hidden) {
            form.elements.label.focus();
        }
    });
    category.addEventListener('app:reset', syncLabel);

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-upload-open]')) {
            resetForm(form);
            syncLabel();
            openModal('order-upload-modal', event.target.closest('[data-upload-open]'));
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (labelWrap.hidden) {
            form.elements.label.value = '';
        }

        await submitForm(form, {
            method: 'POST',
            onSuccess: () => {
                closeModal('order-upload-modal');
                refresh();
            },
        });
    });
}

export function initOrderShow() {
    const refresh = async () => {
        await refreshSection('#order-detail');
        initOrderForm();
    };
    const orderUrl = window.location.pathname;

    const openAllocation = initAllocation(refresh);

    initUpload(refresh);
    initDeliveries(orderUrl, refresh);

    initOrderForm();
    initAttachments(refresh);

    // Tombol "Ubah" di daftar pesanan membuka halaman ini langsung dalam mode edit.
    const query = new URLSearchParams(window.location.search);

    if (query.get('edit') === '1') {
        query.delete('edit');
        history.replaceState(null, '', `${window.location.pathname}${query.size ? `?${query}` : ''}`);
        // Dijalankan setelah pendengar klik di bawah terpasang.
        setTimeout(() => document.querySelector('[data-order-edit]')?.click());
    }

    document.addEventListener('input', (event) => {
        const form = event.target.closest('#order-form');

        if (form) {
            syncPaymentTerms(form);
            previewTotals(form);
        }
    });

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-payment-preset]')) {
            const form = event.target.closest('#order-form');
            if (form) {
                syncPaymentTerms(form);
                if (event.target.value === '__other__') {
                    form.querySelector('[data-payment-custom]')?.focus();
                }
            }
        }
    });

    document.addEventListener('click', async (event) => {
        const target = event.target.closest('button');

        if (!target) {
            return;
        }

        if (target.matches('[data-order-edit]')) {
            const form = document.getElementById('order-form');
            form.hidden = false;
            form.scrollIntoView({ block: 'start' });
            form.querySelector('[name="company_name"]').focus({ preventScroll: true });
        } else if (target.matches('[data-order-edit-cancel]')) {
            await refresh();
            document.querySelector('[data-order-edit]')?.focus();
        } else if (target.matches('[data-order-action]')) {
            const action = target.dataset.orderAction;
            confirmRequest(target, {
                url: `${orderUrl}/${action}`,
                method: 'POST',
                message: target.dataset.message,
                reason: target.dataset.needsReason !== undefined,
                danger: action === 'cancel',
                acceptLabel: target.dataset.accept,
                onDone: refresh,
                onError: refresh,
            });
        } else if (target.matches('[data-allocate]')) {
            openAllocation(target.dataset.allocate, target);
        } else if (target.matches('[data-allocation-release]')) {
            confirmRequest(target, {
                url: `/stock-allocations/${target.dataset.allocationRelease}`,
                method: 'DELETE',
                message: 'Lepas alokasi ini? Barang kembali tersedia untuk pesanan lain.',
                acceptLabel: 'Lepas alokasi',
                onDone: refresh,
            });
        } else if (target.matches('[data-item-add]')) {
            const rows = document.getElementById('order-items');
            const index = Math.max(-1, ...[...rows.children].map((row) => Number(row.dataset.itemRow))) + 1;
            rows.insertAdjacentHTML('beforeend', document.getElementById('order-item-template').innerHTML.replaceAll('__INDEX__', index));
            initOrderForm();
            rows.lastElementChild.querySelector('[data-item-name]').focus();
        } else if (target.matches('[data-item-remove]')) {
            const rows = document.getElementById('order-items');

            if (rows.children.length === 1) {
                toast('Pesanan harus memiliki minimal satu item.', 'warning');
                return;
            }

            target.closest('[data-item-row]').remove();
            previewTotals(document.getElementById('order-form'));
            document.querySelector('[data-item-add]').focus();
        } else if (target.matches('[data-order-status]') && target.dataset.reason) {
            confirmRequest(target, {
                url: `${orderUrl}/status`,
                message: target.dataset.reason,
                reason: true,
                danger: false,
                acceptLabel: 'Mundurkan',
                body: { status: target.dataset.orderStatus },
                onDone: refresh,
            });
        } else if (target.matches('[data-order-status]')) {
            setLoading(target, true);

            try {
                const payload = await request(`${orderUrl}/status`, { method: 'PATCH', body: { status: target.dataset.orderStatus } });
                toast(payload.message);
                await refresh();
            } catch (error) {
                toast(error.message, 'error');
            } finally {
                setLoading(target, false);
            }
        }
    });

    document.addEventListener('change', async (event) => {
        const checkbox = event.target;

        if (!checkbox.matches('[data-item-check]')) {
            return;
        }

        checkbox.disabled = true;

        try {
            await request(`/order-items/${checkbox.dataset.itemCheck}/check`, {
                method: 'PATCH',
                body: { checked: checkbox.checked },
            });
            await refresh();
            document.querySelector(`[data-item-check="${checkbox.dataset.itemCheck}"]`)?.focus();
        } catch (error) {
            checkbox.checked = !checkbox.checked;
            checkbox.disabled = false;
            toast(error instanceof HttpError ? error.message : 'Checklist gagal disimpan.', 'error');
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;

        if (form.id === 'order-form') {
            event.preventDefault();

            // AC-ORDER-006: qty di bawah alokasi melepas kelebihannya.
            const released = [...form.querySelectorAll('#order-items [data-item-row]')].reduce(
                (total, row) => total + Math.max(0, Number(row.dataset.allocated) - Number(row.querySelector('[data-item-qty]').value)),
                0,
            );

            if (released > 0 && (await confirmAction({
                message: `Qty baru lebih kecil dari alokasi. ${formatNumber(released)} unit akan dilepas dan kembali tersedia di stok.`,
                danger: false,
                acceptLabel: 'Simpan dan lepas',
            })) === null) {
                return;
            }

            await submitForm(form, {
                method: 'POST',
                onSuccess: (payload) => {
                    if (payload.data?.id) {
                        window.location.href = payload.data.url;
                    } else {
                        if (payload.data?.code) {
                            document.querySelectorAll('.page-title').forEach((el) => {
                                el.textContent = payload.data.code;
                            });
                            document.title = document.title.replace(/^[^·]+/, `${payload.data.code} `);
                        }
                        refresh();
                    }
                },
            });
        }
    });
}
