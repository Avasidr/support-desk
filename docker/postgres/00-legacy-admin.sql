\set ON_ERROR_STOP on
-- Existing inventoried volume only. New clusters bootstrap this role via Compose.
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'postgres' OR session_user <> 'support_desk'
       OR NOT (SELECT rolsuper FROM pg_roles WHERE rolname = session_user) THEN
        RAISE EXCEPTION 'Expected the inventoried bootstrap administrator in postgres';
    END IF;
END $$;
CREATE ROLE support_desk_admin LOGIN SUPERUSER;
COMMIT;
-- Use \password support_desk_admin and verify independent TCP access before proceeding.
