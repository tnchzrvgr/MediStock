<?php

namespace App\Http\Controllers;

use App\Support\Proc;
use Illuminate\Http\Request;

// Dashboard page: sales and profit (what is happening in the pharmacy now)
// plus a warning list on top and the stock of every medicine.
class DashboardController extends Controller
{
    // money text, example: ₱ 1,250.50
    private function peso($amount)
    {
        return "₱ " . number_format((float) $amount, 2);
    }

    // pill under a card number: compares now with before
    private function change($now, $before, $label)
    {
        if ($before > 0) {
            $percent = (($now - $before) / $before) * 100;
            if ($percent >= 0) {
                return array("pill-up", "▲ " . number_format($percent, 1) . "% higher than " . $label);
            }
            return array("pill-down", "▼ " . number_format(abs($percent), 1) . "% lower than " . $label);
        }
        return array("pill-blue", "Nothing to compare with yet");
    }

    // the filter buttons: Today (1), 7, 30 or 90 days
    private function pickDays(Request $request)
    {
        $days = (int) $request->query('days', 30);
        if (!in_array($days, array(1, 7, 30, 90))) {
            $days = 30;
        }
        return $days;
    }

    // ---------- the normal page ----------
    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Manila');
        $days = $this->pickDays($request);

        $data = $this->build($days);

        // these parts show the stock now, so they do not change with the buttons
        $attention_rows = Proc::call('sp_dash_attention');
        $attention_total = count($attention_rows) > 0 ? (int) $attention_rows[0]['total_rows'] : 0;
        $recent_rows = Proc::call('sp_dash_recent_sales');

        // the stock of every medicine (table) and how many medicines have each status
        $stock_rows = Proc::call('sp_dash_stock_table');
        $stock_counts = array();
        $stock_cost_total = 0;
        $stock_expired_total = 0;
        $stock_sellable_count = 0;
        foreach ($stock_rows as $row) {
            if (!isset($stock_counts[$row['status']])) {
                $stock_counts[$row['status']] = 0;
            }
            $stock_counts[$row['status']]++;

            // expired medicines are NOT part of the medicine count or the stock value (shown apart)
            if ($row['status'] == "Expired") {
                $stock_expired_total = $stock_expired_total + (float) $row['cost_value'];
            } else {
                $stock_cost_total = $stock_cost_total + (float) $row['cost_value'];
                $stock_sellable_count++;
            }
        }

        // header settings
        $page_title = "Dashboard";
        $page_subtitle = date("l, M j") . " — here's what's happening across your pharmacy";
        $current_page = "dashboard";

