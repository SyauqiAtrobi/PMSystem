const hasChartCanvas = document.querySelector('[data-chart]') !== null;

if (hasChartCanvas) {
    import('./charts.js')
        .then(({ initCharts }) => {
            initCharts();
        })
        .catch((error) => {
            console.error('Modul grafik gagal dimuat.', error);
        });
}
