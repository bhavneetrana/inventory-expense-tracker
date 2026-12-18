/**
 * assets/js/reports.js
 * ---------------------------------------------------------------------
 * Draws the "Stock flow by month" chart on reports.php: two bars per
 * month, units in and units out. Data comes from window.REPORT (set by PHP).
 */

(function () {
    const data = window.REPORT;
    const canvas = document.getElementById('flowChart');
    // Nothing to draw (no movements, or Chart.js failed to load).
    if (!data || !canvas || typeof Chart === 'undefined') {
        return;
    }

    // Two series = two colours from a colour-blind-safe pair (blue, orange),
    // always in this order, plus a legend so colour is never the only clue.
    const SERIES_IN = '#257de0';
    const SERIES_OUT = '#f47230';

    Chart.defaults.font.family = '"IBM Plex Sans", system-ui, sans-serif';
    Chart.defaults.color = '#55657a';

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.flow.map((m) => m.label),           // month names on the x axis
            datasets: [
                { label: 'Units in',  data: data.flow.map((m) => m.in),  backgroundColor: SERIES_IN },
                { label: 'Units out', data: data.flow.map((m) => m.out), backgroundColor: SERIES_OUT },
            ].map((d) => Object.assign(d, {
                borderRadius: { topLeft: 4, topRight: 4 },   // rounded tops, flat on the axis
                borderSkipped: 'bottom',
                maxBarThickness: 28,
                borderColor: '#ffffff',                       // thin white gap between neighbouring bars
                borderWidth: { left: 1, right: 1 },
            })),
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false }, // hovering a month shows both values
            plugins: { legend: { position: 'top', align: 'end', labels: { boxWidth: 12 } } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, grid: { color: '#ececec' }, border: { display: false },
                     ticks: { precision: 0, maxTicksLimit: 6 } },
            },
        },
    });
})();
