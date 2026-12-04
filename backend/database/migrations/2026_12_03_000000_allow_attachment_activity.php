<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const BASE = "'CREATED','STATUS_CHANGED','ASSIGNED','UNASSIGNED','DEPARTMENT_CHANGED','CATEGORY_CHANGED','PRIORITY_CHANGED','CLOSED','REOPENED'";

    public function up(): void
    {
        $this->allow(self::BASE.",'ATTACHMENT_ADDED'");
    }

    public function down(): void
    {
        // PostgreSQL will reject rollback if attachment history already exists.
        $this->allow(self::BASE);
    }

    private function allow(string $types): void
    {
        DB::statement("ALTER TABLE ticket_activities DROP CONSTRAINT ticket_activities_type_check,
            ADD CONSTRAINT ticket_activities_type_check CHECK (type IN ($types))");
    }
};
