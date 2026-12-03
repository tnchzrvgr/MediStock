// Dashboard charts (Chart.js). The numbers come from DashboardController (DASH).
(function () {
    if (typeof DASH === "undefined") {
        return;
    }

    // find this file's folder, so the local Chart.js copy can be found
    var me = document.currentScript ? document.currentScript.src : "";
    var localChart = me ? me.replace("dashboard.js", "chart.umd.js") : "/js/chart.umd.js";
    var onlineChart = "https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js";

    function loadScript(src, done, failed) {
        var tag = document.createElement("script");
        tag.src = src;
        tag.onload = done;
        tag.onerror = failed;
        document.head.appendChild(tag);
    }

    function failMessage() {
        var boxes = document.querySelectorAll(".dash .chart-box");
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].innerHTML = '<p style="margin:90px 20px;text-align:center;color:#dc2626">Charts could not load. Connect to the internet or put chart.umd.js in public/js.</p>';
        }
    }

    // Chart.js already on the page? use it. If not: online copy, then the local copy.
    if (typeof Chart !== "undefined") {
        draw();
    } else {
        loadScript(onlineChart, draw, function () {
            loadScript(localChart, draw, failMessage);
        });
    }

    function draw() {

    var TEAL = "#0d9488";
    var TEAL_LIGHT = "#99e0d8";
    var GRAY = "#94a3b8";
    var GRID = "#e2e8f0";

    Chart.defaults.font.family = "Inter, sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = "#475569";

    function peso(n) {
        return "₱" + Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 });
    }
    // short axis numbers: 1.2k, 3.4M
    function short(n) {
        if (n >= 1000000) { return "₱" + (n / 1000000).toFixed(1) + "M"; }
        if (n >= 1000) { return "₱" + (n / 1000).toFixed(0) + "k"; }
        return "₱" + n;
    }
    function show(id, hasData) {
        var box = document.getElementById(id).parentNode;
        if (!hasData) {
            box.innerHTML = '<p style="margin:90px 0;text-align:center;color:#94a3b8">No data for this period</p>';
        }
        return hasData;
    }
    function sum(list) {
        var t = 0;
        for (var i = 0; i < list.length; i++) { t += list[i]; }
        return t;
    }

    var baseOptions = { responsive: true, maintainAspectRatio: false };

    // 1. sales trend: this period (solid) and the period before (dashed)
    if (show("trendChart", sum(DASH.trendNow) + sum(DASH.trendBefore) > 0)) {
        new Chart(document.getElementById("trendChart"), {
            type: "line",
            data: {
                labels: DASH.trendLabels,
                datasets: [
                    {
                        label: "This period",
                        data: DASH.trendNow,
                        borderColor: TEAL,
                        backgroundColor: "rgba(13,148,136,0.10)",
                        fill: true,
                        borderWidth: 2,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        tension: 0.25
                    },
                    {
                        label: "Days before",
                        data: DASH.trendBefore,
                        borderColor: GRAY,
                        borderDash: [5, 4],
                        borderWidth: 1.5,
                        pointRadius: 0,
                        pointHoverRadius: 3,
                        tension: 0.25
                    }
                ]
            },
            options: Object.assign({}, baseOptions, {
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { position: "bottom", labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ": " + peso(c.parsed.y); } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: short } }
                }
            })
        });
    }

    // 2. stock health donut
    var healthColors = {
        "In Stock": "#059669",
        "Low Stock": "#d97706",
        "Out of Stock": "#dc2626",
        "Expired": "#7f1d1d",
        "Expiring Soon": "#eab308",
        "Overstock": "#2563eb"
    };
    if (show("healthChart", sum(DASH.healthValues) > 0)) {
        var hc = [];
        for (var i = 0; i < DASH.healthLabels.length; i++) { hc.push(healthColors[DASH.healthLabels[i]] || GRAY); }
        new Chart(document.getElementById("healthChart"), {
            type: "doughnut",
            data: { labels: DASH.healthLabels, datasets: [{ data: DASH.healthValues, backgroundColor: hc, borderWidth: 2, borderColor: "#fff" }] },
            options: Object.assign({}, baseOptions, {
                cutout: "62%",
                plugins: {
                    legend: { position: "bottom", labels: { boxWidth: 10, usePointStyle: true } },
                    tooltip: { callbacks: { label: function (c) { return c.label + ": " + c.parsed + " medicines"; } } }
                }
            })
        });
    }

    // 3. top sellers (horizontal bars)
    if (show("topChart", DASH.topNames.length > 0)) {
        new Chart(document.getElementById("topChart"), {
            type: "bar",
            data: { labels: DASH.topNames, datasets: [{ data: DASH.topRevenue, backgroundColor: TEAL, borderRadius: 4, maxBarThickness: 18 }] },
            options: Object.assign({}, baseOptions, {
                indexAxis: "y",
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (c) { return peso(c.parsed.x) + " (" + DASH.topUnits[c.dataIndex] + " units sold)"; }
                        }
                    }
                },
                scales: {
                    x: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: short } },
                    y: { grid: { display: false } }
                }
            })
        });
    }

    // 4. revenue and profit by category
    if (show("categoryChart", DASH.categoryNames.length > 0)) {
        new Chart(document.getElementById("categoryChart"), {
            type: "bar",
            data: {
                labels: DASH.categoryNames,
                datasets: [
                    { label: "Sales", data: DASH.categoryRevenue, backgroundColor: TEAL_LIGHT, borderRadius: 4, maxBarThickness: 22 },
                    { label: "Profit", data: DASH.categoryProfit, backgroundColor: TEAL, borderRadius: 4, maxBarThickness: 22 }
                ]
            },
            options: Object.assign({}, baseOptions, {
                plugins: {
                    legend: { position: "bottom", labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ": " + peso(c.parsed.y); } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 30, minRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: short } }
                }
            })
        });
    }

    // 5. payment methods donut
    var payColors = { "Cash": "#059669", "GCash": "#2563eb", "Card": "#94a3b8", "HMO": "#d97706" };
    if (show("payChart", DASH.payNames.length > 0)) {
        var pc = [];
        for (var j = 0; j < DASH.payNames.length; j++) { pc.push(payColors[DASH.payNames[j]] || GRAY); }
        new Chart(document.getElementById("payChart"), {
            type: "doughnut",
            data: { labels: DASH.payNames, datasets: [{ data: DASH.payTotals, backgroundColor: pc, borderWidth: 2, borderColor: "#fff" }] },
            options: Object.assign({}, baseOptions, {
                cutout: "62%",
                plugins: {
                    legend: { position: "bottom", labels: { boxWidth: 10, usePointStyle: true } },
                    tooltip: {
                        callbacks: {
                            label: function (c) { return c.label + ": " + peso(c.parsed) + " (" + DASH.payOrders[c.dataIndex] + " orders)"; }
                        }
                    }
                }
            })
        });
    }
    }
})();
