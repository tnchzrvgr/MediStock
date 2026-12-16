-- Combined Settings cleanup and procedure repair for an existing MediStock database.
-- In phpMyAdmin, select the target database before running this file.
-- This script preserves all table rows and does not use a fixed database name.

DROP PROCEDURE IF EXISTS sp_backup_settings;
DROP PROCEDURE IF EXISTS sp_save_security_settings;
DROP PROCEDURE IF EXISTS sp_get_settings;
DROP PROCEDURE IF EXISTS sp_save_settings;
DROP PROCEDURE IF EXISTS sp_reset_settings;

CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY,
    pharmacy_name VARCHAR(100) NOT NULL,
    address VARCHAR(200) NOT NULL,
    contact_number VARCHAR(30) NOT NULL,
    email VARCHAR(100) NOT NULL,
    receipt_header VARCHAR(100) NOT NULL,
    receipt_footer VARCHAR(150) NOT NULL,
    print_receipt TINYINT NOT NULL DEFAULT 1,
    expiry_days INT NOT NULL DEFAULT 30
);

CREATE TABLE IF NOT EXISTS backup_settings (
    id INT PRIMARY KEY,
    schedule VARCHAR(10) NOT NULL DEFAULT 'Daily',
    backup_time TIME NOT NULL DEFAULT '02:00:00',
    keep_last INT NOT NULL DEFAULT 30,
    session_timeout INT NOT NULL DEFAULT 15
);

INSERT IGNORE INTO settings
    (id, pharmacy_name, address, contact_number, email, receipt_header, receipt_footer)
VALUES
    (1, 'MediStock Pharmacy', '123 Main Street, San Pedro, Laguna', '(02) 8123 4567',
     'hello@medistock.ph', 'MediStock Pharmacy · 123 Main Street', 'Thank you! Please keep this receipt.');

INSERT IGNORE INTO backup_settings (id) VALUES (1);

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'backup_settings' AND COLUMN_NAME = 'duplicate_check'),
    'ALTER TABLE backup_settings DROP COLUMN duplicate_check',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'backup_settings' AND COLUMN_NAME = 'input_validation'),
    'ALTER TABLE backup_settings DROP COLUMN input_validation',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'backup_settings' AND COLUMN_NAME = 'require_reason'),
    'ALTER TABLE backup_settings DROP COLUMN require_reason',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'backup_settings' AND COLUMN_NAME = 'admin_void'),
    'ALTER TABLE backup_settings DROP COLUMN admin_void',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'alert_low'),
    'ALTER TABLE settings DROP COLUMN alert_low',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'alert_over'),
    'ALTER TABLE settings DROP COLUMN alert_over',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'alert_expiry'),
    'ALTER TABLE settings DROP COLUMN alert_expiry',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'default_min'),
    'ALTER TABLE settings DROP COLUMN default_min',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

SET @medistock_drop_column_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'default_max'),
    'ALTER TABLE settings DROP COLUMN default_max',
    'SELECT 1'
);
PREPARE medistock_drop_column_stmt FROM @medistock_drop_column_sql;
EXECUTE medistock_drop_column_stmt;
DEALLOCATE PREPARE medistock_drop_column_stmt;

DELIMITER //

CREATE PROCEDURE sp_backup_settings()
BEGIN
    SELECT schedule, backup_time, keep_last, session_timeout
    FROM backup_settings
    WHERE id = 1;
END //

CREATE PROCEDURE sp_save_security_settings(IN p_timeout INT, IN p_by INT)
BEGIN
    UPDATE backup_settings
    SET session_timeout = p_timeout
    WHERE id = 1;

    INSERT INTO activity_log (log_time, user_id, action, details)
    VALUES (NOW(), p_by, 'Settings Changed', CONCAT('Session timeout: ', p_timeout, ' minutes'));
END //

CREATE PROCEDURE sp_get_settings()
BEGIN
    SELECT pharmacy_name, address, contact_number, email, receipt_header, receipt_footer, print_receipt,
           expiry_days
    FROM settings
    WHERE id = 1;
END //

CREATE PROCEDURE sp_save_settings(
    IN p_name VARCHAR(100), IN p_address VARCHAR(200), IN p_contact VARCHAR(30), IN p_email VARCHAR(100),
    IN p_header VARCHAR(100), IN p_footer VARCHAR(150), IN p_print TINYINT,
    IN p_expiry INT,
    IN p_by INT)
BEGIN
    UPDATE settings
    SET pharmacy_name = p_name, address = p_address, contact_number = p_contact, email = p_email,
        receipt_header = p_header, receipt_footer = p_footer, print_receipt = p_print,
        expiry_days = p_expiry
    WHERE id = 1;

    INSERT INTO activity_log (log_time, user_id, action, details)
    VALUES (NOW(), p_by, 'Settings Changed', 'Pharmacy settings updated');
END //

CREATE PROCEDURE sp_reset_settings(IN p_by INT)
BEGIN
    UPDATE settings
    SET pharmacy_name = 'MediStock Pharmacy',
        address = '123 Main Street, San Pedro, Laguna',
        contact_number = '(02) 8123 4567',
        email = 'hello@medistock.ph',
        receipt_header = 'MediStock Pharmacy · 123 Main Street',
        receipt_footer = 'Thank you! Please keep this receipt.',
        print_receipt = 1, expiry_days = 30
    WHERE id = 1;

    INSERT INTO activity_log (log_time, user_id, action, details)
    VALUES (NOW(), p_by, 'Settings Changed', 'Settings reset to defaults');
END //

DELIMITER ;
