-- Per-user timezone (IANA name, e.g. "Africa/Porto-Novo", "Europe/Paris").
-- NULL = use the server default (APP_TIMEZONE, falls back to Africa/Porto-Novo).
-- On MariaDB you can write: ADD COLUMN IF NOT EXISTS timezone VARCHAR(64) NULL
ALTER TABLE m_w_user_settings ADD COLUMN timezone VARCHAR(64) NULL;
