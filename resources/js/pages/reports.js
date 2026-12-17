import { escapeHtml, formatDate, formatNumber, formatRupiah, request, appUrl } from '../ajax-helpers.js';
import { table } from './common.js';

function formatMargin(margin) {
    return margin === null ? '–' : `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(margin)}%`;
}

export function initProjectReports() {
    const period = () => ['from', 'to']
        .map((name) => [name, document.getElementById(`profit-${name}`).value])
        .filter(([, value]) => value !== '')
        .map(([name, value]) => `&${name}=${encodeURIComponent(value)}`)
        .join('');
    const amount = (label, key) => ({ label, align: 'right', render: (row) => `<span class="tabular-nums whitespace-nowrap">${formatRupiah(row[key])}</span>` });
    const signed = (value) => `<strong class="tabular-nums whitespace-nowrap ${Number(value) < 0 ? 'text-danger' : 'text-success'}">${formatRupiah(value)}</strong>`;

    table('project-reports-table', {
        filters: ['status', 'from', 'to'],
        rowHref: (row) => appUrl(`/projects/${row.id}?tab=profit${period()}`),
        onLoad: ({ summary }) => {
            document.querySelectorAll('#profit-summary [data-summary]').forEach((node) => {
                node.textContent = formatRupiah(summary[node.dataset.summary] ?? 0);
            });
            const marginNode = document.querySelector('[data-summary-margin]');
            if (marginNode) {
                marginNode.textContent = `Margin ${formatMargin(summary.margin)}`;
            }
        },
        columns: [
            {
                label: 'Proyek',
                render: (row) => `<div class="min-w-0"><strong class="block break-words">${escapeHtml(row.name)}</strong>
                    <span class="block text-label text-muted"><span class="code-chip">${escapeHtml(row.code)}</span> ${escapeHtml(row.pic ?? '-')}</span></div>`,
            },
            { label: 'Status', render: (row) => `<span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>` },
            amount('Nilai Barang', 'goods_revenue'),
            amount('Ongkir', 'shipping_revenue'),
            amount('Tax', 'tax_revenue'),
            amount('Pengeluaran Barang', 'purchase_cost'),
            {
                label: 'Profit Barang',
                align: 'right',
                render: (row) => `<div>${signed(row.goods_profit)}<span class="block text-label text-muted">${formatMargin(row.margin)}</span></div>`,
            },
            {
                label: 'Selisih Ongkir',
                align: 'right',
                render: (row) => `<div>${signed(row.shipping_profit)}<span class="block text-label text-muted">Kurir: ${formatRupiah(row.client_shipping_actual)}</span></div>`,
            },
            amount('Kerugian', 'losses'),
            { label: 'Hasil Proyek', align: 'right', render: (row) => signed(row.project_result) },
        ],
    });
}

function line(label, value, strong = false) {
    return `<div class="flex min-h-11 items-center justify-between gap-3 border-b border-line py-2 ${strong ? 'font-semibold' : ''}">
        <span>${label}</span><span class="shrink-0 tabular-nums">${value}</span>
    </div>`;
}

