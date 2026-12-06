/**
 * Toolbar tabel untuk layar ponsel: panel filter dari bawah dan tombol aksi utama yang melayang dan bisa digeser.
 * Di desktop markup tetap berupa toolbar biasa (lihat CSS .dt-*).
 */

const mobile = window.matchMedia('(width < 768px)');
const FAB_KEY = 'pms.fab.position';
const FAB_SIZE = 36;
const EDGE = 8;

const clamp = (value, min, max) => Math.min(Math.max(value, min), Math.max(min, max));

const valueOf = (control) => (control.type === 'checkbox' ? (control.checked ? control.value : '') : control.value);

const defaultOf = (control) => control.dataset.defaultValue ?? '';

const setControl = (control, value) => {
    if (control.type === 'checkbox') {
        control.checked = value !== '' && value === control.value;
    } else {
        control.value = value;
    }
};

/* ------------------------------------------------------------ Filter sheet */

function initFilterSheet(root) {
    const panel = root.querySelector('[data-filter-panel]');

    if (!panel || panel.dataset.ready) {
        return;
    }

    panel.dataset.ready = '1';

    const toggle = root.querySelector('[data-filter-toggle]');
    const badge = root.querySelector('[data-filter-badge]');
    const fields = panel.querySelector('[data-filter-fields]');
    const controls = () => [...fields.querySelectorAll('[data-filter]')];

    controls().forEach((control) => {
        if (control.tagName === 'SELECT') {
            const index = Math.max(0, [...control.options].findIndex((option) => option.defaultSelected));
            control.dataset.defaultValue = control.options[index]?.value ?? '';
        } else {
            control.dataset.defaultValue = '';
        }

        if (control.type === 'checkbox') {
            return;
        }

        const name = (control.getAttribute('aria-label') ?? 'Filter').replace(/^Filter\s+/i, '') || 'Filter';
        const wrap = document.createElement('div');
        const head = document.createElement('div');
        const title = document.createElement('span');

        wrap.className = 'dt-field';
        head.className = 'dt-field-head';
        title.textContent = name.charAt(0).toUpperCase() + name.slice(1);

        head.append(title);
        control.replaceWith(wrap);
        wrap.append(head, control);
    });

    let snapshot = new Map();
    let applying = false;

    const updateBadge = () => {
        if (!badge) {
            return;
        }

        const active = controls().filter((control) => valueOf(control) !== defaultOf(control)).length;
        badge.textContent = String(active);
        badge.hidden = active === 0;
    };

    // Toolbar bersifat sticky (membentuk konteks susun), jadi panel dipindah ke body selama terbuka.
    let home = null;
    let dockTimer = null;

    const lift = () => {
        window.clearTimeout(dockTimer);

        if (mobile.matches && !home) {
            home = document.createComment('dt-filter-panel');
            panel.before(home);
            document.body.append(panel);
            void panel.offsetHeight;
        }
    };

    const drop = () => {
        if (!home) {
            return;
        }

        dockTimer = window.setTimeout(() => {
            home?.replaceWith(panel);
            home = null;
        }, 380);
    };

    const finish = () => {
        panel.dataset.open = 'false';
        drop();
        toggle?.setAttribute('aria-expanded', 'false');
        document.documentElement.classList.remove('sheet-lock');
        updateBadge();
        toggle?.focus();
    };

    const open = () => {
        snapshot = new Map(controls().map((control) => [control, valueOf(control)]));
        lift();
        panel.dataset.open = 'true';
        toggle?.setAttribute('aria-expanded', 'true');
        document.documentElement.classList.add('sheet-lock');
        window.setTimeout(() => panel.querySelector('select, input, button[data-filter-apply]')?.focus(), 60);
    };

    const cancel = () => {
        controls().forEach((control) => {
            if (snapshot.has(control)) {
                setControl(control, snapshot.get(control));
            }
        });
        finish();
    };

    const apply = () => {
        applying = true;
        controls().forEach((control) => {
            if (valueOf(control) !== snapshot.get(control)) {
                control.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        applying = false;
        finish();
    };

    // Di ponsel, perubahan baru dikirim ke tabel setelah "Terapkan".
    panel.addEventListener(
        'change',
        (event) => {
            if (mobile.matches && !applying) {
                event.stopPropagation();
            }
        },
        true,
    );

    toggle?.addEventListener('click', open);
    panel.querySelector('[data-filter-reset]')?.addEventListener('click', () => {
        controls().forEach((control) => setControl(control, defaultOf(control)));
    });
    panel.addEventListener('sheet:dismiss', cancel);
    panel.querySelector('[data-filter-apply]')?.addEventListener('click', apply);
    panel.querySelectorAll('[data-filter-cancel]').forEach((button) => button.addEventListener('click', cancel));
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panel.dataset.open === 'true') {
            event.stopPropagation();
            cancel();
        }
    });

    root.addEventListener('datatable:load', updateBadge);
    updateBadge();
}

