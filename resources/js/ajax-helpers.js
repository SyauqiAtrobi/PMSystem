const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const rupiahFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const numberFormatter = new Intl.NumberFormat('id-ID');

/**
 * Token kiriman dipertahankan sampai server menyatakan berhasil, sehingga kiriman yang diulang
 * (klik ganda, timeout, koneksi putus) memakai token yang sama dan tidak tercatat dua kali.
 * Form memakai satu token per form; permintaan lain satu token per method, URL, dan isi yang sama.
 */
const formTokens = new WeakMap();
const requestTokens = new Map();

document.addEventListener('reset', (event) => formTokens.delete(event.target));

/**
 * UUID v4 lewat getRandomValues karena crypto.randomUUID tidak tersedia di HTTP non-localhost.
 *
 * @returns {string}
 */
function createSubmissionToken() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

/**
 * @param {Map<string, string>|WeakMap<HTMLFormElement, string>} store
 * @param {string|HTMLFormElement} key
 * @returns {string}
 */
function tokenFor(store, key) {
    if (!store.has(key)) {
        store.set(key, createSubmissionToken());
    }

    return store.get(key);
}

/**
 * @typedef {object} RequestOptions
 * @property {string} [method]
 * @property {Record<string, unknown>|FormData|null} [body]
 * @property {number} [timeout]
 * @property {AbortSignal} [signal]
 * @property {Record<string, string>} [headers]
 * @property {HTMLFormElement} [form] Form asal kiriman, pemilik token pengiriman.
 * @property {(ratio: number) => void} [onProgress] Progres unggah 0..1; hanya untuk body FormData.
 */

/**
 * Jumlah permintaan yang sedang berjalan; progress bar atas tampil bila ada yang lebih lama dari 150 ms.
 */
let pendingRequests = 0;

function trackPending(delta) {
    pendingRequests += delta;
    window.dispatchEvent(new CustomEvent('app:pending', { detail: { pending: pendingRequests } }));
}

export class HttpError extends Error {
    /**
     * @param {string} message
     * @param {number} status
     * @param {Record<string, string[]>} errors
     */
    constructor(message, status, errors = {}) {
        super(message);
        this.name = 'HttpError';
        this.status = status;
        this.errors = errors;
    }
}

/**
 * Satu pembungkus fetch: CSRF, Accept JSON, timeout, pembatalan, dan error terstruktur.
 *
 * @param {string} url
 * @param {RequestOptions} [options]
 * @returns {Promise<any>}
 */
export async function request(url, options = {}) {
    url = appUrl(url);
    const controller = new AbortController();
    const timeout = options.timeout ?? (options.body instanceof FormData ? 120000 : 15000);
    const timer = setTimeout(() => controller.abort(), timeout);

    options.signal?.addEventListener('abort', () => controller.abort(), { once: true });

    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
        ...(options.headers ?? {}),
    };

    let body = options.body ?? null;

    if (body !== null && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }

    const method = (options.method ?? 'GET').toUpperCase();
    const tokenStore = options.form ? formTokens : requestTokens;
    const tokenKey = options.form ?? `${method} ${url} ${body instanceof FormData ? JSON.stringify([...body]) : body}`;

    if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
        headers['X-Submission-Token'] = tokenFor(tokenStore, tokenKey);
    }

    trackPending(1);

    try {
        const response = await send(url, { method, headers, body, signal: controller.signal, onProgress: options.onProgress });
        const text = response.text;
        let payload = null;

        if (text !== '') {
            try {
                payload = JSON.parse(text);
            } catch {
                payload = null;
            }
        }

        if (response.ok && text !== '' && payload === null) {
            throw new HttpError('Respons server tidak dapat dibaca. Muat ulang halaman lalu coba lagi.', response.status);
        }

        if (!response.ok) {
            const message = payload?.message ?? defaultMessage(response.status);
            const errors = payload?.errors ?? {};

            if (response.status === 401 || response.status === 419) {
                window.dispatchEvent(new CustomEvent('app:session-expired', { detail: { message } }));
            }

            throw new HttpError(message, response.status, errors);
        }

        if (tokenStore.get(tokenKey) === headers['X-Submission-Token']) {
            tokenStore.delete(tokenKey);
        }

        return payload;
    } catch (error) {
        if (error.name === 'AbortError') {
            throw new HttpError('Permintaan dibatalkan atau melebihi batas waktu.', 0);
        }

        if (error instanceof HttpError) {
            throw error;
        }

        throw new HttpError('Tidak dapat menghubungi server. Periksa koneksi Anda.', 0);
    } finally {
        clearTimeout(timer);
        trackPending(-1);
    }
}

