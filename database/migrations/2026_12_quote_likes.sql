-- Quotes a user liked from the dashboard (their own book quotes or the online quote of the hour).
-- The text is copied here because online quotes live nowhere else.
-- quote_key = sha1 of the normalised text (see Helpers\QuoteLikes::key): one like per quote per user.
-- No foreign key on purpose, like the other tables (the base schema isn't versioned in this repo):
-- ownership is enforced by user_id in every query, and account deletion must clear this table too.
CREATE TABLE IF NOT EXISTS m_w_quote_likes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    quote_key  CHAR(40)     NOT NULL,
    text       TEXT         NOT NULL,
    source     VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_quote_likes_user_key (user_id, quote_key),
    KEY idx_quote_likes_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
