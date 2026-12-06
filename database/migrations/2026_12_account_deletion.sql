-- Account deletion with a grace period.
-- Asking to delete only schedules it (deletion_scheduled_at); logging in and tapping "Keep my account"
-- cancels it; php cron/purge_deleted_accounts.php removes accounts once the date has passed.
ALTER TABLE m_w_users
    ADD COLUMN deletion_requested_at DATETIME NULL,
    ADD COLUMN deletion_scheduled_at DATETIME NULL,
    ADD KEY idx_users_deletion (deletion_scheduled_at);

-- What survives a deleted account, with NO link to the person (no user_id, no username, no email).
-- Do not add a user_id column to these tables: account deletion only sweeps tables that have one.

-- Quotes that were liked, with how many accounts liked them.
CREATE TABLE IF NOT EXISTS m_w_anon_quote_likes (
    quote_key  CHAR(40)     NOT NULL PRIMARY KEY,
    text       TEXT         NOT NULL,
    source     VARCHAR(255) NOT NULL DEFAULT '',
    likes      INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One coarse row per deleted account: months only, no exact dates.
CREATE TABLE IF NOT EXISTS m_w_deleted_accounts_stats (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    joined_month  DATE         NULL,
    deleted_month DATE         NOT NULL,
    modules       VARCHAR(255) NULL,      -- JSON list of enabled modules
    blocks_done   INT UNSIGNED NOT NULL DEFAULT 0,
    quotes_liked  INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
