-- Monthly recap, generated once per user, month and language, then reused.
-- Without this table the recap still works, but the AI text is regenerated at each opening.
CREATE TABLE IF NOT EXISTS m_w_recaps (
    user_id    INT UNSIGNED NOT NULL,
    month      CHAR(7)      NOT NULL,              -- 'YYYY-MM'
    lang       CHAR(2)      NOT NULL,              -- 'en' | 'fr'
    payload    MEDIUMTEXT   NOT NULL,              -- the JSON sent to the app
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, month, lang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
