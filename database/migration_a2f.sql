-- Double authentification des administrateurs (application d'authentification, codes TOTP).
-- À importer UNE fois sur une base créée avant cette version (phpMyAdmin > Importer).
-- Ensuite, chaque administrateur et superadministrateur configure son application
-- à sa prochaine connexion : les sessions déjà ouvertes sont fermées.
ALTER TABLE users
    ADD COLUMN totp_secret     VARCHAR(64)     NULL AFTER session_version,
    ADD COLUMN totp_enabled_at DATETIME        NULL AFTER totp_secret,
    ADD COLUMN totp_last_step  BIGINT UNSIGNED NULL AFTER totp_enabled_at;
