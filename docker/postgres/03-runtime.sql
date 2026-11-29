\set ON_ERROR_STOP on
-- Apply at the eleven-migration baseline, before later migrations change these grants.
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'support_desk' OR current_user NOT IN ('support_desk_owner','support_desk_admin') THEN
        RAISE EXCEPTION 'Expected the development owner or project administrator in support_desk';
    END IF;
    IF (SELECT array_agg(migration::text ORDER BY migration) FROM public.migrations)
       IS DISTINCT FROM ARRAY[
           '0001_01_01_000000_create_departments_table', '0001_01_01_000001_create_users_table',
           '0001_01_01_000002_create_cache_table', '0001_01_01_000003_create_jobs_table',
           '0001_01_01_000004_create_department_support_memberships_table', '0001_01_01_000005_create_categories_table',
           '0001_01_01_000006_create_tickets_table', '0001_01_01_000007_create_ticket_messages_table',
           '0001_01_01_000008_create_ticket_activities_table', '0001_01_01_000009_create_ticket_attachments_table',
           '0001_01_01_000010_create_notifications_table'
       ] THEN
        RAISE EXCEPTION 'Apply baseline grants only at the original eleven migrations';
    END IF;
END $$;
GRANT USAGE ON SCHEMA public TO support_desk_app;
GRANT SELECT ON public.departments, public.categories, public.department_support_memberships, public.users TO support_desk_app;
GRANT UPDATE (password, remember_token, last_login_at, updated_at) ON public.users TO support_desk_app;
GRANT SELECT, INSERT, UPDATE ON public.tickets TO support_desk_app;
GRANT SELECT, INSERT ON public.ticket_messages, public.ticket_activities, public.ticket_attachments TO support_desk_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON public.sessions, public.cache, public.cache_locks,
    public.jobs, public.job_batches, public.failed_jobs, public.notifications TO support_desk_app;
GRANT USAGE ON SEQUENCE public.tickets_id_seq, public.ticket_messages_id_seq, public.ticket_activities_id_seq,
    public.ticket_attachments_id_seq, public.jobs_id_seq, public.failed_jobs_id_seq TO support_desk_app;
COMMIT;
