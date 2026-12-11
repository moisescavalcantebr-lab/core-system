CREATE TABLE IF NOT EXISTS lot_lab_evolution_states (
    catalog_version INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    last_contest INT UNSIGNED NOT NULL,
    history_hash CHAR(64) NOT NULL,
    state_json JSON NOT NULL,
    PRIMARY KEY (catalog_version, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lot_lab_evolution_events (
    catalog_version INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    contest_number INT UNSIGNED NOT NULL,
    events_json JSON NOT NULL,
    PRIMARY KEY (catalog_version, revision, contest_number),
    FOREIGN KEY (catalog_version, revision) REFERENCES lot_lab_evolution_states(catalog_version, revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
