@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">

<div class="dash">

        <!-- period filter: changes every number and chart below -->
        <div class="toolbar dash-toolbar">
            <div class="filter-group">
                <a href="{{ route('dashboard') }}?days=7" class="filter-btn {{ $days == 7 ? 'active' : '' }}">Last 7 days</a>
                <a href="{{ route('dashboard') }}?days=30" class="filter-btn {{ $days == 30 ? 'active' : '' }}">Last 30 days</a>
                <a href="{{ route('dashboard') }}?days=90" class="filter-btn {{ $days == 90 ? 'active' : '' }}">Last 90 days</a>
            </div>
        </div>

        <!-- 5 cards -->
        <div class="kpi-row kpi-row-5">
            <div class="card kpi-card">
                <span class="kpi-label">Today’s Sales</span>
                <span class="kpi-value">₱ {{ number_format($kpi['today_sales'], 2) }}</span>
                <span class="pill {{ $today_class }}">{{ $today_text }}</span>
                <span class="kpi-sub">Money received from customers today</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Total Sales ({{ ucfirst($period) }})</span>
                <span class="kpi-value">₱ {{ number_format($kpi['sales_now'], 2) }}</span>
                <span class="pill {{ $sales_class }}">{{ $sales_text }}</span>
                <span class="kpi-sub">All money received in this period</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Average Spend per Sale</span>
                <span class="kpi-value">₱ {{ number_format($avg_sale, 2) }}</span>
                <span class="pill {{ $avg_class }}">{{ $avg_text }}</span>
                <span class="kpi-sub">How much a customer spends each time. Based on {{ number_format($kpi['orders_now']) }} sales.</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Estimated Profit</span>
                <span class="kpi-value">₱ {{ number_format($kpi['profit_now'], 2) }}</span>
                <span class="pill {{ $profit_class }}">{{ $profit_text }}</span>
                <span class="kpi-sub">About {{ number_format($margin) }}% of sales is profit (sales minus the cost of buying the medicines).</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Value of Medicines in Stock</span>
                <span class="kpi-value">₱ {{ number_format($kpi['inventory_value'], 2) }}</span>
                <span class="pill {{ $need_attention > 0 ? 'pill-danger' : 'pill-up' }}">{{ $kpi['out_of_stock'] }} out of stock · {{ $kpi['low_stock'] }} running low · {{ $kpi['expired_items'] }} expired</span>
                <span class="kpi-sub">Selling price of everything on the shelf right now.</span>
            </div>
        </div>

        <!-- row 1: sales trend + stock health -->
        <div class="charts-row dash-row-a">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Sales Trend ({{ ucfirst($period) }})</h3>
                    <span class="card-note card-note-green">compared with the {{ $days }} days before</span>
                </div>
                <div class="chart-box"><canvas id="trendChart"></canvas></div>
                <p class="insight">{{ $insight['trend'] }}</p>
            </div>

            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Stock Status of Medicines</h3>
                    <span class="card-note">{{ $kpi['total_medicines'] }} medicines</span>
                </div>
                <div class="chart-box"><canvas id="healthChart"></canvas></div>
                <p class="insight">{{ $insight['stock'] }}</p>
            </div>
        </div>

        <!-- row 2: top sellers + categories -->
        <div class="charts-row">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Best-Selling Medicines (by sales amount)</h3>
                    <span class="card-note">{{ ucfirst($period) }}</span>
                </div>
                <div class="chart-box"><canvas id="topChart"></canvas></div>
                <p class="insight">{{ $insight['top'] }}</p>
            </div>

            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Sales and Profit by Medicine Group</h3>
                    <span class="card-note">{{ ucfirst($period) }}</span>
                </div>
                <div class="chart-box"><canvas id="categoryChart"></canvas></div>
                <p class="insight">{{ $insight['category'] }}</p>
            </div>
        </div>

        <!-- row 3: payment methods + profit leaders -->
        <div class="charts-row">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">How Customers Pay</h3>
                    <span class="card-note">{{ ucfirst($period) }}</span>
                </div>
                <div class="chart-box"><canvas id="payChart"></canvas></div>
                <p class="insight">{{ $insight['payment'] }}</p>
            </div>

            <div class="card table-card">
                <div class="card-head">
                    <h3 class="card-title">Most Profitable Medicines</h3>
                    <span class="card-note">{{ ucfirst($period) }}</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <tr>
                            <th>MEDICINE</th>
                            <th>PROFIT</th>
                            <th>PROFIT %</th>
                        </tr>
                        @if (count($profit_rows) == 0)
                            <tr><td colspan="3" class="empty-row">No sales in this period</td></tr>
                        @endif
                        @foreach ($profit_rows as $row)
                            <tr>
                                <td class="cell-strong">{{ $row['medicine_name'] }}</td>
                                <td class="cell-bold">₱ {{ number_format($row['profit'], 2) }}</td>
                                <td>{{ $row['margin'] }}%</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
                <p class="insight">{{ $insight['profit'] }}</p>
            </div>
        </div>

        <!-- row 4: needs attention + recent sales -->
        <div class="tables-row">
            <div class="card table-card">
                <h3 class="card-title">Medicines That Need Action</h3>
                <div class="table-wrap">
                    <table class="data-table">
                        <tr>
                            <th>MEDICINE</th>
                            <th>QTY</th>
                            <th>EXPIRES ON</th>
                            <th>STATUS</th>
                        </tr>
                        @if (count($attention_rows) == 0)
                            <tr><td colspan="4" class="empty-row">Everything is in good shape</td></tr>
                        @endif
                        @foreach ($attention_rows as $row)
                            <tr>
                                <td class="cell-strong">{{ $row['medicine_name'] }}</td>
                                <td>{{ $row['quantity'] . ' ' . $row['unit'] }}</td>
                                <td>{{ $row['expiry_date'] ? date('M d, Y', strtotime($row['expiry_date'])) : '—' }}</td>
                                <td class="{{ $row['status'] == 'Expiring Soon' ? 'status-amber' : 'status-red' }}">{{ $row['status'] }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>

            <div class="card table-card">
                <h3 class="card-title">Recent Sales</h3>
                <div class="table-wrap">
                    <table class="data-table">
                        <tr>
                            <th>ORDER</th>
                            <th>CASHIER</th>
                            <th>PAID WITH</th>
                            <th>TOTAL</th>
                        </tr>
                        @if (count($recent_rows) == 0)
                            <tr><td colspan="4" class="empty-row">No sales yet</td></tr>
                        @endif
                        @foreach ($recent_rows as $row)
                            <tr>
                                <td class="cell-strong">{{ $row['order_no'] }}
                                    @if ($row['status'] != 'Completed')
                                        <span class="mini-tag">{{ $row['status'] }}</span>
                                    @endif
                                </td>
                                <td>{{ $row['cashier'] }}</td>
                                <td>{{ $row['payment_method'] }}</td>
                                <td class="cell-bold">₱ {{ number_format($row['total_amount'], 2) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>
        </div>

</div>

<script>
    var DASH = @json($chart_data);
</script>
<script src="{{ asset('js/dashboard.js') }}"></script>
@endsection
