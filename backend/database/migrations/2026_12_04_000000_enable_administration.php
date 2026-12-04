<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->bigInteger('session_version')->default(0));
        Schema::create('administrative_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('resource', 24);
            $table->bigInteger('resource_id');
            $table->string('operation', 24);
            $table->jsonb('changes');
            $table->timestampTz('created_at')->useCurrent();
        });

        if (DB::scalar('SELECT current_database()') === 'support_desk_test') {
            return;
        }

        DB::unprepared(<<<'SQL'
            GRANT INSERT (department_id,name,email,password,role,is_active,created_at,updated_at),
                UPDATE (name,email,email_verified_at,department_id,role,is_active,session_version) ON users TO support_desk_app;
            GRANT INSERT (code,name,color,sort_order,is_active,accepts_tickets,created_at,updated_at),
                UPDATE (code,name,color,sort_order,is_active,accepts_tickets,updated_at) ON departments TO support_desk_app;
            GRANT INSERT (department_id,parent_id,code,name,default_priority,is_active,sort_order,created_at,updated_at),
                UPDATE (parent_id,code,name,default_priority,is_active,sort_order,updated_at) ON categories TO support_desk_app;
            GRANT INSERT (user_id,department_id,role,is_active,created_at,updated_at),
                UPDATE (role,is_active,updated_at) ON department_support_memberships TO support_desk_app;
            GRANT INSERT (actor_id,resource,resource_id,operation,changes) ON administrative_operations TO support_desk_app;
            GRANT USAGE ON SEQUENCE users_id_seq, departments_id_seq, categories_id_seq,
                department_support_memberships_id_seq, administrative_operations_id_seq TO support_desk_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Administrative audit history requires a forward migration.');
    }
};
