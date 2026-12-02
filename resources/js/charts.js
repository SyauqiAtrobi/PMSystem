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

/**
 * Membaca data grafik dari atribut kanvas.
 *
 * @param {HTMLCanvasElement} canvas
 * @returns {{ labels: string[], series: { label: string, data: number[], type?: string }[] }}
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
                    borderWidth: 2,
                    tension: 0.3,
                })),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => rupiah.format(value),
                        },
                    },
                },
                plugins: {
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
