/**
 * assets/js/dashboard.js
 * ---------------------------------------------------------------------
 * Draws the two dashboard charts with Chart.js.
 * The numbers come from PHP: dashboard.php prints them into
 * window.DASHBOARD before this file is loaded.
 */

(function () {
    // Data prepared by dashboard.php (months, totals, category names...).
    const data = window.DASHBOARD;
    // Stop quietly if Chart.js or the data didn't load (e.g. no internet for the CDN).
    if (!data || typeof Chart === 'undefined') {
        return;
    }

    // One blue for both charts: each chart shows a single measure, so it needs one colour.
    const BLUE = '#257de0';
    const GRID = '#ececec';  // very light grid lines so the bars stand out
    const TEXT = '#55657a';  // axis label colour

    // Format a number as money for axis ticks and tooltips, e.g. ₹12,500.
    const money = (value) => data.currency + Number(value).toLocaleString('en-IN', { maximumFractionDigits: 0 });

    // Settings shared by both charts.
    Chart.defaults.font.family = '"IBM Plex Sans", system-ui, sans-serif';
    Chart.defaults.color = TEXT;

    // ---------- Chart 1: expenses per month (vertical bars) ----------
    const monthlyCanvas = document.getElementById('monthlyChart');
    if (monthlyCanvas) {
        new Chart(monthlyCanvas, {
            type: 'bar',
            data: {
                labels: data.months,                       // "Jul 2026", "Aug 2026", ...
                datasets: [{
                    label: 'Expenses',
                    data: data.monthTotal,                 // one total per month
                    backgroundColor: BLUE,
                    borderRadius: { topLeft: 4, topRight: 4 }, // rounded tops, flat on the axis
                    borderSkipped: 'bottom',
                    maxBarThickness: 36,                   // keep bars slim on wide screens
                }],
            },
            options: {
                maintainAspectRatio: false,                // fill the .chart-box height
                plugins: {
                    legend: { display: false },            // one series: the card title names it
                    tooltip: { callbacks: { label: (ctx) => money(ctx.parsed.y) } },
                },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, grid: { color: GRID }, border: { display: false },
                         ticks: { callback: (v) => money(v), maxTicksLimit: 6 } },
                },
            },
        });
    }

    // ---------- Chart 2: this month by category (horizontal bars) ----------
    // Horizontal bars make long category names easy to read and compare.
    const categoryCanvas = document.getElementById('categoryChart');
    if (categoryCanvas) {
        new Chart(categoryCanvas, {
            type: 'bar',
            data: {
                labels: data.catNames,
                datasets: [{
                    label: 'This month',
                    data: data.catTotals,
                    backgroundColor: BLUE,
                    borderRadius: { topRight: 4, bottomRight: 4 }, // rounded at the value end
                    borderSkipped: 'left',
                    maxBarThickness: 22,
                }],
            },
            options: {
                indexAxis: 'y',                            // "y" turns a bar chart sideways
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (ctx) => money(ctx.parsed.x) } },
                },
                scales: {
                    x: { beginAtZero: true, grid: { color: GRID }, border: { display: false },
                         ticks: { callback: (v) => money(v), maxTicksLimit: 5 } },
                    y: { grid: { display: false } },
                },
            },
        });
    }
})();
