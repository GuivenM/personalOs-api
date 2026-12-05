-- Email address of an account (sign-up now asks for it; it is what "forgot password" will use).
-- NULL for accounts created before this migration. UNIQUE ignores NULLs, so old accounts don't collide.
-- Stored lower-case by the API.
ALTER TABLE m_w_users
    ADD COLUMN email VARCHAR(190) NULL,
    ADD UNIQUE KEY uq_users_email (email);
