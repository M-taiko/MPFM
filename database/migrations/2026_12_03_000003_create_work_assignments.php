<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operation_teams', fn (Blueprint $t) => $t->timestamp('archived_at')->nullable()->index());
        Schema::create('work_assignments', function (Blueprint $t) {
            $t->id();
            $t->string('source', 24);
            $t->unsignedBigInteger('source_id');
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->foreignId('team_id')->nullable()->constrained('operation_teams')->restrictOnDelete();
            $t->foreignId('supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('primary_operator_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key')->unique();
            $t->string('fingerprint', 64);
            $t->string('title');
            $t->json('members_snapshot');
            $t->text('reason');
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->index(['source', 'source_id', 'id'], 'work_source_version_idx');
            $t->index(['team_id', 'ended_at']);
            $t->index(['department_id', 'created_at']);
        });
        Schema::create('work_assignment_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_assignment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('job', 30);
            $t->unique(['work_assignment_id', 'user_id'], 'work_assignment_user_unique');
            $t->index(['user_id', 'work_assignment_id'], 'work_user_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_assignment_members');
        Schema::dropIfExists('work_assignments');
        Schema::table('operation_teams', fn (Blueprint $t) => $t->dropColumn('archived_at'));
    }
};
