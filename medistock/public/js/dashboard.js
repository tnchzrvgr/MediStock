// Dashboard: charts (Chart.js) and the period buttons (Today, 7, 30, 90 days).
// The buttons load new numbers in the background, so the page does not reload.
// DASH (chart numbers) and DASH_URL (where to ask for new numbers) come from dashboard.blade.php.
(function () {
    if (typeof DASH === "undefined") {
        return;
    }

    // ---------- load Chart.js (online copy first, then the local copy) ----------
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

    var chartsReady = false;
    var charts = {};

    function start() {
        chartsReady = true;
        createCharts();
        updateChartData();
    }

    if (typeof Chart !== "undefined") {
        start();
    } else {
        loadScript(onlineChart, start, function () {
            loadScript(localChart, start, failMessage);
        });
    }

    // ---------- small helpers ----------
    var TEAL = "#0d9488";
    var TEAL_LIGHT = "#99e0d8";
    var GRAY = "#94a3b8";
    var GRID = "#e2e8f0";

    var payColors = { "Cash": "#059669", "GCash": "#2563eb", "Card": "#94a3b8", "HMO": "#d97706" };

    function peso(n) {
        return "\u20B1" + Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 });
    }
    function short(n) {
        if (n >= 1000000) { return "\u20B1" + (n / 1000000).toFixed(1) + "M"; }
        if (n >= 1000) { return "\u20B1" + (n / 1000).toFixed(0) + "k"; }
        return "\u20B1" + n;
    }
    function sum(list) {
        var t = 0;
        for (var i = 0; i < list.length; i++) { t += (list[i] || 0); }
        return t;
    }
    function colorsFor(labels, map) {
        var out = [];
        for (var i = 0; i < labels.length; i++) { out.push(map[labels[i]] || GRAY); }
        return out;
    }

    // shows "No data" on top of a chart when it has nothing to draw (the chart itself is kept)
    function showEmpty(id, isEmpty) {
        var canvas = document.getElementById(id);
        var box = canvas.parentNode;
        var note = box.querySelector(".chart-empty");
        if (!note) {
            note = document.createElement("p");
            note.className = "chart-empty";
            note.textContent = "No data for this period";
            box.appendChild(note);
        }
        note.style.display = isEmpty ? "block" : "none";
        canvas.style.visibility = isEmpty ? "hidden" : "visible";
    }

    var baseOptions = { responsive: true, maintainAspectRatio: false };
    var legendBottom = { position: "bottom", labels: { boxWidth: 12, usePointStyle: true } };

    // ---------- the charts (made once, then only their numbers change) ----------
    function createCharts() {
        Chart.defaults.font.family = "Inter, sans-serif";
        Chart.defaults.font.size = 11;
        Chart.defaults.color = "#475569";

        charts.trend = new Chart(document.getElementById("trendChart"), {
            type: "line",
            data: {
                labels: [],
                datasets: [
                    {
                        label: "This period",
                        data: [],
                        borderColor: TEAL,
                        backgroundColor: "rgba(13,148,136,0.10)",
                        fill: true,
                        borderWidth: 2,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        tension: 0.25
                    },
                    {
                        label: "Before",
                        data: [],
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
                    legend: legendBottom,
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ": " + peso(c.parsed.y); } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: short } }
                }
            })
        });

        charts.top = new Chart(document.getElementById("topChart"), {
            type: "bar",
            data: { labels: [], datasets: [{ data: [], backgroundColor: TEAL, borderRadius: 4, maxBarThickness: 18 }] },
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

        charts.category = new Chart(document.getElementById("categoryChart"), {
            type: "bar",
            data: {
                labels: [],
                datasets: [
                    { label: "Sales", data: [], backgroundColor: TEAL_LIGHT, borderRadius: 4, maxBarThickness: 22 },
                    { label: "Profit", data: [], backgroundColor: TEAL, borderRadius: 4, maxBarThickness: 22 }
                ]
            },
            options: Object.assign({}, baseOptions, {
                plugins: {
                    legend: legendBottom,
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ": " + peso(c.parsed.y); } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 30, minRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: short } }
                }
            })
        });

        charts.pay = new Chart(document.getElementById("payChart"), {
            type: "doughnut",
            data: { labels: [], datasets: [{ data: [], backgroundColor: [], borderWidth: 2, borderColor: "#fff" }] },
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

    // put the numbers of DASH into the charts
    function updateChartData() {
        if (!chartsReady) {
            return;
        }

        charts.trend.data.labels = DASH.trendLabels;
        charts.trend.data.datasets[0].data = DASH.trendNow;
        charts.trend.data.datasets[0].label = DASH.trendNowLabel;
        charts.trend.data.datasets[1].data = DASH.trendBefore;
        charts.trend.data.datasets[1].label = DASH.trendBeforeLabel;
        charts.trend.update();
        showEmpty("trendChart", sum(DASH.trendNow) + sum(DASH.trendBefore) <= 0);

        charts.top.data.labels = DASH.topNames;
        charts.top.data.datasets[0].data = DASH.topRevenue;
        charts.top.update();
        showEmpty("topChart", DASH.topNames.length == 0);

        charts.category.data.labels = DASH.categoryNames;
        charts.category.data.datasets[0].data = DASH.categoryRevenue;
        charts.category.data.datasets[1].data = DASH.categoryProfit;
        charts.category.update();
        showEmpty("categoryChart", DASH.categoryNames.length == 0);

        charts.pay.data.labels = DASH.payNames;
        charts.pay.data.datasets[0].data = DASH.payTotals;
        charts.pay.data.datasets[0].backgroundColor = colorsFor(DASH.payNames, payColors);
        charts.pay.update();
        showEmpty("payChart", DASH.payNames.length == 0);
    }

    // ---------- the period buttons ----------
    var dash = document.getElementById("dash");
    var statusBox = document.getElementById("dashStatus");
    var buttons = document.querySelectorAll(".dash .filter-btn[data-days]");
    var lastRequest = 0;

    function setStatus(message, isError) {
        statusBox.textContent = message;
        statusBox.className = "dash-status" + (isError ? " dash-status-error" : "");
    }

    // new texts: every element with data-text="name" or data-pill="name"
    function applyTexts(payload) {
        var items = document.querySelectorAll("[data-text]");
        for (var i = 0; i < items.length; i++) {
            var key = items[i].getAttribute("data-text");
            if (payload.text[key] !== undefined) {
                items[i].textContent = payload.text[key];
            }
        }

        var pills = document.querySelectorAll("[data-pill]");
        for (var j = 0; j < pills.length; j++) {
            var name = pills[j].getAttribute("data-pill");
            if (payload.pills[name]) {
                pills[j].className = "pill " + payload.pills[name][0];
                pills[j].textContent = payload.pills[name][1];
            }
        }
    }

    // the "Most Profitable Medicines" table (7 columns)
    function applyProfitTable(rows) {
        var body = document.getElementById("profitBody");
        body.innerHTML = "";

        if (rows.length == 0) {
            var empty = document.createElement("tr");
            var cell = document.createElement("td");
            cell.colSpan = 7;
            cell.className = "empty-row";
            cell.textContent = "No sales in this period";
            empty.appendChild(cell);
            body.appendChild(empty);
            return;
        }

        // first column bold, "profit" column (6th) bold
        for (var i = 0; i < rows.length; i++) {
            var tr = document.createElement("tr");
            for (var c = 0; c < rows[i].length; c++) {
                var td = document.createElement("td");
                if (c == 0) {
                    td.className = "cell-strong";
                } else if (c == 5) {
                    td.className = "cell-bold";
                }
                td.textContent = rows[i][c];
                tr.appendChild(td);
            }
            body.appendChild(tr);
        }
    }

    function markActive(days) {
        for (var i = 0; i < buttons.length; i++) {
            if (buttons[i].getAttribute("data-days") == days) {
                buttons[i].classList.add("active");
            } else {
                buttons[i].classList.remove("active");
            }
        }
    }

    function loadDays(days) {
        lastRequest = lastRequest + 1;
        var thisRequest = lastRequest;

        markActive(days);
        dash.classList.add("is-loading");
        setStatus("Updating...", false);

        fetch(DASH_URL + "?days=" + days, {
            headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin"
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error("bad answer");
                }
                return response.json();
            })
            .then(function (payload) {
                if (thisRequest != lastRequest) {
                    return; // a newer click already replaced this one
                }
                DASH = payload.chart;
                applyTexts(payload);
                applyProfitTable(payload.profit_table);
                updateChartData();

                // keep the choice if the page is refreshed (still no reload now)
                if (window.history && history.replaceState) {
                    history.replaceState(null, "", location.pathname + "?days=" + days);
                }
                dash.classList.remove("is-loading");
                setStatus("", false);
            })
            .catch(function () {
                if (thisRequest != lastRequest) {
                    return;
                }
                dash.classList.remove("is-loading");
                setStatus("Could not update. Refresh the page (you may need to log in again).", true);
            });
    }

    for (var i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener("click", function (event) {
            event.preventDefault();
            if (this.classList.contains("active") && !dash.classList.contains("is-loading")) {
                return;
            }
            loadDays(parseInt(this.getAttribute("data-days"), 10));
        });
    }

    // ---------- "Stock of Medicines" table: filter by status and search by name ----------
    var stockTable = document.getElementById("stockTable");
    if (stockTable) {
        var chips = document.querySelectorAll("#stockChips .chip");
        var searchBox = document.getElementById("stockSearch");
        var stockRows = stockTable.querySelectorAll("tbody tr[data-status]");
        var noRow = stockTable.querySelector(".stock-empty");
        var totalCell = document.getElementById("stockTotal");
        var expiredCell = document.getElementById("expiredTotal");
        var expiredRow = document.getElementById("expiredRow");
        var chosenStatus = "all";

        // the money in stock of a row
        function rowCost(row) {
            var text = row.children[6].textContent.replace(/[^0-9.]/g, "");
            return parseFloat(text) || 0;
        }
        function pesoText(n) {
            return "\u20B1 " + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // "All medicines" does not show the expired ones (they have their own button)
        function filterStock() {
            var word = searchBox.value.toLowerCase().replace(/^\s+|\s+$/g, "");
            var shown = 0;
            var sellable = 0;
            var expired = 0;
            for (var i = 0; i < stockRows.length; i++) {
                var status = stockRows[i].getAttribute("data-status");
                var okStatus = (chosenStatus == "all") ? (status != "Expired") : (status == chosenStatus);
                var okName = (word == "" || stockRows[i].getAttribute("data-name").indexOf(word) !== -1);
                var show = okStatus && okName;
                stockRows[i].style.display = show ? "" : "none";
                if (show) {
                    shown++;
                    if (status == "Expired") {
                        expired += rowCost(stockRows[i]);
                    } else {
                        sellable += rowCost(stockRows[i]);
                    }
                }
            }
            noRow.style.display = shown == 0 ? "" : "none";
            totalCell.textContent = pesoText(sellable);
            if (expiredCell) {
                expiredCell.textContent = pesoText(expired);
                expiredRow.style.display = (chosenStatus == "Expired") ? "" : "none";
            }
        }
        // show the right rows when the page opens
        filterStock();

        for (var k = 0; k < chips.length; k++) {
            chips[k].addEventListener("click", function () {
                for (var j = 0; j < chips.length; j++) { chips[j].classList.remove("active"); }
                this.classList.add("active");
                chosenStatus = this.getAttribute("data-status");
                filterStock();
            });
        }
        searchBox.addEventListener("input", filterStock);
    }
})();
