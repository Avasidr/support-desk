\set ON_ERROR_STOP on
-- Included once per project database by 02-databases.sql.
BEGIN;
SELECT session_user = 'support_desk_admin' AND
    (current_database(), :'object_owner') IN (
        ('support_desk','support_desk_owner'), ('support_desk_test','support_desk_test_user')
    ) AS correct_target
\gset
\if :correct_target
\else
    DO $$ BEGIN RAISE EXCEPTION 'Wrong schema migration target'; END $$;
\endif

ALTER SCHEMA public OWNER TO :"object_owner";
REVOKE ALL ON SCHEMA public FROM PUBLIC, support_desk_app;
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC, support_desk_app;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, support_desk_app;

-- Change only application tables and sequences in the inventoried schema.
SELECT format('ALTER TABLE %I.%I OWNER TO %I', n.nspname, c.relname, :'object_owner')
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind IN ('r','p') AND c.relowner <> :'object_owner'::regrole
\gexec
SELECT format('ALTER SEQUENCE %I.%I OWNER TO %I', n.nspname, c.relname, :'object_owner')
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind = 'S' AND c.relowner <> :'object_owner'::regrole
\gexec

-- Keep future objects private. Apply explicit runtime grants in the migration that needs them.
ALTER DEFAULT PRIVILEGES FOR ROLE :"object_owner" REVOKE ALL ON TABLES FROM PUBLIC, support_desk_app;
ALTER DEFAULT PRIVILEGES FOR ROLE :"object_owner" REVOKE ALL ON SEQUENCES FROM PUBLIC, support_desk_app;
ALTER DEFAULT PRIVILEGES FOR ROLE :"object_owner" IN SCHEMA public REVOKE ALL ON TABLES FROM PUBLIC, support_desk_app;
ALTER DEFAULT PRIVILEGES FOR ROLE :"object_owner" IN SCHEMA public REVOKE ALL ON SEQUENCES FROM PUBLIC, support_desk_app;
COMMIT;
