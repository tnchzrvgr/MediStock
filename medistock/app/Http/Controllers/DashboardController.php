<?php

namespace App\Http\Controllers;

use App\Support\Proc;
use Illuminate\Http\Request;

// Dashboard page (descriptive analytics: what is happening in the pharmacy now)
class DashboardController extends Controller
{
    // money text, example: ₱ 1,250.50
    private function peso($amount)
    {
        return "₱ " . number_format((float) $amount, 2);
    }

    // pill under a card number: compares this period with the one before it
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

    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Manila');

        // the filter buttons: last 7, 30 or 90 days
        $days = (int) $request->query('days', 30);
        if (!in_array($days, array(7, 30, 90))) {
            $days = 30;
        }
        $period = "last " . $days . " days";
        $before_period = "the " . $days . " days before";

        // ---------- cards ----------
        $kpi_rows = Proc::call('sp_dash_kpis', array($days));
        if (count($kpi_rows) == 0) {
            abort(500, "No dashboard data found. Please run dashboard_analytics.sql in phpMyAdmin first.");
        }
        $kpi = $kpi_rows[0];

        list($today_class, $today_text) = $this->change($kpi['today_sales'], $kpi['yesterday_sales'], "yesterday");
        list($sales_class, $sales_text) = $this->change($kpi['sales_now'], $kpi['sales_before'], $before_period);

        $avg_now = $kpi['orders_now'] > 0 ? $kpi['sales_now'] / $kpi['orders_now'] : 0;
        $avg_before = $kpi['orders_before'] > 0 ? $kpi['sales_before'] / $kpi['orders_before'] : 0;
        list($avg_class, $avg_text) = $this->change($avg_now, $avg_before, "before");

        $margin = $kpi['item_revenue_now'] > 0 ? ($kpi['profit_now'] / $kpi['item_revenue_now']) * 100 : 0;
        list($profit_class, $profit_text) = $this->change($kpi['profit_now'], $kpi['profit_before'], "before");

        $need_attention = $kpi['out_of_stock'] + $kpi['low_stock'] + $kpi['expired_items'];

        // ---------- sales trend (this period and the period before) ----------
        $totals = array();
        $best_day = "";
        $best_value = 0;
        foreach (Proc::call('sp_dash_trend', array($days)) as $row) {
            $totals[$row['sale_day']] = (float) $row['daily_total'];
        }

        $trend_labels = array();
        $trend_now = array();
        $trend_before = array();
        for ($i = 0; $i < $days; $i++) {
            $day = date("Y-m-d", strtotime("-" . ($days - 1 - $i) . " days"));
            $old_day = date("Y-m-d", strtotime("-" . (2 * $days - 1 - $i) . " days"));

            $trend_labels[] = date("M j", strtotime($day));
            $value = isset($totals[$day]) ? $totals[$day] : 0;
            $trend_now[] = $value;
            $trend_before[] = isset($totals[$old_day]) ? $totals[$old_day] : 0;

            if ($value > $best_value) {
                $best_value = $value;
                $best_day = date("l, M j", strtotime($day));
            }
        }

        // ---------- stock health (donut) ----------
        $health_counts = array();
        foreach (Proc::call('sp_dash_stock_health') as $row) {
            $health_counts[$row['status']] = (int) $row['total'];
        }
        $health_labels = array();
        $health_values = array();
        foreach (array("In Stock", "Low Stock", "Out of Stock", "Expired", "Expiring Soon", "Overstock") as $name) {
            if (isset($health_counts[$name])) {
                $health_labels[] = $name;
                $health_values[] = $health_counts[$name];
            }
        }

        // ---------- the other charts ----------
        $top_rows = Proc::call('sp_dash_top_sellers', array($days));
        $category_rows = Proc::call('sp_dash_category_sales', array($days));
        $payment_rows = Proc::call('sp_dash_payment', array($days));
        $profit_rows = Proc::call('sp_dash_profit_leaders', array($days));
        $attention_rows = Proc::call('sp_dash_attention');
        $recent_rows = Proc::call('sp_dash_recent_sales');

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

        // ---------- one-line insights (what the chart means) ----------
        $insight = array();

        if ($kpi['sales_before'] > 0) {
            $percent = (($kpi['sales_now'] - $kpi['sales_before']) / $kpi['sales_before']) * 100;
            $insight['trend'] = "Sales are " . ($percent >= 0 ? "up " : "down ") . number_format(abs($percent), 1) . "% compared with " . $before_period . ".";
        } else {
            $insight['trend'] = "There are no sales in " . $before_period . " to compare with.";
        }
        if ($best_day != "") {
            $insight['trend'] .= " Best day: " . $best_day . " (" . $this->peso($best_value) . ").";
        }

        $insight['stock'] = $need_attention . " of " . $kpi['total_medicines'] . " medicines need action now (out of stock, running low or expired).";
        if ($kpi['expiring_items'] > 0) {
            $insight['stock'] .= " " . $kpi['expiring_items'] . " more will expire within 60 days.";
        }

        $insight['top'] = "No sales in this period.";
        if (count($top_rows) > 0) {
            $share = $kpi['item_revenue_now'] > 0 ? ($top_revenue[0] / $kpi['item_revenue_now']) * 100 : 0;
            $insight['top'] = $top_names[0] . " sells the most: " . $this->peso($top_revenue[0]) . " (" . number_format($share, 1) . "% of all sales).";
        }

        $insight['category'] = "No category sales in this period.";
        if (count($category_rows) > 0) {
            $share = $kpi['item_revenue_now'] > 0 ? ($category_revenue[0] / $kpi['item_revenue_now']) * 100 : 0;
            $insight['category'] = $category_names[0] . " brings in the most money (" . number_format($share, 1) . "% of all sales).";
        }

        $insight['payment'] = "No payments in this period.";
        if (count($payment_rows) > 0 && $pay_sum > 0) {
            $parts = array();
            foreach ($pay_names as $i => $name) {
                $parts[] = $name . " " . number_format(($pay_totals[$i] / $pay_sum) * 100) . "%";
            }
            $insight['payment'] = "Share of the money received: " . implode(", ", $parts) . ".";
        }

        $insight['profit'] = "No profit data in this period.";
        if (count($profit_rows) > 0) {
            $insight['profit'] = $profit_rows[0]['medicine_name'] . " gives the most profit (" . $this->peso($profit_rows[0]['profit']) . ", " . $profit_rows[0]['margin'] . "% of its sales is profit). Profit = selling price minus what we paid the supplier.";
        }

        // header settings
        $page_title = "Dashboard";
        $page_subtitle = date("l, M j") . " — here's what's happening across your pharmacy";
        $current_page = "dashboard";

        // the numbers the charts need (read by public/js/dashboard.js)
        $chart_data = array(
            "trendLabels" => $trend_labels,
            "trendNow" => $trend_now,
            "trendBefore" => $trend_before,
            "healthLabels" => $health_labels,
            "healthValues" => $health_values,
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
        );

        $avg_sale = $avg_now;

        return view('dashboard', compact('kpi', 'days', 'period', 'today_class', 'today_text', 'sales_class', 'sales_text',
            'avg_sale', 'avg_class', 'avg_text', 'margin', 'profit_class', 'profit_text', 'need_attention',
            'profit_rows', 'attention_rows', 'recent_rows', 'insight', 'chart_data',
            'page_title', 'page_subtitle', 'current_page'));
    }
}
