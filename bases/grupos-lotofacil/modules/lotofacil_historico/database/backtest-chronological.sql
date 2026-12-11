ALTER TABLE lot_lab_backtest_games
    MODIFY COLUMN strategy ENUM('indicadores','aleatorio','perfil_unico','variados_limite') NOT NULL;
