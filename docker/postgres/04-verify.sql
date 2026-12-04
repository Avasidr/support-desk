\set ON_ERROR_STOP on
-- Read-only catalog acceptance checks. Also test a real TCP login denial separately.
\connect support_desk
BEGIN READ ONLY;
DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'support_desk_admin' AND rolsuper AND rolcanlogin)
       OR EXISTS (SELECT FROM pg_roles
                  WHERE rolname IN ('support_desk_owner','support_desk_app','support_desk_test_user')
                    AND (NOT rolcanlogin OR rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls))
       OR EXISTS (SELECT FROM pg_auth_members WHERE member IN
                  ('support_desk_owner'::regrole,'support_desk_app'::regrole,'support_desk_test_user'::regrole))
       OR EXISTS (SELECT FROM pg_database WHERE datname IN ('support_desk','support_desk_test')
                  AND datdba <> 'support_desk_admin'::regrole)
       OR EXISTS (SELECT FROM pg_database WHERE datallowconn AND datname <> 'support_desk'
                  AND (has_database_privilege('support_desk_app',oid,'CONNECT')
                       OR has_database_privilege('support_desk_owner',oid,'CONNECT')))
       OR (SELECT nspowner FROM pg_namespace WHERE nspname = 'public') <> 'support_desk_owner'::regrole THEN
        RAISE EXCEPTION 'Unexpected service identity, membership, database access or owner';
    END IF;
    IF EXISTS (
        SELECT FROM pg_database WHERE datallowconn AND datname <> 'support_desk_test'
          AND has_database_privilege('support_desk_test_user', oid, 'CONNECT')
    ) OR NOT has_database_privilege('support_desk_test_user','support_desk_test','CONNECT') THEN
        RAISE EXCEPTION 'Testing login isolation is incomplete';
    END IF;
    IF has_database_privilege('support_desk_app','support_desk','CREATE')
       OR EXISTS (SELECT FROM pg_namespace WHERE has_schema_privilege('support_desk_app',oid,'CREATE'))
       OR pg_has_role('support_desk_app','support_desk_owner','SET')
       OR pg_has_role('support_desk_app','support_desk_admin','SET')
       OR EXISTS (
           SELECT FROM pg_class WHERE relnamespace = 'public'::regnamespace
             AND relkind IN ('r','S') AND relowner <> 'support_desk_owner'::regrole
       ) THEN
        RAISE EXCEPTION 'Unexpected runtime DDL, ownership or role membership';
    END IF;
    IF NOT has_database_privilege('support_desk_owner','support_desk','CONNECT')
       OR NOT has_database_privilege('support_desk_app','support_desk','CONNECT')
       OR NOT has_schema_privilege('support_desk_app','public','USAGE') THEN
        RAISE EXCEPTION 'Runtime grants do not match the project manifest';
    END IF;
    IF EXISTS (
        SELECT FROM pg_default_acl d CROSS JOIN LATERAL aclexplode(d.defaclacl) a
        WHERE d.defaclrole = 'support_desk_owner'::regrole AND d.defaclobjtype IN ('r','S')
          AND d.defaclnamespace IN (0,'public'::regnamespace) AND a.grantee IN (0,'support_desk_app'::regrole)
    ) THEN
        RAISE EXCEPTION 'Future runtime tables or sequences have automatic grants';
    END IF;
END $$;

-- Check every operation on the baseline tables, including column-only grants.
DO $$
DECLARE
    entry record;
    privilege text;
    column_name name;
    expected boolean;
    allowed_column boolean;
    administration boolean := EXISTS (SELECT FROM public.migrations WHERE migration = '2026_12_04_000000_enable_administration');