/**
 * Fetch biasa, atau XMLHttpRequest bila progres unggah diminta (fetch tidak melaporkannya).
 *
 * @param {string} url
 * @param {{method: string, headers: Record<string, string>, body: BodyInit|null, signal: AbortSignal, onProgress?: (ratio: number) => void}} init
 * @returns {Promise<{ok: boolean, status: number, text: string}>}
 */
async function send(url, { method, headers, body, signal, onProgress }) {
    if (!onProgress || !(body instanceof FormData)) {
        const response = await fetch(url, { method, headers, body, signal, credentials: 'same-origin' });

        return { ok: response.ok, status: response.status, text: await response.text() };
    }

    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(method, url);
        Object.entries(headers).forEach(([name, value]) => xhr.setRequestHeader(name, value));
        xhr.withCredentials = true;
        xhr.upload.addEventListener('progress', (event) => event.lengthComputable && onProgress(event.loaded / event.total));
        xhr.addEventListener('load', () => resolve({ ok: xhr.status >= 200 && xhr.status < 300, status: xhr.status, text: xhr.responseText }));
        xhr.addEventListener('error', () => reject(new TypeError('network')));
        signal.addEventListener('abort', () => {
            xhr.abort();
            reject(Object.assign(new Error('abort'), { name: 'AbortError' }));
        }, { once: true });
        xhr.send(body);
    });
}

/**
 * @param {number} status
 * @returns {string}
 */
function defaultMessage(status) {
    return (
        {
            401: 'Sesi Anda berakhir. Silakan masuk kembali.',
            403: 'Anda tidak memiliki izin untuk tindakan ini.',
            404: 'Data tidak ditemukan.',
            409: 'Data sudah berubah. Muat ulang lalu coba lagi.',
            419: 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            422: 'Periksa kembali isian Anda.',
            429: 'Terlalu banyak percobaan. Coba lagi sebentar.',
            500: 'Terjadi kesalahan pada server. Silakan coba lagi.',
        }[status] ?? `Permintaan gagal (${status}).`
    );
}

/**
 * Menampilkan error validasi per field dan memindahkan fokus ke field pertama yang salah.
 *
 * @param {HTMLFormElement} form
 * @param {Record<string, string[]>} errors
 * @returns {string[]} pesan yang tidak memiliki field di form
 */
export function showFieldErrors(form, errors = {}) {
    clearFieldErrors(form);

    let first = null;
    const unplaced = [];

    Object.entries(errors).forEach(([field, messages]) => {
        const [key, ...rest] = field.split('.');
        const name = key + rest.map((part) => `[${part}]`).join('');
        const named = form.querySelector(`[name="${name}"]`) ?? form.querySelector(`[name="${key}"], [name="${key}[]"]`);
        // Input nominal menyimpan nilai pada field tersembunyi; error ditempel pada input yang terlihat.
        const input = named?.dataset.moneyValue !== undefined
            ? named.parentElement.querySelector('[data-money-input]')
            : named?.dataset.phoneValue !== undefined
              ? named.parentElement.querySelector('[data-phone-input]')
              : named?.dataset.searchableSource !== undefined
                ? named.closest('[data-searchable]').querySelector('[data-ss-trigger]')
                : named;

        if (!input || input.type === 'hidden') {
            unplaced.push([messages].flat()[0]);
            return;
        }

        input.setAttribute('aria-invalid', 'true');
        input.dataset.helpId ??= input.getAttribute('aria-describedby') ?? '';
        input.setAttribute('aria-describedby', `${input.dataset.helpId} ${input.id || input.name}-error`.trim());

        const holder = document.createElement('p');
        holder.className = 'form-error';
        holder.dataset.fromServer = 'true';
        holder.id = `${input.id || input.name}-error`;
        holder.textContent = Array.isArray(messages) ? messages[0] : String(messages);
        (input.closest('.input-password, [data-phone-row]') ?? input).insertAdjacentElement('afterend', holder);

        first ??= input;
    });

    first?.focus();

    return unplaced;
}

/**
 * @param {HTMLFormElement} form
 */
export function clearFieldErrors(form) {
    form.querySelectorAll('[aria-invalid="true"]').forEach((input) => {
        input.removeAttribute('aria-invalid');
        // Teks bantuan tetap terhubung setelah error hilang.
        if (input.dataset.helpId) {
            input.setAttribute('aria-describedby', input.dataset.helpId);
        } else {
            input.removeAttribute('aria-describedby');
        }
    });
    form.querySelectorAll('.form-error[data-from-server]').forEach((node) => node.remove());
    form.querySelectorAll('.form-error').forEach((node) => {
        if (node.id.endsWith('-error')) {
            node.remove();
        }
    });
}

