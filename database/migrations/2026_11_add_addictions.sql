-- Quit tracker ("addictions suivies").
-- No foreign keys on purpose: the existing schema isn't versioned in this repo,
-- so column types of m_w_users.id can't be matched blindly. Ownership is always
-- enforced in the controller (user_id on every query).

CREATE TABLE IF NOT EXISTS m_w_addictions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    started_at  DATETIME     NOT NULL,              -- first day of the very first clean run
    quit_at     DATETIME     NOT NULL,              -- start of the CURRENT clean run (moves on relapse)
    daily_cost  DECIMAL(10,2) NULL,                 -- optional: what it used to cost per day
    active      TINYINT(1)   NOT NULL DEFAULT 1,    -- archived instead of deleted when 0
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_addictions_user (user_id, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS m_w_addiction_logs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    addiction_id INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    type         ENUM('relapse','craving') NOT NULL,
    occurred_at  DATETIME     NOT NULL,
    intensity    TINYINT UNSIGNED NULL,             -- craving only, 1..5
    resisted     TINYINT(1)   NOT NULL DEFAULT 1,   -- craving only
    trigger_note VARCHAR(255) NULL,                 -- what set it off
    note         TEXT         NULL,
    KEY idx_addiction_logs (addiction_id, type, occurred_at),
    KEY idx_addiction_logs_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
