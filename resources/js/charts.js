import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

Chart.register(
    BarController,
    BarElement,
    CategoryScale,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
);

const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const compactRupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    notation: 'compact',
    maximumFractionDigits: 1,
});

/**
 * Gradien vertikal untuk batang; kembali ke warna polos sebelum area grafik dihitung.
 *
 * @param {{ chart: Chart }} context
 * @param {string} color
 * @returns {string | CanvasGradient}
 */
function barGradient({ chart }, color) {
    const { ctx, chartArea } = chart;

    if (!chartArea) {
        return color;
    }

    const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);

    gradient.addColorStop(0, color);
    gradient.addColorStop(1, color + '66');

    return gradient;
}

/**
 * Membaca data grafik dari atribut kanvas.
 *
 * @param {HTMLCanvasElement} canvas
 * @returns {{ labels: string[], series: { label: string, data: number[], type?: string, color?: string }[] }}
 */
function readCanvasData(canvas) {
    const labels = JSON.parse(canvas.dataset.chartLabels ?? '[]');
    const series = JSON.parse(canvas.dataset.chartSeries ?? '[]');

    return { labels, series };
}

/**
 * Menggambar semua grafik pada satu halaman.
 *
 * @param {ParentNode} root
 * @returns {void}
 */
export function initCharts(root = document) {
    root.querySelectorAll('[data-chart]').forEach((canvas) => {
        const { labels, series } = readCanvasData(canvas);

        new Chart(canvas, {
            type: canvas.dataset.chartType ?? 'bar',
            data: {
                labels,
                datasets: series.map((item) => ({
                    label: item.label,
                    data: item.data,
                    type: item.type,
                    backgroundColor: (context) => barGradient(context, item.color),
                    borderColor: item.color,
                    borderRadius: 4,
                    maxBarThickness: 24,
                })),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    duration: 1100,
                    easing: 'easeOutQuart',
                    delay: (context) => (context.type === 'data' ? context.dataIndex * 90 + context.datasetIndex * 140 : 0),
                },
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false } },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: '#e6eaf3' },
                        ticks: {
                            maxTicksLimit: 6,
                            callback: (value) => compactRupiah.format(value),
                        },
                    },
                },
                plugins: {
                    legend: { display: series.length > 1 },
                    tooltip: {
                        callbacks: {
                            label: (context) => `${context.dataset.label}: ${rupiah.format(context.parsed.y)}`,
                        },
                    },
                },
            },
        });
    });
}
