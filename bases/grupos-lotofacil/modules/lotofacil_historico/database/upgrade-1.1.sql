ALTER TABLE lot_lab_virtual_games
    MODIFY COLUMN strategy ENUM('indicadores','aleatorio','manual') NOT NULL,
    ADD UNIQUE KEY unique_contest_numbers (target_contest, numbers);