/** Angka yang dapat dibuka; jumlah barisnya sama dengan angkanya. */
function expandable(label, total, rows, valueKey = 'amount') {
    const visible = (rows ?? []).filter((row) => Number(row[valueKey]) !== 0);
    const items = visible.map((row) => {
        const reference = escapeHtml(row.reference ?? row.type_label ?? '-');
        const quantity = row.qty === undefined || row.qty === null
            ? ''
            : ` · ${formatNumber(Math.abs(row.qty))} × ${formatRupiah(row.unit_price ?? row.unit_cost)}`;
        const breakdown = row.goods_amount !== undefined
            ? ` (Barang ${formatRupiah(row.goods_amount)}${Number(row.shipping_amount) > 0 ? `, Ongkir ${formatRupiah(row.shipping_amount)}` : ''}${Number(row.tax_amount) > 0 ? `, Tax ${formatRupiah(row.tax_amount)}` : ''})`
            : '';

        return `<li class="flex items-start justify-between gap-3 border-b border-line py-2">
            <span class="min-w-0">
                ${row.url ? `<a class="link-action" href="${escapeHtml(row.url)}">${reference}</a>` : reference}
                <span class="block text-label break-words text-muted">${[
                    formatDate(row.date),
                    row.type_label,
                    row.name,
                    row.tracking_number ? `Resi: ${row.tracking_number}` : null,
                ].filter(Boolean).map(escapeHtml).join(' · ')}${quantity}${breakdown}</span>
            </span>
            <span class="shrink-0 tabular-nums">${formatRupiah(row[valueKey])}</span>
        </li>`;
    }).join('');

    return `<details class="border-b border-line">
        <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 py-2">
            <span><i class="fa-solid fa-chevron-down mr-1 text-label text-muted" aria-hidden="true"></i> ${label}
                <span class="text-label text-muted">(${visible.length} rincian)</span></span>
            <span class="shrink-0 tabular-nums">${formatRupiah(total)}</span>
        </summary>
        <ul class="mb-3 rounded bg-page px-3">
            ${items || '<li class="py-2 text-muted">Tidak ada rincian.</li>'}
            <li class="flex justify-between gap-3 py-2 font-semibold"><span>Jumlah rincian</span>
                <span class="tabular-nums" data-detail-total>${formatRupiah(visible.reduce((sum, row) => sum + Number(row[valueKey]), 0))}</span></li>
        </ul>
    </details>`;
}

function card(title, content, icon = null) {
    return `<section class="card" aria-label="${title}"><h2 class="card-header"><span>${icon ? `<i class="fa-solid ${icon} text-brand" aria-hidden="true"></i> ` : ''}${title}</span></h2><div class="card-body">${content}</div></section>`;
}

