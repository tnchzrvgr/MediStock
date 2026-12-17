@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">

@php
    $t = $data['text'];
    $p = $data['pills'];
    $kpi = $data['kpi'];
@endphp

<div class="dash" id="dash">

        <!-- period buttons: they change the numbers and charts below WITHOUT reloading the page -->
        <div class="toolbar dash-toolbar">
            <div class="filter-group">
                <a href="{{ route('dashboard') }}?days=1" data-days="1" class="filter-btn {{ $days == 1 ? 'active' : '' }}">Today</a>
                <a href="{{ route('dashboard') }}?days=7" data-days="7" class="filter-btn {{ $days == 7 ? 'active' : '' }}">Last 7 days</a>
                <a href="{{ route('dashboard') }}?days=30" data-days="30" class="filter-btn {{ $days == 30 ? 'active' : '' }}">Last 30 days</a>
                <a href="{{ route('dashboard') }}?days=90" data-days="90" class="filter-btn {{ $days == 90 ? 'active' : '' }}">Last 90 days</a>
            </div>
            <span class="dash-status" id="dashStatus"></span>
        </div>

        <!-- 5 cards -->
        <div class="kpi-row kpi-row-5">
            <div class="card kpi-card">
                <span class="kpi-label">Today’s Sales</span>
                <span class="kpi-value" data-text="today_value">{{ $t['today_value'] }}</span>
                <span class="pill {{ $p['today'][0] }}" data-pill="today">{{ $p['today'][1] }}</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label" data-text="sales_label">{{ $t['sales_label'] }}</span>
                <span class="kpi-value" data-text="sales_value">{{ $t['sales_value'] }}</span>
                <span class="pill {{ $p['sales'][0] }}" data-pill="sales">{{ $p['sales'][1] }}</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Average Spend per Sale</span>
                <span class="kpi-value" data-text="avg_value">{{ $t['avg_value'] }}</span>
                <span class="pill {{ $p['avg'][0] }}" data-pill="avg">{{ $p['avg'][1] }}</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Estimated Profit</span>
                <span class="kpi-value" data-text="profit_value">{{ $t['profit_value'] }}</span>
                <span class="pill {{ $p['profit'][0] }}" data-pill="profit">{{ $p['profit'][1] }}</span>
            </div>

            <div class="card kpi-card">
                <span class="kpi-label">Value of Medicines in Stock</span>
                <span class="kpi-value" data-text="inventory_value">{{ $t['inventory_value'] }}</span>
                <span class="pill {{ $p['inventory'][0] }}" data-pill="inventory">{{ $p['inventory'][1] }}</span>
            </div>
        </div>

        <!-- row 1: sales trend + stock health -->
        <div class="charts-row dash-row-a">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title" data-text="trend_title">{{ $t['trend_title'] }}</h3>
                    <span class="card-note card-note-green" data-text="trend_note">{{ $t['trend_note'] }}</span>
                </div>
                <div class="chart-box"><canvas id="trendChart"></canvas></div>
                <p class="insight" data-text="ins_trend">{{ $t['ins_trend'] }}</p>
            </div>

            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Stock Status of Medicines</h3>
                    <span class="card-note">{{ $kpi['total_medicines'] }} medicines</span>
                </div>
                <div class="chart-box"><canvas id="healthChart"></canvas></div>
                <p class="insight" data-text="ins_stock">{{ $t['ins_stock'] }}</p>
            </div>
        </div>

        <!-- row 2: top sellers + categories -->
        <div class="charts-row">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Best-Selling Medicines (by sales amount)</h3>
                    <span class="card-note" data-text="top_note">{{ $t['top_note'] }}</span>
                </div>
                <div class="chart-box"><canvas id="topChart"></canvas></div>
                <p class="insight" data-text="ins_top">{{ $t['ins_top'] }}</p>
            </div>

            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">Sales and Profit by Medicine Group</h3>
                    <span class="card-note" data-text="category_note">{{ $t['category_note'] }}</span>
                </div>
                <div class="chart-box"><canvas id="categoryChart"></canvas></div>
                <p class="insight" data-text="ins_category">{{ $t['ins_category'] }}</p>
            </div>
        </div>

        <!-- row 3: payment methods + profit leaders -->
        <div class="charts-row">
            <div class="card chart-card">
                <div class="card-head">
                    <h3 class="card-title">How Customers Pay</h3>
                    <span class="card-note" data-text="pay_note">{{ $t['pay_note'] }}</span>
                </div>
                <div class="chart-box"><canvas id="payChart"></canvas></div>
                <p class="insight" data-text="ins_payment">{{ $t['ins_payment'] }}</p>
            </div>

            <div class="card table-card">
                <div class="card-head">
                    <h3 class="card-title">Most Profitable Medicines</h3>
                    <span class="card-note" data-text="profit_note">{{ $t['profit_note'] }}</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>MEDICINE</th>
                                <th>PROFIT</th>
                                <th>PROFIT %</th>
                            </tr>
                        </thead>
                        <tbody id="profitBody">
                            @if (count($data['profit_table']) == 0)
                                <tr><td colspan="3" class="empty-row">No sales in this period</td></tr>
                            @endif
                            @foreach ($data['profit_table'] as $row)
                                <tr>
                                    <td class="cell-strong">{{ $row[0] }}</td>
                                    <td class="cell-bold">{{ $row[1] }}</td>
                                    <td>{{ $row[2] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="insight" data-text="ins_profit">{{ $t['ins_profit'] }}</p>
            </div>
        </div>

        <!-- row 4: needs attention + recent sales (these do not change with the buttons) -->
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
    var DASH = @json($data['chart']);
    var DASH_URL = "{{ route('dashboard.data') }}";
</script>
<script src="{{ asset('js/dashboard.js') }}"></script>
@endsection
