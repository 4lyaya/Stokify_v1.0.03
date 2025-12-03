import ApexCharts from 'apexcharts';

// Chart Pergerakan Stok
if (document.getElementById('stokChart')) {
    const stokChart = new ApexCharts(document.getElementById('stokChart'), {
        series: [{
            name: 'Stok',
            data: window.stokData
        }],
        chart: {
            type: 'candlestick',
            height: 350,
            toolbar: { show: false }
        },
        title: { text: 'Pergerakan Stok Barang', align: 'left' },
        xaxis: { type: 'category', categories: window.stokCategories },
        yaxis: { tooltip: { enabled: true } },
        plotOptions: {
            candlestick: {
                colors: { upward: '#10B981', downward: '#EF4444' },
                wick: { useFillColor: true }
            }
        }
    });
    stokChart.render();
}

// Chart Barang Populer
if (document.getElementById('popularChart')) {
    const popularChart = new ApexCharts(document.getElementById('popularChart'), {
        series: [{ name: 'Jumlah Keluar', data: window.popularData }],
        chart: {
            type: 'bar',
            height: 350,
            toolbar: { show: false }
        },
        colors: ['#F59E0B'],
        plotOptions: {
            bar: { borderRadius: 4, horizontal: true }
        },
        dataLabels: { enabled: false },
        xaxis: { categories: window.popularCategories }
    });
    popularChart.render();
}