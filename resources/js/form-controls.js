/**
 * Kontrol form tambahan: select yang bisa dicari, pilihan tombol (segmented), dan pencarian anggota.
 * Nilai tetap disimpan di elemen form biasa; kontrol ini hanya tampilannya.
 * Event kustom: "app:sync" (nilai diisi lewat kode) dan "app:reset" (form direset) membuat tampilan mengikuti.
 */

const mobile = window.matchMedia('(width < 768px)');

/* ------------------------------------------------------------ Searchable select */

function initSearchable(root) {
    const select = root.querySelector('select[data-searchable-source]');
    const trigger = root.querySelector('[data-ss-trigger]');

    if (!select || !trigger || root.dataset.ready) {
        return;
    }

    root.dataset.ready = '1';

    const text = trigger.querySelector('[data-ss-text]');
    const title = root.dataset.title ?? root.querySelector('label')?.textContent.replace('*', '').trim() ?? 'Pilih';
    const flag = trigger.querySelector('[data-ss-flag]');
    const flagUrl = (iso) => `https://flagcdn.com/w40/${iso}.png`;
    const placeholder = root.dataset.placeholder ?? 'Pilih…';

    // <section>, bukan <div>: aturan mobile ".modal > div" tidak boleh membatasi tinggi panel ini.
    const panel = document.createElement('section');
    panel.className = 'ss-panel';
    panel.hidden = true;
    panel.innerHTML = `
        <div class="ss-backdrop" data-ss-close></div>
        <div class="ss-sheet" role="dialog" aria-label="${title}">
            <div class="ss-head">
                <span class="ss-title"></span>
                <button type="button" class="btn btn-ghost btn-sm" data-ss-close aria-label="Tutup"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="input-icon ss-search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" class="input" placeholder="Cari…" autocomplete="off" aria-label="Cari ${title}">
            </div>
            <ul class="ss-list" role="listbox" aria-label="${title}"></ul>
        </div>`;
    panel.querySelector('.ss-title').textContent = title;

    // Panel harus berada di dalam dialog agar tampil di atasnya (lapisan teratas).
    (trigger.closest('dialog') ?? document.body).append(panel);
    // Bila kontrolnya dibuang (mis. baris item dihapus), panelnya harus ikut dibuang lewat removeSearchable().
    root.searchablePanel = panel;

    const sheet = panel.querySelector('.ss-sheet');
    const search = panel.querySelector('input');
    const list = panel.querySelector('.ss-list');
    let active = -1;

    const refresh = () => {
        const selected = select.selectedOptions[0];
        const empty = !selected || selected.value === '';

        // Opsi bisa membawa bendera (data-iso) dan teks singkat untuk tombol (data-short).
        text.textContent = selected?.dataset.short ?? (selected && selected.textContent.trim() !== '' ? selected.textContent.trim() : placeholder);

        if (flag) {
            flag.hidden = !selected?.dataset.iso;

            if (selected?.dataset.iso) {
                flag.src = flagUrl(selected.dataset.iso);
            }
        }

        trigger.toggleAttribute('data-empty', empty);
        trigger.disabled = select.disabled;
    };

    const visibleItems = () => [...list.querySelectorAll('[role="option"]:not([hidden])')];

    const highlight = (index) => {
        const items = visibleItems();

        items.forEach((item) => item.removeAttribute('data-active'));
        active = items.length === 0 ? -1 : Math.max(0, Math.min(index, items.length - 1));

        if (active >= 0) {
            items[active].setAttribute('data-active', 'true');
            items[active].scrollIntoView({ block: 'nearest' });
        }
    };

    const render = (query = '') => {
        const needle = query.trim().toLowerCase();
        list.replaceChildren();

        const matches = (option) => needle === '' || option.textContent.toLowerCase().includes(needle);

        // Opsi bisa dikelompokkan dengan <optgroup>; judul kelompok hanya tampil bila ada opsi yang cocok.
        [...select.children].forEach((child) => {
            const group = child.tagName === 'OPTGROUP' ? child : null;

            if (group && [...group.children].some(matches)) {
                const heading = document.createElement('li');
                heading.className = 'ss-group';
                heading.setAttribute('role', 'presentation');
                heading.textContent = group.label;
                list.append(heading);
            }

            (group ? [...group.children] : [child]).forEach((option) => {
                const item = document.createElement('li');
                const label = option.textContent.trim();
                const [main, ...rest] = label.split(' · ');

                item.setAttribute('role', 'option');
                item.dataset.value = option.value;
                item.setAttribute('aria-selected', String(option.value === select.value));
                item.hidden = !matches(option);
                item.className = 'ss-option';
                item.innerHTML = '<span class="ss-label"><span class="ss-main"></span><span class="ss-sub" hidden></span></span><i class="fa-solid fa-check" aria-hidden="true"></i>';

                if (option.dataset.iso) {
                    const image = new Image(20, 14);
                    image.className = 'flag';
                    image.alt = '';
                    image.loading = 'lazy';
                    image.src = flagUrl(option.dataset.iso);
                    image.addEventListener('error', () => image.remove());
                    item.prepend(image);
                }

                item.querySelector('.ss-main').textContent = label === '' ? placeholder : main;

                if (rest.length > 0) {
                    const sub = item.querySelector('.ss-sub');
                    sub.hidden = false;
                    sub.textContent = rest.join(' · ');
                }

                list.append(item);
            });
        });

        if (visibleItems().length === 0) {
            const none = document.createElement('li');
            none.className = 'ss-none';
            none.textContent = 'Tidak ada hasil.';
            list.append(none);
        }

        highlight(Math.max(0, visibleItems().findIndex((item) => item.getAttribute('aria-selected') === 'true')));
    };

    const position = () => {
        if (mobile.matches) {
            ['top', 'bottom', 'left', 'width', 'maxHeight'].forEach((side) => sheet.style.removeProperty(side.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)));
            return;
        }

        const rect = trigger.getBoundingClientRect();
        const below = window.innerHeight - rect.bottom - 12;
        const above = rect.top - 12;
        const up = below < 240 && above > below;
        const room = Math.min(340, up ? above : below);

        Object.assign(sheet.style, {
            left: `${Math.max(8, Math.min(rect.left, window.innerWidth - (root.hasAttribute('data-wide') ? 280 : rect.width) - 8))}px`,
            width: `${root.hasAttribute('data-wide') ? Math.min(Math.max(rect.width, 272), window.innerWidth - 16) : rect.width}px`,
            maxHeight: `${room}px`,
            top: up ? 'auto' : `${rect.bottom + 4}px`,
            bottom: up ? `${window.innerHeight - rect.top + 4}px` : 'auto',
        });
    };

    const close = (refocus = true) => {
        if (panel.hidden) {
            return;
        }

        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        document.removeEventListener('keydown', onKey, true);
        window.removeEventListener('resize', position);

        if (refocus) {
            trigger.focus();
        }
    };

    const choose = (value) => {
        if (select.value !== value) {
            select.value = value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        refresh();
        close();
    };

    function onKey(event) {
        if (event.key === 'Escape') {
            // Cegah dialog ikut tertutup.
            event.preventDefault();
            event.stopPropagation();
            close();
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            highlight(active + 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            highlight(active - 1);
        } else if (event.key === 'Enter' && panel.contains(event.target)) {
            event.preventDefault();
            const item = visibleItems()[active];

            if (item) {
                choose(item.dataset.value);
            }
        }
    }

    const open = () => {
        search.value = '';
        render();
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        position();
        document.addEventListener('keydown', onKey, true);
        window.addEventListener('resize', position);
        // Di ponsel daftar ditampilkan dulu; keyboard baru muncul bila pengguna mengetuk kolom cari.
        if (!mobile.matches) {
            window.requestAnimationFrame(() => search.focus());
        }
    };

    trigger.addEventListener('click', open);
    trigger.addEventListener('keydown', (event) => {
        if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            open();
        }
    });

    panel.querySelectorAll('[data-ss-close]').forEach((node) => node.addEventListener('click', () => close()));
    search.addEventListener('input', (event) => {
        event.stopPropagation();
        render(search.value);
    });
    list.addEventListener('click', (event) => {
        const item = event.target.closest('[role="option"]');

        if (item) {
            choose(item.dataset.value);
        }
    });

    ['app:sync', 'app:reset'].forEach((name) => select.addEventListener(name, refresh));
    refresh();
}

