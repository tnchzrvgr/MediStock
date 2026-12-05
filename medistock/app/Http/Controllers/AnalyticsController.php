<?php

namespace App\Http\Controllers;

use App\Support\Proc;
use Illuminate\Http\Request;

// Analytics page
class AnalyticsController extends Controller
{
    // "Dec 1–3", "Nov 30 – Dec 2" or "Dec 3" (used to name the periods that are compared)
    private function range_text($start, $end)
    {
        if ($start->format('Y-m-d') == $end->format('Y-m-d')) {
            return $start->format('M j');
        }
        if ($start->format('Y-m') == $end->format('Y-m')) {
            return $start->format('M j') . '–' . $end->format('j');
        }
        return $start->format('M j') . ' – ' . $end->format('M j');
    }

    // forecast for the next weeks from 8 weekly numbers (oldest first)
    // idea: average of the last 4 weeks, moved a little by the trend of the 8 weeks
    // the "range" is the usual ups and downs of the past weeks
    private function forecast_weeks($series, $weeks_ahead)
    {
        $n = count($series);
        $mean = array_sum($series) / $n;
        $base = array_sum(array_slice($series, -4)) / 4;

        // trend: how much the weekly number goes up or down per week (straight line through the 8 weeks)
        $mean_x = ($n - 1) / 2;
        $top = 0;
        $bottom = 0;
        for ($i = 0; $i < $n; $i++) {
            $top = $top + ($i - $mean_x) * ($series[$i] - $mean);
            $bottom = $bottom + ($i - $mean_x) * ($i - $mean_x);
        }
        $slope = $bottom > 0 ? $top / $bottom : 0;

        // usual ups and downs around that line
        $sum_sq = 0;
        for ($i = 0; $i < $n; $i++) {
            $miss = $series[$i] - ($mean + $slope * ($i - $mean_x));
            $sum_sq = $sum_sq + $miss * $miss;
        }
        $spread = sqrt($sum_sq / $n);

        $mid = array();
        $low = array();
        $high = array();
        for ($k = 1; $k <= $weeks_ahead; $k++) {
            // the last 4 weeks are centred 1.5 weeks back; the trend is only applied halfway (careful forecast)
            $value = $base + $slope * (1.5 + $k) * 0.5;
            if ($value < 0) {
                $value = 0;
            }
            $mid[] = round($value);
            $low[] = round(max(0, $value - $spread));
            $high[] = round($value + $spread);
        }

        if ($mean > 0 && $slope / $mean > 0.03) {
            $direction = "rising";
        } elseif ($mean > 0 && $slope / $mean < -0.03) {
            $direction = "falling";
        } else {
            $direction = "steady";
        }

        return array("mid" => $mid, "low" => $low, "high" => $high, "direction" => $direction);
    }

