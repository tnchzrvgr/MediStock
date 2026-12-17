@extends('layouts.app')

@section('content')
<style>
    .pr { display: flex; flex-direction: column; gap: 20px; }
    .pr .pr-toolbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .pr .pr-actions { margin-left: auto; display: flex; gap: 10px; }
    .pr .kpi-row { grid-template-columns: repeat(4, 1fr); }
    .pr .kpi-value { font-size: 22px; }
    .pr .chart-card { height: auto; }
    .pr .chart-box { flex: none; height: 230px; }
    .pr .insight { margin: 0; padding-top: 12px; border-top: 1px solid #e2e8f0; font-size: 12px; line-height: 1.5; color: #475569; }
    .pr .auto-table { table-layout: auto; }
    .pr .auto-table th, .pr .auto-table td { padding-right: 12px; vertical-align: middle; }
    .pr .table-card .card-head { margin-bottom: 14px; }
    .pr .num { text-align: right; }
    .pr .tag-ok { color: #059669; font-weight: 600; }
    .pr .tag-off { color: #94a3b8; font-weight: 600; }
    .pr .scroll { max-height: 420px; overflow: auto; }
    .pr .scroll thead th { position: sticky; top: 0; background: #fff; z-index: 1; }
    .pr tfoot td { border-top: 2px solid #e2e8f0; font-weight: 700; }
    @media (max-width: 1000px) { .pr .kpi-row { grid-template-columns: repeat(2, 1fr); } .pr .charts-row { grid-template-columns: 1fr; } }
    @media (max-width: 500px) { .pr .kpi-row { grid-template-columns: 1fr; } }
    @media print { .pr .pr-toolbar { display: none; } .pr .scroll { max-height: none; overflow: visible; } }
</style>

<div class="pr">

    <div class="toolbar pr-toolbar">
        <div class="filter-group">
            <a href="{{ route('reports.purchases') }}?days=30" class="filter-btn {{ $days == 30 ? 'active' : '' }}">Last 30 days</a>
            <a href="{{ route('reports.purchases') }}?days=90" class="filter-btn {{ $days == 90 ? 'active' : '' }}">Last 90 days</a>
            <a href="{{ route('reports.purchases') }}?days=365" class="filter-btn {{ $days == 365 ? 'active' : '' }}">Last 12 months</a>
            <a href="{{ route('reports.purchases') }}?days=0" class="filter-btn {{ $days == 0 ? 'active' : '' }}">All time</a>
        </div>
        <div class="pr-actions">
            <a href="{{ route('reports.purchases') }}?days={{ $days }}&format=csv" class="btn">Download CSV</a>
            <a href="#" class="btn" onclick="window.print(); return false;">Print</a>
        </div>
    </div>

    <p class="card-note">Report for {{ $period_text }} · printed {{ date('M d, Y') }}</p>

    <!-- cards -->
    <div class="kpi-row">
        <div class="card kpi-card">
            <span class="kpi-label">Total Purchases</span>
            <span class="kpi-value">₱ {{ number_format($kpi['total_spent'], 2) }}</span>
            <span class="pill {{ $spent_pill_class }}">{{ $spent_pill_text }}</span>
        </div>
        <div class="card kpi-card">
            <span class="kpi-label">Deliveries Received</span>
            <span class="kpi-value">{{ number_format($kpi['deliveries']) }}</span>
            <span class="pill pill-blue">{{ number_format($kpi['units']) }} units in total</span>
        </div>
        <div class="card kpi-card">
            <span class="kpi-label">Suppliers Used</span>
            <span class="kpi-value">{{ number_format($kpi['suppliers_used']) }}</span>
            <span class="pill pill-blue">of {{ count($suppliers) }} suppliers</span>
        </div>
        <div class="card kpi-card">
            <span class="kpi-label">Medicines Bought</span>
            <span class="kpi-value">{{ number_format($kpi['medicines_bought']) }}</span>
            <span class="pill pill-blue">different medicines</span>
        </div>
    </div>

    <!-- charts -->
    <div class="charts-row">
        <div class="card chart-card">
            <div class="card-head">
                <h3 class="card-title">Purchases by Supplier</h3>
                <span class="card-note">{{ ucfirst($period_text) }}</span>
            </div>
            <div class="chart-box"><canvas id="supplierChart"></canvas></div>
            <p class="insight">{{ $insights['suppliers'] }}</p>
        </div>

        <div class="card chart-card">
            <div class="card-head">
                <h3 class="card-title">Purchases per Month</h3>
                <span class="card-note">Last 6 months</span>
            </div>
            <div class="chart-box"><canvas id="monthChart"></canvas></div>
            <p class="insight">{{ $insights['monthly'] != '' ? $insights['monthly'] : 'No purchases in the last 6 months.' }}</p>
        </div>
    </div>

    <!-- one row per supplier -->
    <div class="card table-card">
        <div class="card-head">
            <h3 class="card-title">Purchases by Supplier</h3>
            <span class="card-note">{{ ucfirst($period_text) }}</span>
        </div>
        <div class="table-wrap">
            <table class="data-table auto-table">
                <thead>
                    <tr>
                        <th>SUPPLIER</th>
                        <th>STATUS</th>
                        <th class="num">DELIVERIES</th>
                        <th class="num">UNITS</th>
                        <th class="num">TOTAL SPENT</th>
                        <th class="num">SHARE</th>
                        <th>LAST DELIVERY</th>
                        <th>LEAD TIME</th>
                        <th>PAYMENT TERMS</th>
                    </tr>
                </thead>
                <tbody>
                    @if (count($suppliers) == 0)
                        <tr><td colspan="9" class="empty-row">No suppliers yet</td></tr>
                    @endif
                    @foreach ($suppliers as $row)
                        <tr>
                            <td class="cell-strong">{{ $row['supplier_name'] }}<br><span class="card-note">{{ $row['contact_person'] }}</span></td>
                            <td class="{{ $row['status'] == 'Active' ? 'tag-ok' : 'tag-off' }}">{{ $row['status'] }}</td>
                            <td class="num">{{ number_format($row['deliveries']) }}</td>
                            <td class="num">{{ number_format($row['units']) }}</td>
                            <td class="num cell-bold">₱ {{ number_format($row['spent'], 2) }}</td>
                            <td class="num">{{ $spent_total > 0 ? number_format(($row['spent'] / $spent_total) * 100, 1) . '%' : '—' }}</td>
                            <td>{{ $row['last_delivery'] ? date('M d, Y', strtotime($row['last_delivery'])) : '—' }}</td>
                            <td>{{ $row['lead_time_days'] !== null ? $row['lead_time_days'] . ' days' : '—' }}</td>
                            <td>{{ $row['payment_terms'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">Total</td>
                        <td class="num">{{ number_format($kpi['deliveries']) }}</td>
                        <td class="num">{{ number_format($kpi['units']) }}</td>
                        <td class="num">₱ {{ number_format($spent_total, 2) }}</td>
                        <td class="num">{{ $spent_total > 0 ? '100%' : '—' }}</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if ($insights['unused'] != '')
            <p class="insight" style="margin-top:12px">{{ $insights['unused'] }}</p>
        @endif
    </div>

    <!-- every delivery -->
    <div class="card table-card">
        <div class="card-head">
            <h3 class="card-title">Deliveries (newest first)</h3>
            <span class="card-note">{{ count($deliveries) }} {{ count($deliveries) == 1 ? 'delivery' : 'deliveries' }}</span>
        </div>
        <div class="table-wrap scroll">
            <table class="data-table auto-table">
                <thead>
                    <tr>
                        <th>DATE</th>
                        <th>SUPPLIER</th>
                        <th>MEDICINE</th>
                        <th>BATCH</th>
                        <th class="num">QTY</th>
                        <th class="num">UNIT COST</th>
                        <th class="num">TOTAL</th>
                        <th>EXPIRES ON</th>
                    </tr>
                </thead>
                <tbody>
                    @if (count($deliveries) == 0)
                        <tr><td colspan="8" class="empty-row">No deliveries in this period</td></tr>
                    @endif
                    @foreach ($deliveries as $row)
                        <tr>
                            <td>{{ date('M d, Y', strtotime($row['date_received'])) }}</td>
                            <td>{{ $row['supplier_name'] }}</td>
                            <td class="cell-strong">{{ $row['medicine_name'] }}</td>
                            <td>{{ $row['batch_no'] != '' ? $row['batch_no'] : '—' }}</td>
                            <td class="num">{{ number_format($row['quantity']) }}</td>
                            <td class="num">₱ {{ number_format($row['unit_cost'], 2) }}</td>
                            <td class="num cell-bold">₱ {{ number_format($row['total_cost'], 2) }}</td>
                            <td>{{ $row['expiry_date'] ? date('M d, Y', strtotime($row['expiry_date'])) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    var PR = {
        supplierNames: @json($supplier_names),
        supplierSpent: @json($supplier_spent),
        monthLabels: @json($month_labels),
        monthValues: @json($month_values)
    };

    // Chart.js: online copy first, then the local copy
    function prLoad(src, ok, fail) {
        var tag = document.createElement("script");
        tag.src = src; tag.onload = ok; tag.onerror = fail;
        document.head.appendChild(tag);
    }
    function prDraw() {
        function peso(n) { return "\u20B1" + Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 }); }
        function short(n) { return n >= 1000 ? "\u20B1" + (n / 1000).toFixed(0) + "k" : "\u20B1" + n; }
        Chart.defaults.font.family = "Inter, sans-serif";
        Chart.defaults.font.size = 11;

        function empty(id) {
            var box = document.getElementById(id).parentNode;
            box.innerHTML = '<p style="margin:90px 0;text-align:center;color:#94a3b8">No data for this period</p>';
        }

        if (PR.supplierNames.length == 0) {
            empty("supplierChart");
        } else {
            new Chart(document.getElementById("supplierChart"), {
                type: "bar",
                data: { labels: PR.supplierNames, datasets: [{ data: PR.supplierSpent, backgroundColor: "#0d9488", borderRadius: 4, maxBarThickness: 18 }] },
                options: {
                    indexAxis: "y", responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return peso(c.parsed.x); } } } },
                    scales: { x: { beginAtZero: true, grid: { color: "#e2e8f0" }, border: { display: false }, ticks: { callback: short } }, y: { grid: { display: false } } }
                }
            });
        }

        var monthTotal = 0;
        for (var i = 0; i < PR.monthValues.length; i++) { monthTotal += PR.monthValues[i]; }
        if (monthTotal == 0) {
            empty("monthChart");
        } else {
            new Chart(document.getElementById("monthChart"), {
                type: "bar",
                data: { labels: PR.monthLabels, datasets: [{ data: PR.monthValues, backgroundColor: "#99e0d8", borderRadius: 4, maxBarThickness: 36 }] },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return peso(c.parsed.y); } } } },
                    scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: "#e2e8f0" }, border: { display: false }, ticks: { callback: short } } }
                }
            });
        }
    }
    function prFail() {
        var boxes = document.querySelectorAll(".pr .chart-box");
        for (var i = 0; i < boxes.length; i++) {
            boxes[i].innerHTML = '<p style="margin:90px 20px;text-align:center;color:#dc2626">Charts could not load. Connect to the internet or put chart.umd.js in public/js.</p>';
        }
    }
    if (typeof Chart !== "undefined") {
        prDraw();
    } else {
        prLoad("https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js", prDraw, function () {
            prLoad("{{ asset('js/chart.umd.js') }}", prDraw, prFail);
        });
    }
</script>
@endsection
