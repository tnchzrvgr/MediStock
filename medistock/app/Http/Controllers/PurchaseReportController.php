<?php

namespace App\Http\Controllers;

use App\Support\Proc;
use Illuminate\Http\Request;

// Purchase Report: how much we bought from each supplier (Admin only)
class PurchaseReportController extends Controller
{
    private function peso($amount)
    {
        return "₱ " . number_format((float) $amount, 2);
    }

    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Manila');

        // the period buttons: 30, 90, 365 days or all (0)
        $days = (int) $request->query('days', 90);
        if (!in_array($days, array(30, 90, 365, 0))) {
            $days = 90;
        }
        if ($days == 0) {
            $period_text = "all time";
            $when = "so far";
        } else {
            $period_text = "the last " . $days . " days";
            $when = "in the last " . $days . " days";
        }

        // ---------- the delivery list (also used for the CSV download) ----------
        $deliveries = Proc::call('sp_purchase_recent', array($days));

        if ($request->query('format') == "csv") {
            $out = fopen("php://temp", "r+");
            fputcsv($out, array("Date received", "Supplier", "Medicine", "Batch", "Quantity", "Unit cost", "Total cost", "Expiry date"));
            foreach ($deliveries as $row) {
                fputcsv($out, array($row['date_received'], $row['supplier_name'], $row['medicine_name'], $row['batch_no'],
                    $row['quantity'], $row['unit_cost'], $row['total_cost'], $row['expiry_date']));
            }
            rewind($out);
            $csv = stream_get_contents($out);
            fclose($out);

            return response($csv, 200, array(
                "Content-Type" => "text/csv; charset=UTF-8",
                "Content-Disposition" => "attachment; filename=purchase_report_" . date("Y-m-d") . ".csv"
            ));
        }

        // ---------- cards ----------
        $kpi_rows = Proc::call('sp_purchase_kpis', array($days));
        if (count($kpi_rows) == 0) {
            abort(500, "No purchase data found. Please run purchase_report.sql in phpMyAdmin first.");
        }
        $kpi = $kpi_rows[0];

        $spent_pill_class = "pill-blue";
        $spent_pill_text = "All stock-in records";
        if ($days > 0) {
            if ($kpi['spent_before'] > 0) {
                $percent = (($kpi['total_spent'] - $kpi['spent_before']) / $kpi['spent_before']) * 100;
                $spent_pill_class = $percent > 0 ? "pill-down" : "pill-up";
                $spent_pill_text = ($percent >= 0 ? "▲ " : "▼ ") . number_format(abs($percent), 1) . "% " . ($percent >= 0 ? "more" : "less") . " than the " . $days . " days before";
            } else {
                $spent_pill_text = "Nothing to compare with yet";
            }
        }

        // ---------- suppliers ----------
        $suppliers = Proc::call('sp_purchase_by_supplier', array($days));
        $spent_total = 0;
        foreach ($suppliers as $row) {
            $spent_total = $spent_total + (float) $row['spent'];
        }

        $supplier_names = array();
        $supplier_spent = array();
        foreach ($suppliers as $row) {
            if ($row['spent'] > 0) {
                $supplier_names[] = $row['supplier_name'];
                $supplier_spent[] = (float) $row['spent'];
            }
        }

        // ---------- purchases per month (the last 6 months, empty months are 0) ----------
        $month_totals = array();
        foreach (Proc::call('sp_purchase_monthly') as $row) {
            $month_totals[$row['month_no']] = (float) $row['spent'];
        }
        $month_labels = array();
        $month_values = array();
        for ($i = 5; $i >= 0; $i--) {
            $month = date("Y-m", strtotime("first day of -" . $i . " months"));
            $month_labels[] = date("M Y", strtotime($month . "-01"));
            $month_values[] = isset($month_totals[$month]) ? $month_totals[$month] : 0;
        }

        // ---------- one-line insights ----------
        $insights = array();

        $insights['suppliers'] = "No purchases " . $when . ".";
        if ($spent_total > 0 && count($suppliers) > 0) {
            $top = $suppliers[0];
            $share = ($top['spent'] / $spent_total) * 100;
            $insights['suppliers'] = $top['supplier_name'] . " is the biggest supplier: " . $this->peso($top['spent']) . " (" . number_format($share) . "% of purchases " . $when . ").";
            if ($share >= 60) {
                $insights['suppliers'] .= " Most of the buying depends on one supplier. If it fails to deliver, the pharmacy may run out of stock.";
            }
        }

        $unused = array();
        foreach ($suppliers as $row) {
            if ($row['deliveries'] == 0 && $row['status'] == "Active") {
                $unused[] = $row['supplier_name'];
            }
        }
        $insights['unused'] = count($unused) > 0 ? "Active suppliers with no delivery " . $when . ": " . implode(", ", $unused) . "." : "";

        $insights['monthly'] = "";
        if (array_sum($month_values) > 0) {
            $best_i = array_search(max($month_values), $month_values);
            $insights['monthly'] = $month_labels[$best_i] . " had the highest purchases (" . $this->peso($month_values[$best_i]) . ").";
        }

        // header settings
        $page_title = "Supplier Purchase Report";
        $page_subtitle = "How much we bought from each supplier";
        $current_page = "reports";

        return view('purchase_report', compact('days', 'period_text', 'kpi', 'spent_pill_class', 'spent_pill_text',
            'suppliers', 'spent_total', 'supplier_names', 'supplier_spent', 'month_labels', 'month_values',
            'deliveries', 'insights', 'page_title', 'page_subtitle', 'current_page'));
    }
}
