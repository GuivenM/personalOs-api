-- Quotes the user typed in themselves (not tied to a book, not liked from the dashboard).
-- They are listed with the liked quotes and join the user's own quotes in the dashboard rotation.
-- Kept apart from m_w_quote_likes on purpose: liked quotes survive anonymously after an account
-- is deleted, what a person wrote themselves must not. Account deletion clears this table
-- through user_id, and the anonymous archive never reads it.
CREATE TABLE IF NOT EXISTS m_w_custom_quotes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    text       TEXT         NOT NULL,
    source     VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_custom_quotes_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
