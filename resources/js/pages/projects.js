import { appUrl, escapeHtml, formatDate, request, toast } from '../ajax-helpers.js';
import { setChipCounts } from '../filter-chips.js';
import { initComplaints } from './complaints.js';
import { bindForm, closeModal, confirmRequest, fillForm, openModal, resetForm, setMethod, table } from './common.js';
import { expenseTable } from './expenses.js';
import { stockTable } from './inventory.js';
import { initLossForm, lossTable } from './losses.js';
import { orderTable } from './orders.js';
import { initReturnActions, refundTable, returnTable } from './returns.js';
import { initProfit } from './reports.js';
import { shipmentTable } from './shipments.js';

const initials = (name) =>
    String(name)
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');

export function initProjects() {
    const labels = [...document.querySelectorAll('#projects-table th')].map((header) => header.textContent.trim());
    const list = table('projects-table', {
        filters: ['status', 'archived'],
        rowHref: (row) => appUrl(`/projects/${row.id}`),
        onLoad: (data) => setChipCounts(document.getElementById('projects-table'), data.counts),
        columns: [
            {
                label: 'Kode',
                render: (row) => `<a class="code-chip" href="${appUrl(`/projects/${row.id}`)}">${escapeHtml(row.code)}</a>`,
            },
            {
                label: 'Nama',
                render: (row) => `<a class="project-name" href="${appUrl(`/projects/${row.id}`)}">${escapeHtml(row.name)}</a>`,
            },
            {
                label: 'PIC',
                render: (row) =>
                    row.pic
                        ? `<span class="inline-flex items-center gap-2"><span class="avatar" aria-hidden="true">${escapeHtml(initials(row.pic))}</span>${escapeHtml(row.pic)}</span>`
                        : '<span class="text-muted">-</span>',
            },
            {
                label: 'Target',
                render: (row) =>
                    `<span class="inline-flex items-center gap-1.5 ${row.overdue ? 'text-danger font-medium' : ''}"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.target_date))}</span>`,
            },
            {
                label: 'Status',
                render: (row) =>
                    `<div class="flex flex-wrap gap-1"><span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span>${
                        row.overdue ? ' <span class="badge badge-danger">Terlambat</span>' : ''
                    }${(row.order_summary ?? []).map((s) => `<span class="badge badge-neutral">${escapeHtml(s)}</span>`).join('')}</div>`,
            },
            {
                label: 'Progres',
                render: (row) => `
                    <div class="flex items-center gap-2">
                        <span class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${Number(row.progress)}"
                            data-done="${Number(row.progress) >= 100}" style="--v: ${Number(row.progress)}%"><span></span></span>
                        <span class="text-label font-medium tabular-nums">${Number(row.progress)}%</span>
                    </div>`,
            },
            {
                label: 'Aksi',
                align: 'right',
                render: (row) => `<span class="flex flex-wrap justify-end gap-1">${[
                    row.can_update && `<button type="button" class="btn btn-secondary btn-sm" data-project-edit data-id="${row.id}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>`,
                    row.can_archive && `<button type="button" class="btn btn-secondary btn-sm" data-project-archive data-id="${row.id}"
                        data-archived="${row.archived ? 1 : 0}"><i class="fa-solid ${row.archived ? 'fa-box-open' : 'fa-box-archive'}" aria-hidden="true"></i> ${row.archived ? 'Aktifkan' : 'Arsipkan'}</button>`,
                    row.can_delete && `<button type="button" class="btn btn-secondary btn-sm btn-outline-danger" data-project-delete data-id="${row.id}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus</button>`,
                ].filter(Boolean).join('')}</span>`,
            },
        ].filter((column) => labels.includes(column.label)),
    });

    const form = document.getElementById('project-form');

    if (!form) {
        return;
    }

    const openForm = async (trigger, id = null) => {
        resetForm(form);
        form.action = appUrl(id ? `/projects/${id}` : '/projects');
        setMethod(form, id ? 'PUT' : 'POST');
        form.dataset.mode = id ? 'edit' : 'create';
        document.getElementById('project-modal-title').textContent = id ? 'Ubah Proyek' : 'Tambah Proyek';

        if (id) {
            try {
                const payload = await request(`/projects/${id}/edit`);
                fillForm(form, {
                    name: payload.data.name,
                    description: payload.data.description ?? '',
                    pic_id: payload.data.pic_id,
                    start_date: payload.data.start_date,
                    target_date: payload.data.target_date ?? '',
                    notes: payload.data.notes ?? '',
                    status: payload.data.status,
                    members: payload.data.members,
                });
            } catch (error) {
                toast('Data proyek tidak dapat dimuat.', 'error');
                return;
            }
        }

        openModal('project-modal', trigger);
    };

    document.querySelector('[data-project-create]')?.addEventListener('click', (event) => openForm(event.currentTarget));

    const archive = (button, id, archived, message) =>
        confirmRequest(button, {
            url: `/projects/${id}/archive`,
            method: 'PATCH',
            message,
            danger: !archived,
            acceptLabel: archived ? 'Aktifkan' : 'Arsipkan',
            onDone: () => list.load(),
        });

    // Baris dimuat lewat fetch, jadi tombolnya ditangani dari tabel.
    document.getElementById('projects-table').addEventListener('click', (event) => {
        const bulkButton = event.target.closest('[data-project-bulk]');
        if (bulkButton) {
            const ids = list.getSelectedIds();
            if (ids.length === 0) {
                return;
            }
            const action = bulkButton.dataset.projectBulk;
            const labelsMap = {
                berjalan: ['Tandai Berjalan', `Ubah status ${ids.length} proyek terpilih menjadi Berjalan?`, false],
                archive: ['Arsipkan', `Arsipkan ${ids.length} proyek terpilih?`, true],
                unarchive: ['Aktifkan', `Aktifkan kembali ${ids.length} proyek terpilih?`, false],
                delete: ['Hapus', `Hapus ${ids.length} proyek terpilih yang belum memiliki data turunan?`, true],
            };
            const [acceptLabel, message, danger] = labelsMap[action];
            confirmRequest(bulkButton, {
                url: '/projects/bulk',
                method: 'POST',
                message,
                danger,
                acceptLabel,
                body: { ids, action },
                onDone: () => {
                    list.clearSelection();
                    list.load();
                },
            });
            return;
        }

        const button = event.target.closest('button[data-id]');

        if (!button) {
            return;
        }

        const { id } = button.dataset;

        if (button.matches('[data-project-edit]')) {
            openForm(button, Number(id));
        } else if (button.matches('[data-project-archive]')) {
            const archived = button.dataset.archived === '1';
            archive(button, id, archived, archived ? 'Aktifkan kembali proyek ini?' : 'Arsipkan proyek ini?');
        } else if (button.matches('[data-project-delete]')) {
            confirmRequest(button, {
                url: `/projects/${id}`,
                method: 'DELETE',
                message: 'Hapus proyek ini? Tindakan ini permanen.',
                acceptLabel: 'Hapus',
                onDone: () => list.load(),
                onError: (error) => {
                    if (error.status === 422) {
                        archive(button, id, false, 'Proyek memiliki data turunan sehingga tidak dapat dihapus. Arsipkan sekarang?');
                    }
                },
            });
        }
    });

    bindForm('project-form', {
        onSuccess: () => {
            closeModal('project-modal');
            list?.load();
        },
    });
}

export function initProjectShow() {
    const root = document.querySelector('[data-project-id]');
    const projectId = root?.dataset.projectId;

    if (!projectId) {
        return;
    }

    const selected = document.querySelector('[data-tabs] [aria-selected="true"]');
    const current = selected.dataset.tab;
    selected.scrollIntoView({ block: 'nearest', inline: 'center' });
    document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.tabPanel !== current;
    });

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-project-action]');

        if (button) {
            // Status proyek mengubah tombol di semua tab, jadi halaman dimuat ulang setelah toast sempat terbaca.
            const reload = () => setTimeout(() => window.location.reload(), 1200);
            confirmRequest(button, {
                url: `/projects/${projectId}/${button.dataset.projectAction}`,
                method: 'POST',
                message: button.dataset.message,
                reason: button.dataset.needsReason !== undefined,
                danger: button.dataset.projectAction === 'cancel',
                acceptLabel: button.dataset.accept,
                onDone: reload,
            });
        }
    });

    // Tabel tab dimuat sekali, saat tabnya pertama kali dibuka.
    const once = (id, load) => () => {
        const holder = document.getElementById(id);

        if (holder && holder.dataset.loaded !== 'true') {
            holder.dataset.loaded = 'true';
            load(id);
        }
    };

    const returnLists = [];
    initReturnActions(() => returnLists.forEach((list) => list.load()));

    const loaders = {
        pesanan: once('project-orders', (id) => orderTable(id, { params: { project_id: projectId }, syncUrl: false })),
        pengeluaran: once('project-expenses', (id) => expenseTable(id, { params: { project_id: projectId }, syncUrl: false })),
        kedatangan: once('project-shipments', (id) => shipmentTable(id, { params: { project_id: projectId }, syncUrl: false })),
        stok: once('project-stock', (id) => stockTable(id, { params: { project_id: projectId }, syncUrl: false })),
        retur: () => {
            ['project-returns', 'project-refunds'].forEach((id, index) => {
                once(id, () => {
                    returnLists.push([returnTable, refundTable][index](id, { params: { project_id: projectId }, syncUrl: false }));
                })();
            });
        },
        komplain: once('project-complaints', initComplaints),
        kerugian: once('project-losses', (id) => {
            initLossForm();
            lossTable(id, { syncUrl: false });
        }),
        profit: once('profit-content', () => initProfit(projectId)),
    };

    document.addEventListener('app:tab-changed', (event) => {
        document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.tabPanel !== event.detail.tab;
        });
        loaders[event.detail.tab]?.();
    });

    loaders[current]?.();
}