function renderProfit({ metrics, reconciliation }, { financeUrl, period }) {
    const { details } = metrics;
    const cashLink = financeUrl
        ? `<a class="link-action mt-2 inline-flex min-h-11 items-center" href="${escapeHtml(`${financeUrl}${period ? `&${period}` : ''}`)}">Lihat rincian kas</a>`
        : '';

    return [
        card('Breakdown Pendapatan Proyek', [
            line('Nilai barang saja', formatRupiah(metrics.goods_revenue)),
            line('Ongkir saja (di invoice)', formatRupiah(metrics.shipping_revenue)),
            line('Tax saja', formatRupiah(metrics.tax_revenue)),
            expandable('Total Pendapatan', metrics.revenue, details.revenue),
        ].join(''), 'fa-arrow-trend-up'),
        card('Perhitungan Profit Proyek', [
            line('Nilai barang', formatRupiah(metrics.goods_revenue)),
            expandable('Pengeluaran barang (+ ongkir supplier)', metrics.purchase_cost, details.direct_cost, 'direct'),
            line('Profit barang <span class="text-label text-muted">(Nilai barang − Pengeluaran barang)</span>', `<span class="${Number(metrics.goods_profit) < 0 ? 'text-danger' : 'text-success'}">${formatRupiah(metrics.goods_profit)}</span>`, true),
            line('Ongkir di invoice', formatRupiah(metrics.shipping_revenue)),
            expandable('Ongkir aktual kurir ke client (multi pengiriman)', metrics.client_shipping_actual, details.deliveries ?? []),
            line('Selisih ongkir client <span class="text-label text-muted">(Ongkir invoice − Ongkir aktual kurir)</span>', `<span class="${Number(metrics.shipping_profit) < 0 ? 'text-danger' : 'text-success'}">${formatRupiah(metrics.shipping_profit)}</span>`, true),
            expandable('Kerugian terverifikasi', metrics.losses, details.losses),
            line(`Hasil proyek <span class="text-label text-muted">Margin ${formatMargin(metrics.margin)}</span>`, `<span class="${Number(metrics.project_result) < 0 ? 'text-danger' : 'text-success'}">${formatRupiah(metrics.project_result)}</span>`, true),
        ].join(''), 'fa-chart-line'),
        '<div class="grid gap-4 lg:grid-cols-2">',
        card('Arus kas', [
            line('Kas masuk', formatRupiah(metrics.actual_in)),
            line('Kas keluar', formatRupiah(metrics.actual_out)),
            line('Selisih kas', formatRupiah(metrics.cash_difference), true),
            cashLink,
        ].join(''), 'fa-money-bill-transfer'),
        card('Stok & HPP (Referensi Gudang)', [
            expandable('HPP pemakaian stok', metrics.hpp, details.hpp),
            line('Nilai persediaan proyek', formatRupiah(metrics.inventory_value)),
        ].join(''), 'fa-warehouse'),
        '</div>',
        card('Penelusuran nilai pembelian', `
            <p class="order-alert mb-2" data-tone="${reconciliation.balanced ? 'success' : 'danger'}" data-balanced="${reconciliation.balanced}">
                <i class="fa-solid ${reconciliation.balanced ? 'fa-circle-check' : 'fa-triangle-exclamation'}" aria-hidden="true"></i>
                <span>${reconciliation.balanced ? 'Semua nilai pembelian terlacak.' : `Ada selisih ${formatRupiah(reconciliation.difference)} yang perlu diperiksa.`}</span>
            </p>
            ${[
                ['Pembelian berincian', 'purchase_value'], ['Penyesuaian tambah', 'adjustment_in'], ['Belum datang', 'undelivered'],
                ['Persediaan', 'inventory'], ['HPP', 'hpp'], ['Kerugian', 'losses'],
                ['Retur supplier diproses', 'supplier_returns_open'], ['Refund supplier terealisasi', 'supplier_refunds'],
            ].map(([label, key]) => line(label, formatRupiah(reconciliation[key]))).join('')}
            <p class="mt-2 text-label text-muted">Posisi saat ini, mengikuti barang dari nota proyek ini walau dipakai proyek lain.</p>`, 'fa-magnifying-glass-chart'),
    ].join('');
}

/**
 * Tab Profit pada detail proyek.
 *
 * @param {string} projectId
 */
export function initProfit(projectId) {
    const holder = document.getElementById('profit-content');
    const inputs = [...document.querySelectorAll('[data-profit-period]')];
    const query = new URLSearchParams(window.location.search);
    let latest = 0;

    const load = async () => {
        latest += 1;
        const turn = latest;
        const period = new URLSearchParams(inputs
            .map((input) => [input.id.replace('profit-', ''), input.value])
            .filter(([, value]) => value !== '')).toString();
        holder.innerHTML = '<div class="card"><div class="card-body"><span class="sr-only">Memuat…</span><span class="skeleton"></span><span class="skeleton"></span></div></div>';

        try {
            const payload = await request(`/project-reports/${projectId}${period ? `?${period}` : ''}`);

            if (turn === latest) {
                holder.innerHTML = renderProfit(payload.data, { financeUrl: holder.dataset.financeUrl, period });
            }
        } catch (error) {
            if (turn === latest) {
                holder.innerHTML = `<div class="card"><div class="card-body"><p class="mb-2">${escapeHtml(error.message ?? 'Laporan gagal dimuat.')}</p>
                    <button type="button" class="btn btn-secondary" data-profit-retry>Coba lagi</button></div></div>`;
            }
        }
    };

    inputs.forEach((input) => {
        input.value = query.get(input.id.replace('profit-', '')) ?? '';
        input.addEventListener('change', load);
    });
    holder.addEventListener('click', (event) => {
        if (event.target.closest('[data-profit-retry]')) {
            load();
        }
    });
    load();
}
