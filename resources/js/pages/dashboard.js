import { escapeHtml, formatDate, formatNumber, formatRupiah, request, toast } from '../ajax-helpers.js';

const rupiahFormat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

/**
 * Format angka hitung naik; hasil akhirnya sama persis dengan teks dari server.
 *
 * @param {number} value
 * @param {string} format
 * @returns {string}
 */
function formatCount(value, format) {
    const rounded = Math.round(value);

    if (format === 'rupiah') {
        return (rounded < 0 ? '-' : '') + 'Rp' + rupiahFormat.format(Math.abs(rounded));
    }

    return rupiahFormat.format(rounded);
}

/**
 * @param {HTMLElement} element
 */
function countUp(element) {
    const target = Number(element.dataset.count);
    const format = element.dataset.countFormat ?? 'int';
    const finalText = element.textContent;

    if (!Number.isFinite(target) || target === 0) {
        return;
    }

    const duration = 1200;
    const start = performance.now();

    const step = (now) => {
        const progress = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - progress, 4);

        element.textContent = progress < 1 ? formatCount(target * eased, format) : finalText;

        if (progress < 1) {
            requestAnimationFrame(step);
        }
    };

    element.textContent = formatCount(0, format);
    requestAnimationFrame(step);
}

/**
 * Cahaya mengikuti kursor di atas kartu statistik.
 *
 * @param {HTMLElement} card
 */
function spotlight(card) {
    card.addEventListener('pointermove', (event) => {
        const box = card.getBoundingClientRect();

        card.style.setProperty('--spot-x', event.clientX - box.left + 'px');
        card.style.setProperty('--spot-y', event.clientY - box.top + 'px');
    });
}

function renderCalendar(container, titleNode, data) {
    titleNode.textContent = data.month_label;
    const weekdays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    const headers = weekdays.map((d) => `<div class="prod-cal-head">${d}</div>`).join('');

    const blanksBefore = Math.max(0, Number(data.start_weekday) - 1);
    const totalDays = Number(data.days_in_month);
    const totalCells = Math.ceil((blanksBefore + totalDays) / 7) * 7;
    const cells = [];

    for (let i = 0; i < totalCells; i += 1) {
        const dayNum = i - blanksBefore + 1;
        if (dayNum < 1 || dayNum > totalDays) {
            cells.push('<div class="prod-cal-cell is-empty"></div>');
            continue;
        }

        const dateStr = `${data.month}-${String(dayNum).padStart(2, '0')}`;
        const isToday = dateStr === data.today;
        const events = data.calendar[dateStr] ?? [];
        const pills = events
            .map(
                (ev) => `<a href="${escapeHtml(ev.url)}" class="prod-cal-pill" data-status="${escapeHtml(ev.status)}" data-overdue="${ev.overdue ? 'true' : 'false'}" title="${escapeHtml(`${ev.title} (${ev.subtitle})${ev.qty > 0 ? ` · Qty ${formatNumber(ev.qty)}` : ''}`)}">${escapeHtml(ev.title)}${ev.qty > 0 ? ` (${formatNumber(ev.qty)})` : ''}</a>`,
            )
            .join('');

        cells.push(`<div class="prod-cal-cell${isToday ? ' is-today' : ''}"><span class="prod-cal-day">${dayNum}</span>${pills}</div>`);
    }

    container.innerHTML = `<div class="prod-cal-grid">${headers}${cells.join('')}</div>`;
}

function renderProjectKanban(container, projects) {
    if (!projects || projects.length === 0) {
        container.innerHTML = '<p class="text-muted">Belum ada proyek aktif.</p>';
        return;
    }

    container.innerHTML = projects
        .map((project) => {
            const deadlineBadge = project.deadline
                ? `<span class="badge ${project.overdue ? 'badge-danger' : 'badge-warning'}"><i class="fa-regular fa-calendar" aria-hidden="true"></i> ${escapeHtml(formatDate(project.deadline))}</span>`
                : '<span class="badge badge-neutral">Tanpa deadline</span>';

            const cards = project.orders.length === 0
                ? '<p class="py-3 text-center text-label text-muted">Belum ada pesanan</p>'
                : project.orders
                    .map((order) => `
                        <a href="${escapeHtml(order.url)}" class="kanban-card">
                            ${order.preview_url ? `<img src="${escapeHtml(order.preview_url)}" alt="${escapeHtml(order.preview_name ?? order.code)}" class="kanban-thumb" loading="lazy">` : ''}
                            <div class="flex items-center justify-between gap-1.5 mb-1">
                                <span class="code-chip">${escapeHtml(order.code)}</span>
                                <span class="badge badge-${order.status_badge}">${escapeHtml(order.status_label)}</span>
                            </div>
                            <p class="font-semibold text-sm break-words">${escapeHtml(order.company_name)}</p>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-1.5 text-label text-muted">
                                <span><i class="fa-solid fa-cubes" aria-hidden="true"></i> Qty: <strong class="text-ink">${formatNumber(order.qty)}</strong></span>
                                ${order.deadline ? `<span class="${order.overdue ? 'text-danger font-semibold' : ''}"><i class="fa-regular fa-clock" aria-hidden="true"></i> ${escapeHtml(formatDate(order.deadline))}</span>` : ''}
                            </div>
                            <div class="mt-1.5 flex items-center justify-between text-label text-muted">
                                <span><i class="fa-solid fa-list-check" aria-hidden="true"></i> ${order.checked_count}/${order.items_count}</span>
                                ${order.attachments_count > 0 ? `<span><i class="fa-solid fa-paperclip" aria-hidden="true"></i> ${order.attachments_count}</span>` : ''}
                            </div>
                        </a>`)
                    .join('');

            return `<div class="kanban-col">
                <div class="kanban-col-head space-y-1.5">
                    <div class="flex items-start justify-between gap-2">
                        <a href="${escapeHtml(project.url)}" class="font-bold text-sm hover:underline break-words">${escapeHtml(project.name)}</a>
                        <span class="badge badge-info shrink-0">${project.orders_count}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-label">
                        ${deadlineBadge}
                        <span class="badge badge-neutral">Qty ${formatNumber(project.total_qty)}</span>
                    </div>
                </div>
                <div class="kanban-col-body">${cards}</div>
            </div>`;
        })
        .join('');
}