BEGIN
    IF administration THEN
        FOREACH privilege IN ARRAY ARRAY['SELECT','INSERT','UPDATE','DELETE','TRUNCATE','REFERENCES','TRIGGER','MAINTAIN'] LOOP
            IF has_table_privilege('support_desk_app','public.administrative_operations',privilege) THEN
                RAISE EXCEPTION 'Unexpected administrative audit privilege: %', privilege;
            END IF;
            IF privilege IN ('SELECT','INSERT','UPDATE','REFERENCES') THEN
                FOR column_name IN SELECT attname FROM pg_attribute WHERE attrelid = 'public.administrative_operations'::regclass
                    AND attnum > 0 AND NOT attisdropped LOOP
                    IF has_column_privilege('support_desk_app','public.administrative_operations',column_name,privilege)
                        <> (privilege = 'INSERT' AND column_name IN ('actor_id','resource','resource_id','operation','changes')) THEN
                        RAISE EXCEPTION 'Unexpected administrative audit column privilege: % %', column_name, privilege;
                    END IF;
                END LOOP;
            END IF;
        END LOOP;
        IF NOT has_sequence_privilege('support_desk_app','public.administrative_operations_id_seq','USAGE')
            OR has_sequence_privilege('support_desk_app','public.administrative_operations_id_seq','SELECT, UPDATE') THEN
            RAISE EXCEPTION 'Unexpected audit sequence privileges';
        END IF;
    END IF;
    FOR entry IN SELECT * FROM (VALUES
        ('departments','SELECT'), ('categories','SELECT'), ('department_support_memberships','SELECT'),
        ('users','SELECT'), ('tickets','SELECT INSERT UPDATE'),
        ('ticket_messages','SELECT INSERT'), ('ticket_activities','SELECT INSERT'), ('ticket_attachments','SELECT INSERT'),
        ('sessions','SELECT INSERT UPDATE DELETE'), ('cache','SELECT INSERT UPDATE DELETE'),
        ('cache_locks','SELECT INSERT UPDATE DELETE'), ('jobs','SELECT INSERT UPDATE DELETE'),
        ('job_batches','SELECT INSERT UPDATE DELETE'), ('failed_jobs','SELECT INSERT UPDATE DELETE'),
        ('notifications','SELECT INSERT UPDATE DELETE'), ('migrations',''), ('password_reset_tokens','')
    ) AS baseline(name, operations) LOOP
        FOREACH privilege IN ARRAY ARRAY['SELECT','INSERT','UPDATE','DELETE','TRUNCATE','REFERENCES','TRIGGER','MAINTAIN'] LOOP
            expected := privilege = ANY(string_to_array(entry.operations,' '));
            IF has_table_privilege('support_desk_app',format('public.%I',entry.name),privilege) <> expected THEN
                RAISE EXCEPTION 'Unexpected table privilege: % %',entry.name,privilege;
            END IF;
            IF NOT expected AND privilege IN ('SELECT','INSERT','UPDATE','REFERENCES') THEN
                FOR column_name IN SELECT attname FROM pg_attribute
                    WHERE attrelid = format('public.%I',entry.name)::regclass AND attnum > 0 AND NOT attisdropped LOOP
                    allowed_column := entry.name = 'users' AND privilege = 'UPDATE'
                           AND column_name IN ('password','remember_token','last_login_at','updated_at');
                    IF administration AND privilege IN ('INSERT','UPDATE') THEN
                        allowed_column := allowed_column OR CASE entry.name
                            WHEN 'users' THEN column_name IN ('department_id','name','email','role','is_active')
                                OR (privilege = 'INSERT' AND column_name IN ('password','created_at','updated_at'))
                                OR (privilege = 'UPDATE' AND column_name IN ('email_verified_at','session_version'))
                            WHEN 'categories' THEN column_name IN ('parent_id','code','name','default_priority','is_active','sort_order','updated_at')
                                OR (privilege = 'INSERT' AND column_name IN ('department_id','created_at'))
                            WHEN 'department_support_memberships' THEN column_name IN ('role','is_active','updated_at')
                                OR (privilege = 'INSERT' AND column_name IN ('department_id','user_id','created_at'))
                            WHEN 'departments' THEN column_name IN ('code','name','color','sort_order','is_active','accepts_tickets','updated_at')
                                OR (privilege = 'INSERT' AND column_name = 'created_at')
                            ELSE false END;
                    END IF;
                    IF has_column_privilege('support_desk_app',format('public.%I',entry.name),column_name,privilege)
                       <> allowed_column THEN
                        RAISE EXCEPTION 'Unexpected column privilege: %.% %',entry.name,column_name,privilege;
                    END IF;
                END LOOP;
            END IF;
        END LOOP;
    END LOOP;
    FOR entry IN SELECT * FROM (VALUES
        ('tickets_id_seq',true), ('ticket_messages_id_seq',true), ('ticket_activities_id_seq',true),
        ('ticket_attachments_id_seq',true), ('jobs_id_seq',true), ('failed_jobs_id_seq',true),
        ('categories_id_seq',administration), ('departments_id_seq',administration), ('users_id_seq',administration),
        ('department_support_memberships_id_seq',administration), ('migrations_id_seq',false)
    ) AS baseline(name, allow_usage) LOOP
        FOREACH privilege IN ARRAY ARRAY['USAGE','SELECT','UPDATE'] LOOP
            IF has_sequence_privilege('support_desk_app',format('public.%I',entry.name),privilege)
               <> (privilege = 'USAGE' AND entry.allow_usage) THEN
                RAISE EXCEPTION 'Unexpected sequence privilege: % %',entry.name,privilege;
            END IF;
        END LOOP;
    END LOOP;
END $$;
COMMIT;

\connect support_desk_test
BEGIN READ ONLY;
DO $$
BEGIN
    IF (SELECT nspowner FROM pg_namespace WHERE nspname = 'public') <> 'support_desk_test_user'::regrole
       OR NOT has_schema_privilege('support_desk_test_user','public','CREATE')
       OR EXISTS (
           SELECT FROM pg_class WHERE relnamespace = 'public'::regnamespace
             AND relkind IN ('r','S') AND relowner <> 'support_desk_test_user'::regrole
       ) THEN
        RAISE EXCEPTION 'Testing cannot manage its own schema';
    END IF;
END $$;
COMMIT;
