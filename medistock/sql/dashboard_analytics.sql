-- =====================================================================
-- MediStock: Dashboard analytics (views + stored procedures)
-- Run in phpMyAdmin: select the medistock database > SQL tab (or Import).
-- Safe to run again. It does NOT change any table or data.
-- Money rules used by every chart:
--   * a voided sale is not counted
--   * returned items are taken out (quantity and amount)
--   * cost = average stock-in cost of the medicine (if it has no stock-in
--     record yet, cost is estimated as 70% of the selling price)
-- =====================================================================

DROP VIEW IF EXISTS v_dash_item_sales;
DROP PROCEDURE IF EXISTS sp_dash_kpis;
DROP PROCEDURE IF EXISTS sp_dash_trend;
DROP PROCEDURE IF EXISTS sp_dash_stock_health;
DROP PROCEDURE IF EXISTS sp_dash_top_sellers;
DROP PROCEDURE IF EXISTS sp_dash_category_sales;
DROP PROCEDURE IF EXISTS sp_dash_payment;
DROP PROCEDURE IF EXISTS sp_dash_profit_leaders;
DROP PROCEDURE IF EXISTS sp_dash_attention;
DROP PROCEDURE IF EXISTS sp_dash_recent_sales;

-- one row per medicine sold in a sale (voids removed, returns subtracted)
CREATE VIEW v_dash_item_sales AS
SELECT
    s.sale_id,
    s.sale_date,
    DATE(s.sale_date) AS sale_day,
    m.medicine_id,
    m.medicine_name,
    c.category_name,
    (si.quantity - IFNULL(r.returned_qty, 0)) AS qty,
    (si.quantity - IFNULL(r.returned_qty, 0)) * si.unit_price AS revenue,
    (si.quantity - IFNULL(r.returned_qty, 0)) * IFNULL(mc.avg_cost, m.unit_price * 0.70) AS cost
FROM sale_items si
JOIN sales s       ON s.sale_id = si.sale_id
JOIN medicines m   ON m.medicine_id = si.medicine_id
JOIN categories c  ON c.category_id = m.category_id
LEFT JOIN sale_status ss ON ss.sale_id = s.sale_id
LEFT JOIN (
    SELECT sale_id, medicine_id, SUM(quantity) AS returned_qty
    FROM sale_returns
    GROUP BY sale_id, medicine_id
) r ON r.sale_id = si.sale_id AND r.medicine_id = si.medicine_id
LEFT JOIN (
    SELECT medicine_id, SUM(quantity * unit_cost) / SUM(quantity) AS avg_cost
    FROM stock_in
    GROUP BY medicine_id
) mc ON mc.medicine_id = si.medicine_id
WHERE IFNULL(ss.status, '') <> 'Voided';

DELIMITER //

-- the KPI cards. p_days = 7, 30 or 90
CREATE PROCEDURE sp_dash_kpis(IN p_days INT)
BEGIN
    SELECT
        (SELECT IFNULL(SUM(total_amount), 0) FROM sales
            WHERE DATE(sale_date) = CURDATE()) AS today_sales,
        (SELECT IFNULL(SUM(total_amount), 0) FROM sales
            WHERE DATE(sale_date) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)) AS yesterday_sales,
        (SELECT COUNT(*) FROM sales
            WHERE DATE(sale_date) = CURDATE() AND total_amount > 0) AS orders_today,

        (SELECT IFNULL(SUM(total_amount), 0) FROM sales
            WHERE DATE(sale_date) >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)) AS sales_now,
        (SELECT IFNULL(SUM(total_amount), 0) FROM sales
            WHERE DATE(sale_date) BETWEEN DATE_SUB(CURDATE(), INTERVAL (2 * p_days - 1) DAY)
                                      AND DATE_SUB(CURDATE(), INTERVAL p_days DAY)) AS sales_before,
        (SELECT COUNT(*) FROM sales
            WHERE DATE(sale_date) >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)
              AND total_amount > 0) AS orders_now,
        (SELECT COUNT(*) FROM sales
            WHERE DATE(sale_date) BETWEEN DATE_SUB(CURDATE(), INTERVAL (2 * p_days - 1) DAY)
                                      AND DATE_SUB(CURDATE(), INTERVAL p_days DAY)
              AND total_amount > 0) AS orders_before,
        (SELECT IFNULL(SUM(qty), 0) FROM v_dash_item_sales
            WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)) AS units_now,

        (SELECT IFNULL(SUM(revenue), 0) FROM v_dash_item_sales
            WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)) AS item_revenue_now,
        (SELECT IFNULL(SUM(revenue - cost), 0) FROM v_dash_item_sales
            WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)) AS profit_now,
        (SELECT IFNULL(SUM(revenue - cost), 0) FROM v_dash_item_sales
            WHERE sale_day BETWEEN DATE_SUB(CURDATE(), INTERVAL (2 * p_days - 1) DAY)
                               AND DATE_SUB(CURDATE(), INTERVAL p_days DAY)) AS profit_before,

        (SELECT IFNULL(SUM(quantity * unit_price), 0) FROM medicines WHERE is_archived = 0) AS inventory_value,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0) AS total_medicines,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0 AND quantity = 0) AS out_of_stock,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0 AND quantity > 0 AND quantity <= reorder_level) AS low_stock,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0 AND quantity > max_stock) AS overstock,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0 AND quantity > 0
            AND expiry_date IS NOT NULL AND expiry_date < CURDATE()) AS expired_items,
        (SELECT COUNT(*) FROM medicines WHERE is_archived = 0 AND quantity > 0
            AND expiry_date IS NOT NULL
            AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)) AS expiring_items,
        (SELECT COUNT(*) FROM stock_adjustments WHERE status = 'Pending') AS pending_adjustments;
