import Chart from 'chart.js/auto';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('f16-balance-chart');
    if (!canvas) return;

    const pending = Number(canvas.dataset.pending || 0);
    const available = Number(canvas.dataset.available || 0);

    new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Available'],
            datasets: [{ data: [pending, available] }],
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: { callbacks: { label: (item) => `${item.label}: ৳${Number(item.raw).toFixed(2)}` } },
            },
        },
    });
});
