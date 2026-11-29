\set ON_ERROR_STOP on
-- Run once on a dedicated project cluster. Name collisions abort the transaction.
BEGIN;
DO $$
BEGIN
    IF session_user <> 'support_desk_admin' OR current_database() <> 'postgres' THEN
        RAISE EXCEPTION 'Expected the project administrator in postgres';
    END IF;
END $$;
-- Keep all three roles offline until database and schema ACLs are in place.
CREATE ROLE support_desk_owner NOLOGIN NOINHERIT;
CREATE ROLE support_desk_app NOLOGIN NOINHERIT;
CREATE ROLE support_desk_test_user NOLOGIN NOINHERIT;
COMMIT;
-- Set distinct passwords separately with psql \password over a trusted connection.
