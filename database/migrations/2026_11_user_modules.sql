-- Optional modules a user has switched on (JSON list, e.g. ["books","journal"]).
-- NULL = never chosen: everything stays visible (existing accounts are unaffected).
-- On MariaDB you can write: ADD COLUMN IF NOT EXISTS modules TEXT NULL
ALTER TABLE m_w_user_settings ADD COLUMN modules TEXT NULL;
