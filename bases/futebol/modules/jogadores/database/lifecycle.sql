CREATE TABLE IF NOT EXISTS player_cycle_closures (
 player_id INT NOT NULL PRIMARY KEY,
 actor_user_id INT NOT NULL,
 closed_at DATETIME NOT NULL,
 player_name VARCHAR(150) NOT NULL,
 INDEX(closed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