/* ------------------------------------------------------------ Floating action */

const floatingButtons = new Set();

const readPosition = () => {
    try {
        return JSON.parse(window.localStorage.getItem(FAB_KEY) ?? 'null');
    } catch {
        return null;
    }
};

const savePosition = (position) => {
    try {
        window.localStorage.setItem(FAB_KEY, JSON.stringify(position));
    } catch {
        // Penyimpanan tidak tersedia: posisi hanya berlaku selama halaman terbuka.
    }
};

/**
 * Batas gerak tombol: di bawah topbar dan di atas bar navigasi bawah, agar tidak tertutup keduanya.
 */
function limits() {
    const topbar = document.querySelector('.topbar');
    const bar = document.querySelector('.bottom-bar');
    const barShown = bar && window.getComputedStyle(bar).display !== 'none';

    return {
        top: (topbar ? topbar.getBoundingClientRect().bottom : 0) + EDGE,
        bottom: (barShown ? window.innerHeight - bar.getBoundingClientRect().top : 0) + EDGE,
    };
}

const clearInline = (button) => {
    ['left', 'top', 'right', 'bottom'].forEach((side) => button.style.removeProperty(side));
};

function placeFab(button) {
    const position = readPosition();

    if (!mobile.matches || !position) {
        clearInline(button);
        return;
    }

    const width = button.offsetWidth || FAB_SIZE;
    const height = button.offsetHeight || FAB_SIZE;
    const limit = limits();

    Object.assign(button.style, {
        left: 'auto',
        top: 'auto',
        right: `${clamp(position.right, EDGE, window.innerWidth - width - EDGE)}px`,
        bottom: `${clamp(position.bottom, limit.bottom, window.innerHeight - height - limit.top)}px`,
    });
}