    public function index(Request $request)
    {
        // ---------------------------------------------------------
        // small helper functions
        // ---------------------------------------------------------

        // ---------------------------------------------------------
        // which period button is selected (only these values are allowed)
        // ---------------------------------------------------------
        $period = "monthly";
        $wanted = $request->query('period');
        if ($wanted == "daily" || $wanted == "weekly" || $wanted == "monthly") {
            $period = $wanted;
        }

        date_default_timezone_set('Asia/Manila');
        $today = new \DateTime('today');

        if ($period == "daily") {
            $now_start = clone $today;
            $now_end = clone $today;
            $prev_start = (clone $today)->modify('-1 day');
            $prev_end = clone $prev_start;
            $now_label = "TODAY (" . strtoupper($today->format('M j')) . ")";
            $prev_label = "YESTERDAY (" . strtoupper($prev_start->format('M j')) . ")";
            $compare_sub = "Today vs. yesterday";
            $prev_text = "yesterday";
        } else {
            if ($period == "weekly") {
                $now_start = (clone $today)->modify('-' . ((int) $today->format('N') - 1) . ' days');
                $prev_start = (clone $now_start)->modify('-7 days');
                $prev_end = (clone $today)->modify('-7 days');
            } else {
                $now_start = new \DateTime($today->format('Y-m-01'));
                $prev_start = (clone $now_start)->modify('-1 month');
                // same day number last month (but not past the end of that month)
                $last_day = (int) $prev_start->format('t');
                $day = min((int) $today->format('j'), $last_day);
                $prev_end = new \DateTime($prev_start->format('Y-m-') . str_pad($day, 2, '0', STR_PAD_LEFT));
            }
            $now_end = clone $today;
            $now_text = $this->range_text($now_start, $now_end);
            $prev_text = $this->range_text($prev_start, $prev_end);
            $now_label = strtoupper($now_text);
            $prev_label = strtoupper($prev_text);
            $compare_sub = $now_text . " vs. " . $prev_text . " (same number of days)";
        }

        // ---------------------------------------------------------
        // get the data from the stored procedures
        // ---------------------------------------------------------
        $kpi_rows = Proc::call('sp_analytics_kpis');
        if (count($kpi_rows) == 0) {
            abort(500, "No analytics data found. Please run dashboard.sql, sales.sql and then analytics.sql in phpMyAdmin first.");
        }
        $kpi = $kpi_rows[0];

        $best_rows = Proc::call('sp_best_sellers');
        $category_rows = Proc::call('sp_category_sales');
        $trend_rows = Proc::call('sp_category_trend');
        $value_rows = Proc::call('sp_inventory_value');
        $movement_rows = Proc::call('sp_movement_list');

        // $period can only be daily, weekly or monthly (checked above), so it is safe to put in the query
        $compare_rows = Proc::call('sp_period_comparison', array($period));

        // the medicine we forecast: the one picked in the list (top 10 only), or the best seller
        $best_name = "—";
        $best_units = 0;
        $forecast_id = 0;
        $forecast_name = "";
        $forecast_options = array();
        foreach ($best_rows as $row) {
            $forecast_options[] = array((int) $row['medicine_id'], $row['medicine_name']);
        }
        if (count($best_rows) > 0) {
            $name_parts = explode(" ", $best_rows[0]['medicine_name']);
            $best_name = $name_parts[0];
            $best_units = $best_rows[0]['units_now'];
            $forecast_id = (int) $best_rows[0]['medicine_id'];
            $forecast_name = $best_rows[0]['medicine_name'];

            $picked = (int) $request->query('forecast', 0);
            foreach ($forecast_options as $option) {
                if ($option[0] == $picked) {
                    $forecast_id = $option[0];
                    $forecast_name = $option[1];
                }
            }
        }
        $weekly_rows = Proc::call('sp_weekly_demand', array($forecast_id));

        // ---------------------------------------------------------
        // card 1: sales this month (compared with the same days last month)
        // ---------------------------------------------------------
        list($growth_class, $growth_text) = change_words($kpi['month_sales'], $kpi['last_month_sales'], "the same days last month");

        // ---------------------------------------------------------
        // card 2: medicines that will run out within 2 weeks (counted by the stored procedure)
        // ---------------------------------------------------------
        $running_out = (int) $kpi['running_out'];

        // ---------------------------------------------------------
        // demand forecast chart (units sold per week of the best seller)
        // ---------------------------------------------------------
        // 8 weeks of real sales: position 0 is the oldest week, position 7 is the last 7 days
        $weekly_units = array(0, 0, 0, 0, 0, 0, 0, 0);
        foreach ($weekly_rows as $row) {
            $position = 7 - (int) $row['weeks_ago'];
            if ($position >= 0 && $position <= 7) {
                $weekly_units[$position] = (int) $row['units'];
            }
        }

        $chart_labels = array();
        $actual_data = array();
        $forecast_data = array();
        $low_data = array();
        $high_data = array();

        $predicted = $this->forecast_weeks($weekly_units, 4);

        // the 8 real weeks (the label is the first day of that week)
        for ($i = 0; $i < 8; $i++) {
            $weeks_ago = 7 - $i;
            $days_back = ($weeks_ago * 7) + 6;
            $chart_labels[] = date("M j", strtotime("-" . $days_back . " days"));
            $actual_data[] = $weekly_units[$i];

            if ($i == 7) {
                // the forecast line starts where the real line ends
                $forecast_data[] = $weekly_units[$i];
                $low_data[] = $weekly_units[$i];
                $high_data[] = $weekly_units[$i];
            } else {
                $forecast_data[] = null;
                $low_data[] = null;
                $high_data[] = null;
            }
        }

        // the next 4 weeks (about 30 days) are predicted
        for ($i = 0; $i < 4; $i++) {
            $days_ahead = ($i * 7) + 1;
            $chart_labels[] = date("M j", strtotime("+" . $days_ahead . " days"));
            $actual_data[] = null;
            $forecast_data[] = $predicted['mid'][$i];
            $low_data[] = $predicted['low'][$i];
            $high_data[] = $predicted['high'][$i];
        }

        // ---------------------------------------------------------
        // card 3: expected sales next week (same trend line as the chart, but for all sales)
        // ---------------------------------------------------------
        $weekly_sales = array(0, 0, 0, 0, 0, 0, 0, 0);
        foreach (Proc::call('sp_weekly_sales') as $row) {
            $position = 7 - (int) $row['weeks_ago'];
            if ($position >= 0 && $position <= 7) {
                $weekly_sales[$position] = (float) $row['total'];
            }
        }
        $sales_forecast = $this->forecast_weeks($weekly_sales, 1);
        $expected_next_week = $sales_forecast['mid'][0];

        // ---------------------------------------------------------
        // sales by category (top 4 and the rest as "Other")
        // ---------------------------------------------------------
        $cat_colors = array("#0d9488", "#2563eb", "#059669", "#d97706");
        $categories = array();
        $shown_percent = 0;
        for ($i = 0; $i < count($category_rows); $i++) {
            if ($i < 4) {
                $categories[] = array($category_rows[$i]['category_name'], $category_rows[$i]['percent'], $cat_colors[$i]);
                $shown_percent = $shown_percent + $category_rows[$i]['percent'];
            }
        }
        if (count($category_rows) > 4) {
            $other_percent = 100 - $shown_percent;
            if ($other_percent < 0) {
                $other_percent = 0;
            }
            $categories[] = array("Other", $other_percent, "#94a3b8");
        }

        // ---------------------------------------------------------
        // period comparison table
        // ---------------------------------------------------------
        if (count($compare_rows) > 0) {
            $cmp = $compare_rows[0];
        } else {
            $cmp = array("sales_now" => 0, "sales_prev" => 0, "orders_now" => 0, "orders_prev" => 0,
                         "units_now" => 0, "units_prev" => 0, "stockin_now" => 0, "stockin_prev" => 0);
        }

        if ($cmp['orders_now'] > 0) {
            $avg_now = $cmp['sales_now'] / $cmp['orders_now'];
        } else {
            $avg_now = 0;
        }
        if ($cmp['orders_prev'] > 0) {
            $avg_prev = $cmp['sales_prev'] / $cmp['orders_prev'];
        } else {
            $avg_prev = 0;
        }

        // name, this period, last period, value now, value before
        $compare_list = array(
            array("Total Sales", "₱ " . number_format($cmp['sales_now']), "₱ " . number_format($cmp['sales_prev']), $cmp['sales_now'], $cmp['sales_prev']),
            array("Transactions", number_format($cmp['orders_now']), number_format($cmp['orders_prev']), $cmp['orders_now'], $cmp['orders_prev']),
            array("Units Sold", number_format($cmp['units_now']), number_format($cmp['units_prev']), $cmp['units_now'], $cmp['units_prev']),
            array("Avg. Order Value", "₱ " . number_format($avg_now), "₱ " . number_format($avg_prev), $avg_now, $avg_prev),
            array("Stock-In Cost", "₱ " . number_format($cmp['stockin_now']), "₱ " . number_format($cmp['stockin_prev']), $cmp['stockin_now'], $cmp['stockin_prev'])
        );

        // ---------------------------------------------------------
        // inventory value summary
        // ---------------------------------------------------------
        $inventory_total = 0;
        $value_top = array();
        $value_other = 0;
        for ($i = 0; $i < count($value_rows); $i++) {
            $inventory_total = $inventory_total + $value_rows[$i]['total_value'];
            if ($i < 4) {
                $value_top[] = $value_rows[$i];
            } else {
                $value_other = $value_other + $value_rows[$i]['total_value'];
            }
        }

        // ---------------------------------------------------------
        // fast / slow / non-moving medicines
        // ---------------------------------------------------------
        $groups = array(
            "Fast-moving" => array(),
            "Slow-moving" => array(),
            "Non-moving" => array()
        );
        $dead_value = 0;
        foreach ($movement_rows as $row) {
            $groups[$row['movement']][] = $row;
            if ($row['movement'] == "Non-moving") {
                $dead_value = $dead_value + $row['stock_value'];
            }
        }

        // ---------------------------------------------------------
        // one-line takeaways shown under each chart and table
        // ---------------------------------------------------------
        $insights = array();

        $last4 = array_sum(array_slice($weekly_units, -4));
        $forecast_next4 = array_sum($predicted['mid']);
        $insights['forecast'] = $forecast_name . " sold " . number_format($last4) . " units in the last 4 weeks. The next 4 weeks are expected to be about " . number_format($forecast_next4) . " units, and demand looks " . $predicted['direction'] . ".";
        $forecast_note = "How the forecast works: it takes the average of the last 4 weeks and moves it a little by the trend of the last 8 weeks. The shaded area is the usual range (ups and downs of the past weeks). It is an estimate, not a promise.";

        $insights['category'] = "No category sales yet.";
        if (count($categories) > 0) {
            $insights['category'] = $categories[0][0] . " brings in the most money (" . $categories[0][1] . "% of sales).";
        }

        $insights['compare'] = "Not enough data to compare yet.";
        if ($cmp['sales_prev'] > 0) {
            $sales_change = (($cmp['sales_now'] - $cmp['sales_prev']) / $cmp['sales_prev']) * 100;
            $insights['compare'] = "Sales are " . ($sales_change >= 0 ? "up " : "down ") . number_format(abs($sales_change), 1) . "% compared with " . $prev_text . ". Both periods have the same number of days, so the comparison is fair.";
        }

        $insights['value'] = "No stock value yet.";
        if (count($value_rows) > 0 && $inventory_total > 0) {
            $biggest = $value_rows[0];
            foreach ($value_rows as $row) {
                if ($row['total_value'] > $biggest['total_value']) {
                    $biggest = $row;
                }
            }
            $insights['value'] = "₱ " . number_format($inventory_total) . " is tied up in stock. " . $biggest['category_name'] . " holds the most (" . number_format(($biggest['total_value'] / $inventory_total) * 100) . "%).";
        }

        $insights['movement'] = count($groups['Fast-moving']) . " fast, " . count($groups['Slow-moving']) . " slow and " . count($groups['Non-moving']) . " non-moving medicines.";
        if (count($groups['Non-moving']) > 0) {
            $insights['movement'] .= " ₱ " . number_format($dead_value) . " is stuck in medicines nobody bought for 90 days. Buy less of them, or offer a promo.";
        } else {
            $insights['movement'] .= " Every medicine sold at least once in 90 days.";
        }

        $insights['top'] = "No sales yet.";
        if (count($best_rows) > 0) {
            $money_row = $best_rows[0];
            foreach ($best_rows as $row) {
                if ($row['revenue_now'] > $money_row['revenue_now']) {
                    $money_row = $row;
                }
            }
            if ($money_row['medicine_name'] == $best_rows[0]['medicine_name']) {
                $insights['top'] = $best_rows[0]['medicine_name'] . " sells the most units and also earns the most money.";
            } else {
                $insights['top'] = $best_rows[0]['medicine_name'] . " sells the most units, but " . $money_row['medicine_name'] . " earns the most money (₱ " . number_format($money_row['revenue_now']) . ") because each one costs more.";
            }
        }

        // header settings
        $page_title = "Analytics";
        $page_subtitle = "Demand forecasting and sales trend intelligence";
        $current_page = "analytics";


        return view('analytics', compact('kpi', 'period', 'now_label', 'prev_label', 'compare_sub', 'best_rows', 'value_rows', 'best_name', 'best_units', 'forecast_name', 'growth_text', 'growth_class', 'running_out', 'expected_next_week', 'chart_labels', 'actual_data', 'forecast_data', 'low_data', 'high_data', 'forecast_options', 'forecast_id', 'forecast_note', 'insights', 'categories', 'compare_list', 'inventory_total', 'value_top', 'value_other', 'groups', 'dead_value', 'page_title', 'page_subtitle', 'current_page'));
    }
}