function renderStatusKanban(container, columns) {
    if (!columns || columns.length === 0) {
        container.innerHTML = '<p class="text-muted">Belum ada pesanan.</p>';
        return;
    }

    container.innerHTML = columns
        .map((col) => {
            const cards = col.cards.length === 0
                ? '<p class="py-4 text-center text-label text-muted">Kosong</p>'
                : col.cards
                    .map((order) => `
                        <div class="kanban-card space-y-1.5">
                            <div class="flex items-center justify-between gap-1.5">
                                <a href="${escapeHtml(order.url)}" class="code-chip">${escapeHtml(order.code)}</a>
                                <span class="text-label font-medium">Qty ${formatNumber(order.qty)}</span>
                            </div>
                            <a href="${escapeHtml(order.url)}" class="block font-semibold text-sm hover:underline break-words">${escapeHtml(order.company_name)}</a>
                            <p class="text-label text-muted truncate"><i class="fa-solid fa-folder-open" aria-hidden="true"></i> ${escapeHtml(order.project_name)}</p>
                            ${order.grand_total !== undefined ? `<p class="text-label font-semibold tabular-nums">${formatRupiah(order.grand_total)}</p>` : ''}
                            <div class="flex items-center justify-between text-label text-muted pt-1">
                                <span>${order.deadline ? `<i class="fa-regular fa-calendar" aria-hidden="true"></i> ${escapeHtml(formatDate(order.deadline))}` : ''}</span>
                                <span>${order.checked_count}/${order.items_count} item</span>
                            </div>
                            ${order.can_advance ? `<button type="button" class="btn btn-primary btn-sm w-full mt-1" data-kanban-advance="${order.id}" data-next-status="${escapeHtml(order.next_status)}">Lanjut: ${escapeHtml(order.next_label)} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>` : ''}
                        </div>`)
                    .join('');

            return `<div class="kanban-col">
                <div class="kanban-col-head flex items-center justify-between gap-2">
                    <span class="font-bold text-sm">${escapeHtml(col.label)}</span>
                    <span class="badge badge-${col.badge}">${col.count}</span>
                </div>
                <div class="kanban-col-body">${cards}</div>
            </div>`;
        })
        .join('');
}

function initDashboardBoard() {
    const root = document.getElementById('dashboard-board');
    if (!root) {
        return;
    }

    const url = root.dataset.boardUrl;
    const calGrid = root.querySelector('[data-cal-grid]');
    const calTitle = root.querySelector('[data-cal-title]');
    const projKanban = root.querySelector('[data-kanban-project]');
    const statusKanban = root.querySelector('[data-kanban-status]');

    let currentMonth = '';

    const loadBoard = async (month = '') => {
        try {
            const qs = month ? `?month=${encodeURIComponent(month)}` : '';
            const { data } = await request(`${url}${qs}`);
            currentMonth = data.month;
            renderCalendar(calGrid, calTitle, data);
            renderProjectKanban(projKanban, data.projects_kanban);
            renderStatusKanban(statusKanban, data.status_kanban);
        } catch (error) {
            calGrid.innerHTML = `<p class="text-danger">${escapeHtml(error.message ?? 'Gagal memuat papan produksi.')}</p>`;
        }
    };

    const shiftMonth = (delta) => {
        if (!currentMonth) return '';
        const [y, m] = currentMonth.split('-').map(Number);
        const date = new Date(y, m - 1 + delta, 1);
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
    };

    root.addEventListener('click', async (event) => {
        const tabBtn = event.target.closest('[data-board-tab]');
        if (tabBtn) {
            const target = tabBtn.dataset.boardTab;
            root.querySelectorAll('[data-board-tab]').forEach((btn) => {
                const active = btn.dataset.boardTab === target;
                btn.className = `btn btn-sm ${active ? 'btn-primary' : 'btn-secondary'}`;
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            root.querySelectorAll('[data-board-panel]').forEach((panel) => {
                panel.hidden = panel.dataset.boardPanel !== target;
            });
            return;
        }

        const navBtn = event.target.closest('[data-cal-nav]');
        if (navBtn) {
            const dir = navBtn.dataset.calNav;
            if (dir === 'today') {
                loadBoard('');
            } else {
                loadBoard(shiftMonth(dir === 'next' ? 1 : -1));
            }
            return;
        }

        const advBtn = event.target.closest('[data-kanban-advance]');
        if (advBtn) {
            advBtn.disabled = true;
            try {
                const res = await request(`/orders/${advBtn.dataset.kanbanAdvance}/status`, {
                    method: 'PATCH',
                    body: { status: advBtn.dataset.nextStatus },
                });
                toast(res.message ?? 'Status diperbarui.');
                await loadBoard(currentMonth);
            } catch (error) {
                toast(error.message ?? 'Gagal memperbarui status.', 'error');
                advBtn.disabled = false;
            }
        }
    });

    loadBoard();
}

export function initDashboard() {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-spotlight]').forEach(spotlight);
    initDashboardBoard();

    if (reduced) {
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    countUp(entry.target);
                }
            });
        },
        { threshold: 0.4 },
    );

    document.querySelectorAll('[data-count]').forEach((element) => observer.observe(element));
}
