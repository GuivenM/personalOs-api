-- Per-user organisation of books (group names, and the word used for "phase").
-- NULL = never customised: accounts that already own books keep the 7 legacy phases.
-- On MariaDB you can write: ADD COLUMN IF NOT EXISTS book_phases TEXT NULL
ALTER TABLE m_w_user_settings ADD COLUMN book_phases TEXT NULL;
