@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">

@php
    $t = $data['text'];
    $p = $data['pills'];
    $kpi = $data['kpi'];

    // color of the status words
    $badge = array(
        'Out of Stock' => 'badge-red',
        'Expired' => 'badge-dark',
        'Low Stock' => 'badge-amber',
        'Expiring Soon' => 'badge-yellow',
        'Overstock' => 'badge-blue',
        'In Stock' => 'badge-green'
    );
@endphp

<div class="dash" id="dash">

        <!-- period buttons: they change the sales numbers and charts WITHOUT reloading the page -->
        <div class="toolbar dash-toolbar">
            <div class="filter-group">
                <a href="{{ route('dashboard') }}?days=1" data-days="1" class="filter-btn {{ $days == 1 ? 'active' : '' }}">Today</a>
                <a href="{{ route('dashboard') }}?days=7" data-days="7" class="filter-btn {{ $days == 7 ? 'active' : '' }}">Last 7 days</a>
                <a href="{{ route('dashboard') }}?days=30" data-days="30" class="filter-btn {{ $days == 30 ? 'active' : '' }}">Last 30 days</a>
                <a href="{{ route('dashboard') }}?days=90" data-days="90" class="filter-btn {{ $days == 90 ? 'active' : '' }}">Last 90 days</a>
            </div>
            <span class="dash-status" id="dashStatus"></span>
            @if (Route::has('reports.purchases'))
                <a href="{{ route('reports.purchases') }}" class="btn dash-link">Supplier Purchase Report →</a>
            @endif
        </div>

        <!-- WARNING: medicines that need action (on top, so it is seen first) -->
        <div class="card alert-card">
            <div class="card-head">
                <h3 class="card-title">⚠ Medicines That Need Action</h3>
                <span class="card-note">
                    @if ($attention_total > count($attention_rows))
                        Showing {{ count($attention_rows) }} of {{ $attention_total }} ·
                    @endif
                    @if (Route::has('alerts'))
                        <a href="{{ route('alerts') }}">See all in Alerts &amp; Reorder</a>
                    @endif
                </span>
            </div>
            <div class="table-wrap">
                <table class="data-table auto-table">
                    <thead>
                        <tr>
                            <th>MEDICINE</th>
                            <th>STOCK</th>
                            <th>EXPIRES ON</th>
                            <th>MONEY IN STOCK (COST)</th>
                            <th>STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if (count($attention_rows) == 0)
                            <tr><td colspan="5" class="empty-row">Everything is in good shape</td></tr>
                        @endif
                        @foreach ($attention_rows as $row)
                            <tr>
                                <td class="cell-strong">{{ $row['medicine_name'] }}</td>
                                <td>{{ number_format($row['quantity']) . ' ' . $row['unit'] }}</td>
                                <td>{{ $row['expiry_date'] ? date('M d, Y', strtotime($row['expiry_date'])) : '—' }}</td>
                                <td>₱ {{ number_format($row['cost_value'], 2) }}</td>
                                <td><span class="badge {{ $badge[$row['status']] ?? 'badge-gray' }}">{{ $row['status'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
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
                <span class="kpi-label">Inventory Value (what we paid)</span>
                <span class="kpi-value" data-text="inventory_value">{{ $t['inventory_value'] }}</span>
                <span class="pill {{ $p['inventory'][0] }}" data-pill="inventory">{{ $p['inventory'][1] }}</span>
                <span class="pill {{ $p['expired'][0] }}" data-pill="expired">{{ $p['expired'][1] }}</span>
            </div>
        </div>

        <!-- row 1: sales trend + payment methods -->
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
                    <h3 class="card-title">How Customers Pay</h3>
                    <span class="card-note" data-text="pay_note">{{ $t['pay_note'] }}</span>
                </div>
                <div class="chart-box"><canvas id="payChart"></canvas></div>
                <p class="insight" data-text="ins_payment">{{ $t['ins_payment'] }}</p>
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

        <!-- most profitable: sales minus the cost of the ACTUAL BATCH -->
        <div class="card table-card">
            <div class="card-head">
                <h3 class="card-title">Most Profitable Medicines (by actual batch)</h3>
                <span class="card-note" data-text="profit_note">{{ $t['profit_note'] }}</span>
            </div>
            <div class="table-wrap">
                <table class="data-table auto-table">
                    <thead>
                        <tr>
                            <th>MEDICINE</th>
                            <th>BATCH SOLD</th>
                            <th>UNITS</th>
                            <th>SALES</th>
                            <th>BATCH COST</th>
                            <th>PROFIT</th>
                            <th>PROFIT %</th>
                        </tr>
                    </thead>
                    <tbody id="profitBody">
                        @if (count($data['profit_table']) == 0)
                            <tr><td colspan="7" class="empty-row">No sales in this period</td></tr>
                        @endif
                        @foreach ($data['profit_table'] as $row)
                            <tr>
                                <td class="cell-strong">{{ $row[0] }}</td>
                                <td>{{ $row[1] }}</td>
                                <td>{{ $row[2] }}</td>
                                <td>{{ $row[3] }}</td>
                                <td>{{ $row[4] }}</td>
                                <td class="cell-bold">{{ $row[5] }}</td>
                                <td>{{ $row[6] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="insight" data-text="ins_profit">{{ $t['ins_profit'] }}</p>
        </div>

        <!-- stock of every medicine -->
        <div class="card table-card" id="stockCard">
            <div class="card-head">
                <h3 class="card-title">Stock of Medicines</h3>
                <input type="search" id="stockSearch" class="stock-search" placeholder="Search medicine..." autocomplete="off">
            </div>

            <div class="chips" id="stockChips">
                <button type="button" class="chip active" data-status="all">All medicines ({{ $stock_sellable_count }})</button>
                @foreach (array('Out of Stock', 'Expired', 'Low Stock', 'Expiring Soon', 'Overstock', 'In Stock') as $status)
                    @if (isset($stock_counts[$status]))
                        <button type="button" class="chip" data-status="{{ $status }}">{{ $status }}{{ $status == 'Expired' ? ' (not counted above)' : '' }} ({{ $stock_counts[$status] }})</button>
                    @endif
                @endforeach
            </div>

            <div class="table-wrap stock-scroll">
                <table class="data-table auto-table" id="stockTable">
                    <thead>
                        <tr>
                            <th>MEDICINE</th>
                            <th>CATEGORY</th>
                            <th>STOCK</th>
                            <th>MIN</th>
                            <th>MAX</th>
                            <th>EXPIRES ON</th>
                            <th>VALUE (COST)</th>
                            <th>STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stock_rows as $row)
                            <tr data-status="{{ $row['status'] }}" data-name="{{ strtolower($row['medicine_name']) }}" @if ($row['status'] == 'Expired') style="display:none" @endif>
                                <td class="cell-strong">{{ $row['medicine_name'] }}</td>
                                <td>{{ $row['category_name'] }}</td>
                                <td>{{ number_format($row['quantity']) . ' ' . $row['unit'] }}</td>
                                <td>{{ number_format($row['reorder_level']) }}</td>
                                <td>{{ number_format($row['max_stock']) }}</td>
                                <td>{{ $row['expiry_date'] ? date('M d, Y', strtotime($row['expiry_date'])) : '—' }}</td>
                                <td>₱ {{ number_format($row['cost_value'], 2) }}</td>
                                <td><span class="badge {{ $badge[$row['status']] ?? 'badge-gray' }}">{{ $row['status'] }}</span></td>
                            </tr>
                        @endforeach
                        <tr class="stock-empty" style="display:none"><td colspan="8" class="empty-row">No medicine found</td></tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" class="cell-strong">Total money in stock that can be sold (what we paid)</td>
                            <td class="cell-bold" id="stockTotal">₱ {{ number_format($stock_cost_total, 2) }}</td>
                            <td></td>
                        </tr>
                        <tr id="expiredRow" @if (!isset($stock_counts['Expired'])) style="display:none" @endif>
                            <td colspan="6" class="cell-strong">Expired stock, not counted (money lost)</td>
                            <td class="cell-bold expired-money" id="expiredTotal">₱ {{ number_format($stock_expired_total, 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="insight">Value (cost) = what we paid for the stock on the shelf, using the cost of the newest batches (the oldest batches are sold first). Expired medicines are not counted in "All medicines" or in the Inventory Value card. They are shown with the Expired button, as money lost.</p>
        </div>

        <!-- recent sales -->
        <div class="card table-card">
            <h3 class="card-title">Recent Sales</h3>
            <div class="table-wrap">
                <table class="data-table auto-table">
                    <thead>
                        <tr>
                            <th>ORDER</th>
                            <th>CASHIER</th>
                            <th>PAID WITH</th>
                            <th>TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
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
                    </tbody>
                </table>
            </div>
        </div>

</div>

<script>
    var DASH = @json($data['chart']);
    var DASH_URL = "{{ route('dashboard.data') }}";
</script>
<script src="{{ asset('js/dashboard.js') }}"></script>
@endsection
