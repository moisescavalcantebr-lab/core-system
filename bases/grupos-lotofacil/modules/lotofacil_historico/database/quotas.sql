ALTER TABLE lot_group_draws
    ADD COLUMN participation_mode ENUM('members','quotas') NOT NULL DEFAULT 'members';

ALTER TABLE lot_group_games
    ADD COLUMN quota_number TINYINT UNSIGNED NULL,
    ADD COLUMN legacy_member_id INT GENERATED ALWAYS AS (IF(quota_number IS NULL, member_id, NULL)) STORED,
    ADD COLUMN legacy_user_id INT GENERATED ALWAYS AS (IF(quota_number IS NULL, user_id, NULL)) STORED,
    DROP INDEX lot_draw_member,
    DROP INDEX lot_draw_user,
    ADD UNIQUE KEY lot_draw_member (draw_id, legacy_member_id),
    ADD UNIQUE KEY lot_draw_user (draw_id, legacy_user_id),
    ADD UNIQUE KEY lot_draw_quota (draw_id, quota_number),
    ADD INDEX lot_draw_user_lookup (draw_id, user_id);

ALTER TABLE lot_lab_ticket_orders
    ADD COLUMN quota_number TINYINT UNSIGNED NULL,
    ADD COLUMN active_quota_number TINYINT UNSIGNED GENERATED ALWAYS AS (IF(status='canceled', NULL, quota_number)) STORED,
    MODIFY COLUMN active_user_id INT GENERATED ALWAYS AS (IF(status='canceled' OR quota_number IS NOT NULL, NULL, user_id)) STORED,
    ADD UNIQUE KEY lot_lab_order_quota (draw_id, active_quota_number);