        return view('dashboard', compact('data', 'days', 'attention_rows', 'attention_total', 'recent_rows',
            'stock_rows', 'stock_counts', 'stock_cost_total', 'stock_expired_total', 'stock_sellable_count',
            'page_title', 'page_subtitle', 'current_page'));
    }

    // ---------- the buttons (no page reload): the same numbers as JSON ----------
    public function data(Request $request)
    {
        date_default_timezone_set('Asia/Manila');
        return response()->json($this->build($this->pickDays($request)));
    }

    // ---------- all numbers, texts and chart data for one period ----------
    private function build($days)
    {
        $is_today = ($days == 1);
        if ($is_today) {
            $period = "today";
            $before_period = "yesterday";
        } else {
            $period = "last " . $days . " days";
            $before_period = "the " . $days . " days before";
        }
        $period_title = ucfirst($period);

        // ---------- cards ----------
        $kpi_rows = Proc::call('sp_dash_kpis', array($days));
        if (count($kpi_rows) == 0) {
            abort(500, "No dashboard data found. Please run dashboard_v2.sql in phpMyAdmin first.");
        }
        $kpi = $kpi_rows[0];

        // sales by hour (today and yesterday): to compare "today so far" with "yesterday at this time"
        $hour_now = (int) date("G");
        $today_hours = array();
        $yesterday_hours = array();
        foreach (Proc::call('sp_dash_hourly') as $row) {
            if ($row['day_name'] == 'today') {
                $today_hours[(int) $row['hour_no']] = (float) $row['total'];
            } else {
                $yesterday_hours[(int) $row['hour_no']] = (float) $row['total'];
            }
        }
        $yesterday_same_time = 0;
        foreach ($yesterday_hours as $hour => $total) {
            if ($hour <= $hour_now) {
                $yesterday_same_time = $yesterday_same_time + $total;
            }
        }

        $pills = array();
        $text = array();

        $pills['today'] = $this->change($kpi['today_sales'], $yesterday_same_time, "yesterday at this time");

        if ($is_today) {
            $pills['sales'] = $this->change($kpi['sales_now'], $yesterday_same_time, "yesterday at this time");
        } else {
            $pills['sales'] = $this->change($kpi['sales_now'], $kpi['sales_before'], $before_period);
        }

        $avg_now = $kpi['orders_now'] > 0 ? $kpi['sales_now'] / $kpi['orders_now'] : 0;
        $avg_before = $kpi['orders_before'] > 0 ? $kpi['sales_before'] / $kpi['orders_before'] : 0;
        $pills['avg'] = $this->change($avg_now, $avg_before, $is_today ? "yesterday" : "before");

        if ($is_today) {
            // today is not finished, so comparing it with a whole day would be unfair
            $pills['profit'] = array("pill-blue", "Today so far. Yesterday (whole day): " . $this->peso($kpi['profit_before']));
        } else {
            $pills['profit'] = $this->change($kpi['profit_now'], $kpi['profit_before'], "before");
        }

        // stock value: what we paid (cost) and what it can bring (selling price)
        $potential = $kpi['inventory_sell'] - $kpi['inventory_cost'];
        $pills['inventory'] = array("pill-blue", "At selling price: " . $this->peso($kpi['inventory_sell']) . " (+" . $this->peso($potential) . " if all sold)");

        // expired stock is not counted in the value: it is shown apart as money lost
        if ($kpi['expired_count'] > 0) {
            $pills['expired'] = array("pill-danger", "Expired, not counted: " . $this->peso($kpi['expired_cost']) . " (" . $kpi['expired_count'] . ($kpi['expired_count'] == 1 ? " medicine)" : " medicines)"));
        } else {
            $pills['expired'] = array("pill-up", "No expired stock");
        }

        $text['today_value'] = $this->peso($kpi['today_sales']);
        $text['sales_label'] = "Total Sales (" . $period_title . ")";
        $text['sales_value'] = $this->peso($kpi['sales_now']);
        $text['avg_value'] = $this->peso($avg_now);
        $text['profit_value'] = $this->peso($kpi['profit_now']);
        $text['inventory_value'] = $this->peso($kpi['inventory_cost']);

        // ---------- sales trend ----------
        $trend_labels = array();
        $trend_now = array();
        $trend_before = array();
        $best_label = "";
        $best_value = 0;

        if ($is_today) {
            // today: sales for each hour, compared with yesterday
            $all_hours = array_merge(array_keys($today_hours), array_keys($yesterday_hours), array(7, 20, $hour_now));
            $first_hour = max(0, min(7, min($all_hours)));
            $last_hour = min(23, max(20, max($all_hours)));

            for ($h = $first_hour; $h <= $last_hour; $h++) {
                $trend_labels[] = date("g A", mktime($h, 0, 0));
                // the hours that did not happen yet are left empty
                if ($h <= $hour_now) {
                    $value = isset($today_hours[$h]) ? $today_hours[$h] : 0;
                    $trend_now[] = $value;
                    if ($value > $best_value) {
                        $best_value = $value;
                        $best_label = date("g A", mktime($h, 0, 0));
                    }
                } else {
                    $trend_now[] = null;
                }
                $trend_before[] = isset($yesterday_hours[$h]) ? $yesterday_hours[$h] : 0;
            }
            $trend_now_label = "Today";
            $trend_before_label = "Yesterday";
            $text['trend_title'] = "Sales Today (by hour)";
            $text['trend_note'] = "compared with yesterday";
        } else {
            // 7, 30 or 90 days: sales for each day, compared with the days before
            $totals = array();
            foreach (Proc::call('sp_dash_trend', array($days)) as $row) {
                $totals[$row['sale_day']] = (float) $row['daily_total'];
            }
            for ($i = 0; $i < $days; $i++) {
                $day = date("Y-m-d", strtotime("-" . ($days - 1 - $i) . " days"));
                $old_day = date("Y-m-d", strtotime("-" . (2 * $days - 1 - $i) . " days"));

                $trend_labels[] = date("M j", strtotime($day));
                $value = isset($totals[$day]) ? $totals[$day] : 0;
                $trend_now[] = $value;
                $trend_before[] = isset($totals[$old_day]) ? $totals[$old_day] : 0;

                if ($value > $best_value) {
                    $best_value = $value;
                    $best_label = date("l, M j", strtotime($day));
                }
            }
            $trend_now_label = "This period";
            $trend_before_label = "Before";
            $text['trend_title'] = "Sales Trend (" . $period_title . ")";
            $text['trend_note'] = "compared with the " . $days . " days before";
        }

        // ---------- the other charts ----------
        $top_rows = Proc::call('sp_dash_top_sellers', array($days));
        $category_rows = Proc::call('sp_dash_category_sales', array($days));
        $payment_rows = Proc::call('sp_dash_payment', array($days));
        $profit_rows = Proc::call('sp_dash_profit_batches', array($days));

        $top_names = array();
        $top_units = array();
        $top_revenue = array();
        foreach ($top_rows as $row) {
            $top_names[] = $row['medicine_name'];
            $top_units[] = (int) $row['units'];
            $top_revenue[] = (float) $row['revenue'];
        }

        $category_names = array();
        $category_revenue = array();
        $category_profit = array();
        foreach ($category_rows as $row) {
            $category_names[] = $row['category_name'];
            $category_revenue[] = (float) $row['revenue'];
            $category_profit[] = (float) $row['profit'];
        }

        $pay_names = array();
        $pay_totals = array();
        $pay_orders = array();
        $pay_sum = 0;
        foreach ($payment_rows as $row) {
            $pay_names[] = $row['payment_method'];
            $pay_totals[] = (float) $row['total'];
            $pay_orders[] = (int) $row['orders'];
            $pay_sum = $pay_sum + (float) $row['total'];
        }

        // the profit table: medicine, actual batch, units, sales, batch cost, profit, profit %
        $profit_table = array();
        foreach ($profit_rows as $row) {
            $batch = ($row['batch_no'] == "" || $row['batch_no'] == "-") ? "No batch record" : $row['batch_no'];
            $profit_table[] = array(
                $row['medicine_name'],
                $batch,
                number_format($row['units']),
                $this->peso($row['revenue']),
                $this->peso($row['cost']),
                $this->peso($row['profit']),
                $row['margin'] . "%"
            );
        }

        // notes on top of the cards
        $text['top_note'] = $period_title;
        $text['category_note'] = $period_title;
        $text['pay_note'] = $period_title;
        $text['profit_note'] = $period_title;

        // ---------- one-line insights ----------
        if ($is_today) {
            $insight_trend = "Today so far: " . $this->peso($kpi['sales_now']) . ". Yesterday at this time: " . $this->peso($yesterday_same_time) . ".";
            if ($yesterday_same_time > 0) {
                $percent = (($kpi['sales_now'] - $yesterday_same_time) / $yesterday_same_time) * 100;
                $insight_trend .= " That is " . number_format(abs($percent), 1) . "% " . ($percent >= 0 ? "higher." : "lower.");
            }
            if ($best_label != "") {
                $insight_trend .= " Busiest hour so far: " . $best_label . " (" . $this->peso($best_value) . ").";
            }
        } elseif ($kpi['sales_before'] > 0) {
            $percent = (($kpi['sales_now'] - $kpi['sales_before']) / $kpi['sales_before']) * 100;
            $insight_trend = "Sales are " . ($percent >= 0 ? "up " : "down ") . number_format(abs($percent), 1) . "% compared with " . $before_period . ".";
            if ($best_label != "") {
                $insight_trend .= " Best day: " . $best_label . " (" . $this->peso($best_value) . ").";
            }
        } else {
            $insight_trend = "There are no sales in " . $before_period . " to compare with.";
        }
        $text['ins_trend'] = $insight_trend;

        $text['ins_top'] = "No sales in this period.";
        if (count($top_rows) > 0) {
            $share = $kpi['item_revenue_now'] > 0 ? ($top_revenue[0] / $kpi['item_revenue_now']) * 100 : 0;
            $text['ins_top'] = $top_names[0] . " sells the most: " . $this->peso($top_revenue[0]) . " (" . number_format($share, 1) . "% of all sales).";
        }

        $text['ins_category'] = "No category sales in this period.";
        if (count($category_rows) > 0) {
            $share = $kpi['item_revenue_now'] > 0 ? ($category_revenue[0] / $kpi['item_revenue_now']) * 100 : 0;
            $text['ins_category'] = $category_names[0] . " brings in the most money (" . number_format($share, 1) . "% of all sales).";
        }

        $text['ins_payment'] = "No payments in this period.";
        if (count($payment_rows) > 0 && $pay_sum > 0) {
            $parts = array();
            foreach ($pay_names as $i => $name) {
                $parts[] = $name . " " . number_format(($pay_totals[$i] / $pay_sum) * 100) . "%";
            }
            $text['ins_payment'] = "Share of the money received: " . implode(", ", $parts) . ".";
        }

        $text['ins_profit'] = "No profit data in this period.";
        if (count($profit_rows) > 0) {
            $text['ins_profit'] = "Profit = sales minus the cost of the actual batch that was sold (oldest batch first). Highest: " . $profit_rows[0]['medicine_name'] . " (batch " . $profit_rows[0]['batch_no'] . ") with " . $this->peso($profit_rows[0]['profit']) . ".";
        }

        return array(
            "days" => $days,
            "kpi" => $kpi,
            "text" => $text,
            "pills" => $pills,
            "profit_table" => $profit_table,
            "chart" => array(
                "trendLabels" => $trend_labels,
                "trendNow" => $trend_now,
                "trendBefore" => $trend_before,
                "trendNowLabel" => $trend_now_label,
                "trendBeforeLabel" => $trend_before_label,
                "topNames" => $top_names,
                "topUnits" => $top_units,
                "topRevenue" => $top_revenue,
                "categoryNames" => $category_names,
                "categoryRevenue" => $category_revenue,
                "categoryProfit" => $category_profit,
                "payNames" => $pay_names,
                "payTotals" => $pay_totals,
                "payOrders" => $pay_orders,
                "days" => $days
            )
        );
    }
}
