CREATE TABLE IF NOT EXISTS fuel_fillings (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_user_id INT NOT NULL,
 filled_on DATE NOT NULL,
 odometer INT UNSIGNED NOT NULL,
 liters DECIMAL(9,3) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 full_tank TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 request_key CHAR(32) NOT NULL UNIQUE,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_fuel_owner_odometer (owner_user_id, odometer),
 INDEX idx_fuel_owner_date (owner_user_id, filled_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
