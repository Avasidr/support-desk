\set ON_ERROR_STOP on
DO $$
BEGIN
    IF session_user <> 'support_desk_admin' OR current_database() <> 'postgres' THEN
        RAISE EXCEPTION 'Expected the project administrator in postgres';
    END IF;
    IF EXISTS (SELECT FROM pg_database WHERE datallowconn AND datname NOT IN
        ('postgres','template1','support_desk','support_desk_test')) THEN
        RAISE EXCEPTION 'Unexpected connectable database. Review the dedicated cluster inventory.';
    END IF;
    IF EXISTS (SELECT FROM pg_roles WHERE rolname IN ('support_desk_app','support_desk_owner','support_desk_test_user')
               AND (rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls))
       OR EXISTS (SELECT FROM pg_auth_members WHERE member IN
               ('support_desk_app'::regrole,'support_desk_owner'::regrole,'support_desk_test_user'::regrole)) THEN
        RAISE EXCEPTION 'Unexpected privileges or memberships on project login roles';
    END IF;
END $$;

-- CREATE DATABASE cannot run inside a transaction. Resume safely if one creation failed.
SELECT format('CREATE DATABASE %I OWNER support_desk_admin', name)
FROM (VALUES ('support_desk'), ('support_desk_test')) AS databases(name)
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = name)
\gexec

BEGIN;
ALTER DATABASE support_desk OWNER TO support_desk_admin;
ALTER DATABASE support_desk_test OWNER TO support_desk_admin;
REVOKE ALL ON DATABASE support_desk, support_desk_test, postgres, template1
    FROM PUBLIC, support_desk_owner, support_desk_app, support_desk_test_user;
GRANT CONNECT ON DATABASE support_desk TO support_desk_owner, support_desk_app;
GRANT CONNECT ON DATABASE support_desk_test TO support_desk_test_user;
COMMIT;

\connect support_desk
\set object_owner support_desk_owner
\ir schema.sql
\connect support_desk_test
\set object_owner support_desk_test_user
\ir schema.sql

\connect postgres
BEGIN;
ALTER ROLE support_desk_owner LOGIN;
ALTER ROLE support_desk_app LOGIN;
ALTER ROLE support_desk_test_user LOGIN;
COMMIT;
