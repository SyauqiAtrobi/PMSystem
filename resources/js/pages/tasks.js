import { escapeHtml, formatDate, formatDateTime, formatNumber, appUrl } from '../ajax-helpers.js';
import {
    bindForm,
    closeModal,
    confirmRequest,
    fillForm,
    initAttachments,
    initTabbedTables,
    openModal,
    request,
    resetForm,
    setMethod,
    table,
    toast,
} from './common.js';

const overdueBadge = '<span class="badge badge-danger">Lewat deadline</span>';

function taskTable(tab) {
    const isAll = tab === 'semua';

    return table(`tasks-${tab}`, {
        filters: [...(isAll ? ['assignee_id'] : []), 'project_id', 'status', 'from', 'to'],
        params: isAll ? {} : { mine: 1 },
        rowTarget: '[data-task-open]',
        rowClass: (row) => (row.status === 'selesai' ? 'opacity-70' : ''),
        onLoad: ({ summary }) => {
            if (summary && document.getElementById(`tasks-${tab}`).closest('[data-tab-panel]:not([hidden])')) {
                document.querySelector('[data-task-open-count] .stat-value')?.replaceChildren(formatNumber(summary.open));
                document.querySelector('[data-task-overdue-count] .stat-value')?.replaceChildren(formatNumber(summary.overdue));
                document.querySelector('[data-task-done-count] .stat-value')?.replaceChildren(formatNumber(summary.done));
            }
        },
        columns: [
            {
                label: 'Tugas',
                render: (row) => `<div class="min-w-0"><button type="button" class="link-action text-left font-semibold break-words" data-task-open="${row.id}">${escapeHtml(row.title)}</button>
                    <span class="block text-label text-muted">${escapeHtml(row.project ?? 'Tanpa proyek')}</span>
                    <span class="badge badge-${row.priority_badge}">Prioritas ${escapeHtml(row.priority_label.toLowerCase())}</span></div>`,
            },
            ...(isAll ? [{ label: 'Penanggung jawab', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-solid fa-user text-muted" aria-hidden="true"></i>${escapeHtml(row.assignee ?? '-')}</span>` }] : []),
            { label: 'Tanggal', render: (row) => `<span class="inline-flex items-center gap-1.5"><i class="fa-regular fa-calendar text-muted" aria-hidden="true"></i>${escapeHtml(formatDate(row.task_date))}</span>` },
            {
                label: 'Deadline',
                render: (row) => (row.deadline
                    ? `<span class="inline-flex flex-wrap items-center gap-1.5"><i class="fa-regular fa-clock text-muted" aria-hidden="true"></i>${escapeHtml(formatDateTime(row.deadline))} ${row.overdue ? overdueBadge : ''}</span>`
                    : '<span class="text-muted">-</span>'),
            },
            {
                label: 'Status',
                render: (row) => `<span class="ship-progress"><span><span class="badge badge-${row.status_badge}">${escapeHtml(row.status_label)}</span> <span class="text-label tabular-nums">${row.progress}%</span></span>
                    <span class="progress-bar" data-done="${row.status === 'selesai'}" style="--v:${row.progress}%"><span></span></span></span>`,
            },
            {
                label: 'Aksi',
                align: 'right',
                render: (row) => {
                    const actions = [
                        row.can_manage && `<button type="button" class="btn btn-secondary btn-sm" data-task-edit-row="${row.id}" aria-label="Ubah ${escapeHtml(row.title)}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>`,
                        row.can_update && row.status !== 'selesai' && `<button type="button" class="btn btn-primary btn-sm" data-task-finish="${row.id}" data-title="${escapeHtml(row.title)}" aria-label="Selesaikan ${escapeHtml(row.title)}"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Selesaikan</button>`,
                    ].filter(Boolean);

                    return actions.length > 0 ? `<span class="flex flex-wrap justify-end gap-1">${actions.join('')}</span>` : '<span class="text-muted">-</span>';
                },
            },
        ],
    });
}

function taskInfo(task) {
    const tile = (label, value) => `<div><dt>${label}</dt><dd class="break-words">${value}</dd></div>`;

    return `<div class="ship-modal-head">
            <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
            <p class="min-w-0 flex-1"><span class="block font-semibold break-words">${escapeHtml(task.title)}</span>
                <span class="block text-label text-muted">${escapeHtml(task.project ?? 'Tanpa proyek')}</span></p>
        </div>
        <dl class="ship-tiles mt-3">
            ${tile('Status', `${escapeHtml(task.status_label)} · ${task.progress}%`)}
            ${tile('Prioritas', escapeHtml(task.priority_label))}
            ${tile('Penanggung jawab', escapeHtml(task.assignee ?? '-'))}
        </dl>
        <dl class="info-list mt-3">
            <div><dt>Tanggal</dt><dd>${escapeHtml(formatDate(task.task_date))}</dd></div>
            <div><dt>Deadline</dt><dd>${task.deadline ? `${escapeHtml(formatDateTime(task.deadline))} ${task.overdue ? overdueBadge : ''}` : '-'}</dd></div>
            ${task.completed_at ? `<div><dt>Selesai pada</dt><dd>${escapeHtml(formatDateTime(task.completed_at))}</dd></div>` : ''}
            ${task.description ? `<div><dt>Keterangan</dt><dd class="break-words whitespace-pre-line">${escapeHtml(task.description)}</dd></div>` : ''}
        </dl>`;
}

export function initDailyTasks() {
    const progressForm = document.getElementById('task-progress-form');
    const noteForm = document.getElementById('task-note-form');
    const fileForm = document.getElementById('task-file-form');
    const form = document.getElementById('task-form');
    const linkedTask = Number(new URLSearchParams(window.location.search).get('task'));
    let current = null;

    const lists = initTabbedTables({ saya: () => taskTable('saya'), semua: () => taskTable('semua') });
    const reloadLists = () => Object.values(lists).forEach((list) => list.load());

    const render = ({ task, notes, attachments }) => {
        current = task;
        document.getElementById('task-info').innerHTML = taskInfo(task);
        document.getElementById('task-notes').innerHTML = notes.map((note) => `
            <li class="ship-history-row"><span class="ship-dot" aria-hidden="true"><i class="fa-solid fa-comment"></i></span><span class="min-w-0 flex-1 break-words whitespace-pre-line">${escapeHtml(note.note)}<span class="block text-label text-muted">${escapeHtml(note.user ?? '-')} · ${escapeHtml(formatDateTime(note.created_at))}</span></span></li>`).join('')
            || '<li class="text-muted">Belum ada catatan.</li>';
        document.getElementById('task-files').innerHTML = attachments.map((file) => `
            <li class="flex items-center gap-3">
                ${file.mime.startsWith('image/') ? `<img src="${escapeHtml(file.url)}" alt="" loading="lazy" class="size-12 rounded border border-line object-cover">` : ''}
                <a class="link-action min-w-0 flex-1" href="${escapeHtml(file.url)}" target="_blank" rel="noopener"><span class="truncate">${escapeHtml(file.name)}</span></a>
                ${file.can_delete ? `<button type="button" class="btn btn-ghost btn-sm text-danger" data-attachment-delete="${file.id}" aria-label="Hapus ${escapeHtml(file.name)}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>` : ''}
            </li>`).join('') || '<li class="text-muted">Belum ada dokumentasi.</li>';

        progressForm.action = appUrl(`/daily-tasks/${task.id}/progress`);
        noteForm.action = appUrl(`/daily-tasks/${task.id}/notes`);
        fileForm.action = appUrl(`/daily-tasks/${task.id}/attachments`);
        fillForm(progressForm, { status: task.status, progress: task.progress });
        // Tugas selesai hanya dibuka kembali oleh pengelola (BR-31).
        progressForm.hidden = !task.can_update || (task.status === 'selesai' && !task.can_manage);
        noteForm.hidden = !task.can_update;
        fileForm.hidden = !task.can_update;
        document.querySelector('[data-task-manage]').hidden = !task.can_manage;
    };

    const load = async (id) => {
        try {
            render((await request(`/daily-tasks/${id}`)).data);

            return true;
        } catch (error) {
            toast(error.message ?? 'Tugas gagal dimuat.', 'error');

            return false;
        }
    };

    const open = async (id, trigger) => {
        [progressForm, noteForm, fileForm].forEach(resetForm);

        if (await load(id)) {
            openModal('task-detail', trigger);
        }
    };

    const refresh = async () => {
        reloadLists();
        await load(current.id);
    };

    progressForm.elements.status.addEventListener('change', () => {
        const { status, progress } = progressForm.elements;
        progress.value = { selesai: 100, belum_dikerjakan: 0 }[status.value] ?? (progress.value === '100' ? 0 : progress.value);
    });

    bindForm('task-progress-form', { onSuccess: refresh });
    bindForm('task-note-form', {
        onSuccess: () => {
            resetForm(noteForm);
            refresh();
        },
    });
    initAttachments(async () => {
        resetForm(fileForm);
        await refresh();
    });

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-task-open]');
        const finish = event.target.closest('[data-task-finish]');
        const editRow = event.target.closest('[data-task-edit-row]');

        if (opener) {
            open(opener.dataset.taskOpen, opener);
        } else if (editRow) {
            load(editRow.dataset.taskEditRow).then((loaded) => loaded && document.querySelector('[data-task-edit]').click());
        } else if (finish) {
            confirmRequest(finish, {
                url: `/daily-tasks/${finish.dataset.taskFinish}/progress`,
                message: `Selesaikan tugas "${finish.dataset.title}"? Progres menjadi 100%.`,
                acceptLabel: 'Selesaikan',
                danger: false,
                body: { status: 'selesai' },
                onDone: reloadLists,
                onError: reloadLists,
            });
        }
    });

    if (linkedTask > 0) {
        open(linkedTask);
    }

    if (form) {
        initTaskForm(form, () => current, reloadLists);
    }
}

function initTaskForm(form, currentTask, reloadLists) {
    const { project_id: project, assignee_id: assignee } = form.elements;
    const people = [...assignee.options].slice(1);

    const sync = () => {
        const members = project.selectedOptions[0]?.dataset.members?.split(',');
        const selected = assignee.value;
        assignee.replaceChildren(assignee.options[0], ...people.filter((person) => !members || members.includes(person.value)));
        assignee.value = selected;
        assignee.selectedIndex = Math.max(assignee.selectedIndex, 0);
        assignee.dispatchEvent(new CustomEvent('app:sync'));
    };

    const open = (task, trigger) => {
        resetForm(form);
        setMethod(form, task ? 'PUT' : 'POST');
        form.action = appUrl(task ? `/daily-tasks/${task.id}` : '/daily-tasks');
        document.getElementById('task-modal-title').textContent = task ? 'Ubah tugas' : 'Buat tugas';

        if (task) {
            fillForm(form, {
                title: task.title,
                project_id: task.project_id,
                task_date: task.task_date,
                deadline: task.deadline?.replace(' ', 'T').slice(0, 16),
                priority: task.priority,
                description: task.description,
            });
        }

        sync();

        if (task) {
            fillForm(form, { assignee_id: task.assignee_id });
        }

        openModal('task-modal', trigger);
    };

    project.addEventListener('change', sync);
    document.addEventListener('click', (event) => {
        const create = event.target.closest('[data-task-create]');
        const edit = event.target.closest('[data-task-edit]');
        const remove = event.target.closest('[data-task-delete]');

        if (create) {
            open(null, create);
        } else if (edit) {
            closeModal('task-detail');
            open(currentTask(), edit);
        } else if (remove) {
            confirmRequest(remove, {
                url: `/daily-tasks/${currentTask().id}`,
                method: 'DELETE',
                message: `Hapus tugas "${currentTask().title}"?`,
                acceptLabel: 'Hapus',
                onDone: () => {
                    closeModal('task-detail');
                    reloadLists();
                },
            });
        }
    });

    bindForm('task-form', {
        onSuccess: () => {
            form.dataset.dirty = 'false';
            closeModal('task-modal');
            reloadLists();
        },
    });
}