/* ------------------------------------------------------------ Segmented */

function initSegmented(root) {
    const input = root.querySelector('input[data-segmented-input]');

    if (!input || root.dataset.ready) {
        return;
    }

    root.dataset.ready = '1';

    const sync = () => {
        root.querySelectorAll('[data-seg-value]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.segValue === input.value));
        });
    };

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-seg-value]');

        if (!button || button.dataset.segValue === input.value) {
            return;
        }

        input.value = button.dataset.segValue;
        sync();
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    input.addEventListener('app:sync', sync);
    input.addEventListener('app:reset', () => {
        input.value = root.dataset.default ?? '';
        sync();
    });
    sync();
}

/* ------------------------------------------------------------ Member search */

function initMemberSearch(field) {
    const section = field.closest('fieldset');
    const chips = () => [...section.querySelectorAll('.chip-check')];
    const empty = section.querySelector('[data-member-empty]');

    if (field.dataset.ready) {
        return;
    }

    field.dataset.ready = '1';

    const filter = () => {
        const needle = field.value.trim().toLowerCase();
        let shown = 0;

        chips().forEach((chip) => {
            const match = needle === '' || chip.textContent.toLowerCase().includes(needle);
            chip.hidden = !match;
            shown += match ? 1 : 0;
        });

        if (empty) {
            empty.hidden = shown !== 0;
        }
    };

    // Mengetik pencarian bukan perubahan form: jangan tandai form kotor.
    field.addEventListener('input', (event) => {
        event.stopPropagation();
        filter();
    });
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
    field.addEventListener('app:reset', () => {
        field.value = '';
        filter();
    });
}

/**
 * Membuang panel milik select yang bisa dicari di dalam elemen yang akan dihapus.
 *
 * @param {HTMLElement} scope
 */
export function removeSearchable(scope) {
    scope.querySelectorAll('[data-searchable]').forEach((root) => root.searchablePanel?.remove());
}

export function initFormControls(scope = document) {
    scope.querySelectorAll('[data-searchable]').forEach(initSearchable);
    scope.querySelectorAll('[data-segmented]').forEach(initSegmented);
    scope.querySelectorAll('[data-member-search]').forEach(initMemberSearch);
}

document.addEventListener('DOMContentLoaded', () => initFormControls());
