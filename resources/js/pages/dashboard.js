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

export function initDashboard() {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-spotlight]').forEach(spotlight);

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
