import { clearFieldErrors, escapeHtml, formatNumber, formatRupiah, setLoading, showFieldErrors } from '../ajax-helpers.js';
import { confirmAction } from '../app.js';
import { table, toast } from './common.js';

const toastMessages = {
    success: 'Data berhasil disimpan.',
    error: 'Data gagal disimpan. Periksa koneksi lalu coba lagi.',
    warning: 'Stok hampir habis.',
    info: 'Ada pembaruan data.',
};

const confirmations = {
    safe: { message: 'Simpan perubahan ini?', danger: false, acceptLabel: 'Simpan' },
    danger: { message: 'Hapus data contoh ini?', acceptLabel: 'Hapus' },
    reason: { message: 'Batalkan data contoh ini?', requireReason: true, acceptLabel: 'Batalkan data' },
};

const wait = (milliseconds) => new Promise((resolve) => {
    setTimeout(resolve, milliseconds);
});

export function initUiKit() {
    table('kit-table', {
        filters: ['status'],
        columns: [
            { label: 'Nomor', align: 'right', render: (row) => formatNumber(row.number) },
            { label: 'Barang', render: (row) => escapeHtml(row.name) },
            { label: 'Nominal', align: 'right', render: (row) => formatRupiah(row.amount) },
            { label: 'Status', render: () => '<span class="badge badge-success">Tersedia</span>' },
        ],
    });

    document.addEventListener('app:tab-changed', ({ detail }) => {
        document.querySelectorAll('[data-kit-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.kitPanel !== detail.tab;
        });
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-kit-toast], [data-kit-toasts], [data-kit-confirm], [data-kit-loading]');

        if (!button) {
            return;
        }

        if (button.dataset.kitToast) {
            toast(toastMessages[button.dataset.kitToast], button.dataset.kitToast);
        } else if (button.dataset.kitToasts !== undefined) {
            Object.entries(toastMessages).forEach(([tone, message]) => toast(message, tone));
        } else if (button.dataset.kitConfirm) {
            const answer = await confirmAction(confirmations[button.dataset.kitConfirm]);
            toast(answer === null ? 'Dibatalkan.' : `Disetujui. ${answer.reason ? `Alasan: ${answer.reason}` : ''}`.trim(), 'info');
        } else {
            setLoading(button, true);
            await wait(2000);
            setLoading(button, false);
        }
    });

    // Form contoh tidak mengirim apa pun ke server.
    document.querySelectorAll('[data-kit-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = form.querySelector('[type="submit"]');
            clearFieldErrors(form);
            setLoading(button, true);
            await wait(1000);
            setLoading(button, false);

            const errors = Object.fromEntries([...form.querySelectorAll('[data-kit-required]')]
                .map((wrap) => wrap.querySelector('[name]'))
                .filter((field) => field.value === '')
                .map((field) => [field.name, ['Kolom ini wajib diisi.']]));

            if (Object.keys(errors).length > 0) {
                showFieldErrors(form, errors);
                return;
            }

            toast(`Nilai terkirim: ${[...new FormData(form)].filter(([name, value]) => typeof value === 'string' && name !== 'password').map(([name, value]) => `${name}=${value}`).join(', ')}`, 'info');
            form.dataset.dirty = 'false';
        });
    });
}
