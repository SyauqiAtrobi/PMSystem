/**
 * Filter chip: tiap grup menyimpan nilainya di input tersembunyi [data-filter] dan memicu "change"
 * agar DataTable memuat ulang. Pada grup data-chip-toggle, menekan chip aktif mengosongkan filter.
 */
export function initFilterChips(scope = document) {
    scope.querySelectorAll('[data-chip-group]').forEach((group) => {
        if (group.dataset.ready) {
            return;
        }

        group.dataset.ready = '1';

        const input = group.querySelector('input[data-filter]');
        const toggle = group.hasAttribute('data-chip-toggle');

        const sync = () => {
            group.querySelectorAll('[data-chip-value]').forEach((chip) => {
                chip.setAttribute('aria-pressed', String(chip.dataset.chipValue === input.value));
            });
        };

        // Chip terpilih yang tersembunyi di area geser dibawa ke dalam tampilan grupnya.
        const reveal = () => {
            const chip = group.querySelector('[aria-pressed="true"]');

            if (chip && (chip.offsetLeft < group.scrollLeft || chip.offsetLeft + chip.offsetWidth > group.scrollLeft + group.clientWidth)) {
                group.scrollTo({ left: Math.max(0, chip.offsetLeft - 8), behavior: 'smooth' });
            }
        };

        group.addEventListener('click', (event) => {
            const chip = event.target.closest('[data-chip-value]');

            if (!chip) {
                return;
            }

            const value = chip.dataset.chipValue;
            const next = toggle && input.value === value ? '' : value;

            if (next === input.value) {
                return;
            }

            input.value = next;
            sync();
            reveal();
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        // Nilai awal dipulihkan DataTable dari URL; chip mengikuti setelah pemuatan dimulai.
        group.closest('[data-datatable]')?.addEventListener('datatable:load', () => {
            sync();
            reveal();
        });
        sync();
    });
}

document.addEventListener('DOMContentLoaded', () => initFilterChips());

/**
 * Mengisi angka kecil pada chip dari payload server, mis. { status: { berjalan: 3 }, archived: { '': 5, '1': 1 } }.
 *
 * @param {HTMLElement|null} root
 * @param {Record<string, Record<string, number>>|undefined} counts
 */
export function setChipCounts(root, counts) {
    if (!root || !counts) {
        return;
    }

    root.querySelectorAll('[data-chip-group]').forEach((group) => {
        const name = group.querySelector('input[data-filter]')?.dataset.filter;
        const values = counts[name];

        if (!values) {
            return;
        }

        group.querySelectorAll('[data-chip-value]').forEach((chip) => {
            const badge = chip.querySelector('[data-chip-count]');

            if (badge) {
                badge.textContent = String(values[chip.dataset.chipValue] ?? 0);
            }
        });
    });
}