/**
 * @param {HTMLButtonElement|null} button
 * @param {boolean} loading
 */
export function setLoading(button, loading) {
    if (!button) {
        return;
    }

    button.dataset.loading = loading ? 'true' : 'false';
    button.disabled = loading;
    button.setAttribute('aria-busy', loading ? 'true' : 'false');
}

/**
 * @param {string} message
 * @param {'success'|'error'|'warning'|'info'} [tone]
 */
export function toast(message, tone = 'success') {
    window.dispatchEvent(new CustomEvent('app:toast', { detail: { message, tone } }));
}

/**
 * Menampilkan progres unggah pada dropzone yang berisi file.
 *
 * @param {HTMLFormElement} form
 * @returns {{onProgress: ((ratio: number) => void)|undefined, done: () => void}}
 */
export function trackUploads(form) {
    const holders = [...form.querySelectorAll('[data-dropzone]')]
        .filter((zone) => zone.querySelector('[data-dropzone-input]').files.length > 0)
        .map((zone) => zone.querySelector('[data-dropzone-progress]'))
        .filter(Boolean);

    if (holders.length === 0) {
        return { onProgress: undefined, done: () => {} };
    }

    const update = (ratio) => {
        const percent = Math.round(ratio * 100);

        holders.forEach((holder) => {
            holder.hidden = false;
            holder.querySelector('progress').value = percent;
            holder.querySelector('[data-dropzone-progress-text]').textContent =
                percent >= 100 ? 'Memproses di server…' : `Mengunggah ${percent}%`;
        });
    };

    update(0);

    return { onProgress: update, done: () => holders.forEach((holder) => { holder.hidden = true; }) };
}

/**
 * Mengirim form lewat fetch dan mengelola tombol, error per field, serta pemulihan.
 *
 * @param {HTMLFormElement} form
 * @param {{url?: string, method?: string, onSuccess?: (payload: any) => void, onError?: (error: HttpError) => void}} [options]
 */
export async function submitForm(form, options = {}) {
    const button = [...form.elements].find((element) => element.type === 'submit');
    const original = button?.querySelector('[data-label]')?.textContent;

    clearFieldErrors(form);
    setLoading(button, true);
    const uploads = trackUploads(form);

    try {
        const payload = await request(options.url ?? form.action, {
            method: options.method ?? (form.method || 'POST').toUpperCase(),
            body: new FormData(form),
            form,
            onProgress: uploads.onProgress,
        });

        options.onSuccess?.(payload);
        toast(payload?.message ?? 'Berhasil disimpan.', 'success');
        form.dispatchEvent(new CustomEvent('app:submitted', { bubbles: true, detail: payload }));

        return payload;
    } catch (error) {
        if (error instanceof HttpError) {
            const unplaced = showFieldErrors(form, error.errors);
            options.onError?.(error);
            toast([error.message, ...unplaced.filter((message) => message !== error.message)].join(' '), 'error');
        }

        return null;
    } finally {
        uploads.done();
        setLoading(button, false);

        if (button && original !== undefined) {
            button.querySelector('[data-label]').textContent = original;
        }
    }
}

/**
 * @param {number|string|null|undefined} value
 * @returns {string}
 */
export function formatRupiah(value) {
    if (value === undefined) {
        return '—';
    }

    return rupiahFormatter.format(Number(value ?? 0)).replace(/\s/g, '');
}

/**
 * @param {number|string|null|undefined} value
 * @returns {string}
 */
export function formatNumber(value) {
    return numberFormatter.format(Number(value ?? 0));
}

/**
 * @param {string|null|undefined} value
 * @returns {string}
 */
export function formatDate(value) {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(date);
}

/**
 * @param {string|null|undefined} value
 * @returns {string}
 */
export function formatDateTime(value) {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

/**
 * @param {unknown} value
 * @returns {string}
 */
export function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

/**
 * Awalan folder aplikasi (kosong bila aplikasi di akar domain), sehingga alamat "/..." tetap benar di subfolder.
 *
 * @param {string} path
 * @returns {string}
 */
export function appUrl(path) {
    const base = document.querySelector('meta[name="app-base"]')?.content ?? '';
    const value = String(path);

    if (base === '' || !value.startsWith('/') || value.startsWith('//') || value === base || value.startsWith(`${base}/`)) {
        return value;
    }

    return base + value;
}