END //

-- sales per day for the chart: this period and the period before it
CREATE PROCEDURE sp_dash_trend(IN p_days INT)
BEGIN
    SELECT DATE(sale_date) AS sale_day, SUM(total_amount) AS daily_total, COUNT(*) AS orders
    FROM sales
    WHERE DATE(sale_date) >= DATE_SUB(CURDATE(), INTERVAL (2 * p_days - 1) DAY)
    GROUP BY DATE(sale_date)
    ORDER BY sale_day;
END //

-- how many medicines are in each stock status (donut chart)
CREATE PROCEDURE sp_dash_stock_health()
BEGIN
    SELECT
        CASE
            WHEN quantity = 0 THEN 'Out of Stock'
            WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 'Expired'
            WHEN quantity <= reorder_level THEN 'Low Stock'
            WHEN expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY) THEN 'Expiring Soon'
            WHEN quantity > max_stock THEN 'Overstock'
            ELSE 'In Stock'
        END AS status,
        COUNT(*) AS total
    FROM medicines
    WHERE is_archived = 0
    GROUP BY 1;
END //

-- best sellers by revenue
CREATE PROCEDURE sp_dash_top_sellers(IN p_days INT)
BEGIN
    SELECT medicine_name, SUM(qty) AS units, SUM(revenue) AS revenue
    FROM v_dash_item_sales
    WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)
    GROUP BY medicine_id, medicine_name
    HAVING SUM(qty) > 0
    ORDER BY revenue DESC
    LIMIT 8;
END //

-- revenue and profit per category
CREATE PROCEDURE sp_dash_category_sales(IN p_days INT)
BEGIN
    SELECT category_name, SUM(revenue) AS revenue, SUM(revenue - cost) AS profit
    FROM v_dash_item_sales
    WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)
    GROUP BY category_name
    HAVING SUM(revenue) > 0
    ORDER BY revenue DESC;
END //

-- payment methods
CREATE PROCEDURE sp_dash_payment(IN p_days INT)
BEGIN
    SELECT payment_method, SUM(total_amount) AS total, COUNT(*) AS orders
    FROM sales
    WHERE DATE(sale_date) >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)
      AND total_amount > 0
    GROUP BY payment_method
    ORDER BY total DESC;
END //

-- medicines that bring the most profit
CREATE PROCEDURE sp_dash_profit_leaders(IN p_days INT)
BEGIN
    SELECT medicine_name,
           SUM(revenue - cost) AS profit,
           ROUND(SUM(revenue - cost) / NULLIF(SUM(revenue), 0) * 100, 1) AS margin
    FROM v_dash_item_sales
    WHERE sale_day >= DATE_SUB(CURDATE(), INTERVAL (p_days - 1) DAY)
    GROUP BY medicine_id, medicine_name
    HAVING SUM(revenue) > 0
    ORDER BY profit DESC
    LIMIT 5;
END //

-- medicines that need attention: out, expired, low, expiring soon
CREATE PROCEDURE sp_dash_attention()
BEGIN
    SELECT medicine_name, quantity, unit, expiry_date, status
    FROM (
        SELECT medicine_name, quantity, unit, expiry_date,
            CASE
                WHEN quantity = 0 THEN 'Out of Stock'
                WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 'Expired'
                WHEN quantity <= reorder_level THEN 'Low Stock'
                WHEN expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY) THEN 'Expiring Soon'
                ELSE 'OK'
            END AS status,
            CASE
                WHEN quantity = 0 THEN 1
                WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 2
                WHEN quantity <= reorder_level THEN 3
                WHEN expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY) THEN 4
                ELSE 9
            END AS severity
        FROM medicines
        WHERE is_archived = 0
    ) t
    WHERE severity < 9
    ORDER BY severity, quantity, expiry_date
    LIMIT 7;
END //

-- latest sales
CREATE PROCEDURE sp_dash_recent_sales()
BEGIN
    SELECT s.order_no, s.customer_name, s.total_amount, s.payment_method, s.sale_date,
           IFNULL(u.full_name, '-') AS cashier,
           IFNULL(ss.status, 'Completed') AS status
    FROM sales s
    LEFT JOIN users u ON u.user_id = s.cashier_id
    LEFT JOIN sale_status ss ON ss.sale_id = s.sale_id
    ORDER BY s.sale_date DESC, s.sale_id DESC
    LIMIT 6;
END //

DELIMITER ;