function initFab(button) {
    if (button.dataset.floatAction) {
        return;
    }

    button.dataset.floatAction = '1';
    button.classList.add('float-action');

    [...button.childNodes]
        .filter((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '')
        .forEach((node) => {
            const label = document.createElement('span');
            label.className = 'float-action-label';
            label.textContent = node.textContent.trim();
            node.replaceWith(label);
        });

    floatingButtons.add(button);
    placeFab(button);

    let start = null;
    let moved = false;

    button.addEventListener('pointerdown', (event) => {
        if (!mobile.matches || event.button > 0) {
            return;
        }

        start = { x: event.clientX, y: event.clientY, id: event.pointerId };
        moved = false;

        try {
            // Tangkap pointer sejak awal agar geseran cepat tetap diterima tombol.
            button.setPointerCapture(event.pointerId);
        } catch {
            // Pointer sintetis tidak bisa ditangkap; geseran tetap berjalan.
        }
    });

    button.addEventListener('pointermove', (event) => {
        if (!start || event.pointerId !== start.id) {
            return;
        }

        if (!moved) {
            if (Math.hypot(event.clientX - start.x, event.clientY - start.y) < 8) {
                return;
            }

            moved = true;
            button.dataset.dragging = 'true';
            document.documentElement.classList.add('is-dragging');
        }

        const width = button.offsetWidth;
        const height = button.offsetHeight;
        const limit = limits();

        Object.assign(button.style, {
            left: `${clamp(event.clientX - width / 2, EDGE, window.innerWidth - width - EDGE)}px`,
            top: `${clamp(event.clientY - height / 2, limit.top, window.innerHeight - height - limit.bottom)}px`,
            right: 'auto',
            bottom: 'auto',
        });
    });

    const release = (event) => {
        if (!start || event.pointerId !== start.id) {
            return;
        }

        start = null;

        if (!moved) {
            return;
        }

        const rect = button.getBoundingClientRect();
        const centerX = rect.left + rect.width / 2;
        const centerY = rect.top + rect.height / 2;
        const limit = limits();
        const position = {
            right: clamp(window.innerWidth - (centerX + FAB_SIZE / 2), EDGE, window.innerWidth - FAB_SIZE - EDGE),
            bottom: clamp(window.innerHeight - (centerY + FAB_SIZE / 2), limit.bottom, window.innerHeight - FAB_SIZE - limit.top),
        };

        delete button.dataset.dragging;
        document.documentElement.classList.remove('is-dragging');
        savePosition(position);
        placeFab(button);

        // Geseran tidak boleh dihitung sebagai klik.
        const swallow = (clickEvent) => {
            clickEvent.preventDefault();
            clickEvent.stopImmediatePropagation();
        };

        button.addEventListener('click', swallow, { capture: true, once: true });
        window.setTimeout(() => button.removeEventListener('click', swallow, true), 0);
    };

    // Cegah halaman ikut bergulir selama tombol digeser (iOS mengabaikan touch-action pada sebagian kasus).
    button.addEventListener(
        'touchmove',
        (event) => {
            if (start) {
                event.preventDefault();
            }
        },
        { passive: false },
    );

    button.addEventListener('pointerup', release);
    button.addEventListener('pointercancel', release);
}

/* ------------------------------------------------------------ Sheet drag */

const SHEET_HEADERS = '.dt-sheet-head, dialog.modal > div > header';

/**
 * Panel (filter dan dialog) dapat digeser vertikal lewat headernya; geser ke bawah cukup jauh untuk menutup.
 */
function initSheetDrag() {
    document.addEventListener('pointerdown', (event) => {
        const header = event.target.closest?.(SHEET_HEADERS);

        if (!header || !mobile.matches || event.button > 0 || event.target.closest('button, a, input, select, textarea')) {
            return;
        }

        const sheet = header.closest('.dt-sheet, dialog.modal');
        const start = { y: event.clientY, time: performance.now(), id: event.pointerId };
        let offset = 0;

        try {
            header.setPointerCapture(event.pointerId);
        } catch {
            // Pointer sintetis: lanjut tanpa penangkapan.
        }

        sheet.style.transition = 'none';
        sheet.dataset.sheetDragging = 'true';

        const move = (moveEvent) => {
            if (moveEvent.pointerId !== start.id) {
                return;
            }

            offset = Math.max(-16, moveEvent.clientY - start.y);
            sheet.style.transform = `translateY(${offset}px)`;
        };

        const end = (endEvent) => {
            if (endEvent.pointerId !== start.id) {
                return;
            }

            header.removeEventListener('pointermove', move);
            header.removeEventListener('pointerup', end);
            header.removeEventListener('pointercancel', end);
            delete sheet.dataset.sheetDragging;

            const speed = offset / Math.max(1, performance.now() - start.time);
            const dismiss = offset > Math.min(120, sheet.offsetHeight * 0.3) || (speed > 1 && offset > 60);

            sheet.style.transition = '';

            if (!dismiss) {
                sheet.style.transition = 'transform 220ms var(--ease-out)';
                sheet.style.transform = '';
                window.setTimeout(() => (sheet.style.transition = ''), 240);
                return;
            }

            if (sheet.matches('.dt-sheet')) {
                sheet.style.transform = '';
                sheet.closest('[data-filter-panel]').dispatchEvent(new CustomEvent('sheet:dismiss'));
                return;
            }

            // Dialog: lewat tombol tutup agar penjaga perubahan form tetap berlaku.
            sheet.style.transition = 'transform 200ms var(--ease-standard)';
            sheet.style.transform = 'translateY(100%)';
            window.setTimeout(() => {
                sheet.style.transition = '';
                sheet.style.transform = '';
                sheet.querySelector('[data-modal-close]')?.click();
            }, 190);
        };

        header.addEventListener('pointermove', move);
        header.addEventListener('pointerup', end);
        header.addEventListener('pointercancel', end);
    });
}

/* ------------------------------------------------------------ Entry */

export function initMobileToolbars(scope = document) {
    const roots = [...(scope.matches?.('[data-datatable]') ? [scope] : []), ...scope.querySelectorAll('[data-datatable]')];

    roots.forEach((root) => {
        initFilterSheet(root);
        root.querySelectorAll('[data-dt-actions] .btn-primary').forEach(initFab);
    });
}

const refreshFabs = () => floatingButtons.forEach((button) => (button.isConnected ? placeFab(button) : floatingButtons.delete(button)));

window.addEventListener('resize', refreshFabs);
mobile.addEventListener('change', refreshFabs);
initSheetDrag();
document.addEventListener('DOMContentLoaded', () => initMobileToolbars());
