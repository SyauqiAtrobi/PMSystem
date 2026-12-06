/**
 * Keyboard layar di ponsel: lacak area yang benar-benar terlihat (visualViewport) agar panel, dialog, dan halaman
 * mengikutinya, dan bawa kolom yang sedang diisi ke area yang tidak tertutup keyboard.
 *
 * CSS variabel: --vvh (tinggi area terlihat), --kb (tinggi keyboard dari tepi bawah).
 * Atribut html[data-keyboard="open"] dipasang selama keyboard tampil.
 */

const root = document.documentElement;
const viewport = window.visualViewport;
const mobile = window.matchMedia('(width < 768px)');
const TEXT_FIELD = 'input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]):not([type="file"]), textarea';
const SKIP = '.dt-toolbar, .ss-panel, .dt-filter-panel';

let baseline = 0;
let frame = 0;
let reveal = 0;

const activeField = () => {
    const element = document.activeElement;

    return element instanceof HTMLElement && element.matches(TEXT_FIELD) && !element.closest(SKIP) ? element : null;
};

function update() {
    frame = 0;

    const height = viewport ? viewport.height : window.innerHeight;
    const offset = viewport ? viewport.offsetTop : 0;
    const inset = Math.max(0, Math.round(window.innerHeight - height - offset));

    // Tinggi dasar = tinggi terbesar yang pernah terlihat tanpa keyboard (termasuk saat layout ikut menyusut).
    if (!document.activeElement?.matches?.(TEXT_FIELD)) {
        baseline = Math.max(height, window.innerHeight);
    }

    baseline = Math.max(baseline, height);

    root.style.setProperty('--vvh', `${Math.round(height)}px`);
    root.style.setProperty('--kb', `${inset}px`);

    const open = mobile.matches && baseline - height > 120;

    if (open) {
        root.setAttribute('data-keyboard', 'open');
    } else {
        root.removeAttribute('data-keyboard');
    }

    return open;
}

const schedule = () => {
    if (!frame) {
        frame = window.requestAnimationFrame(update);
    }
};

// Setelah area terlihat berubah (keyboard bergerak), pastikan kolom aktif tidak tertutup.
const revealActive = () => {
    window.clearTimeout(reveal);
    reveal = window.setTimeout(() => {
        const field = activeField();

        if (field && mobile.matches) {
            field.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
        }
    }, 120);
};

if (viewport) {
    viewport.addEventListener('resize', () => {
        schedule();
        revealActive();
    });
    viewport.addEventListener('scroll', schedule);
}

window.addEventListener('resize', schedule);
window.addEventListener('orientationchange', () => {
    baseline = 0;
    schedule();
});
document.addEventListener('focusin', (event) => {
    if (event.target instanceof HTMLElement && event.target.matches(TEXT_FIELD)) {
        revealActive();
    }
});
document.addEventListener('focusout', () => window.setTimeout(schedule, 50));

update();
