-- One-time codes for "forgot password". The 6-digit code is emailed (PHP mail()) and only its
-- HMAC is stored. Codes last 15 minutes, allow 5 wrong tries, and are deleted once used.
-- Account deletion clears this table through its user_id column.
CREATE TABLE IF NOT EXISTS m_w_password_resets (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    code_hash  CHAR(64)     NOT NULL,
    attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME     NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_password_resets_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
