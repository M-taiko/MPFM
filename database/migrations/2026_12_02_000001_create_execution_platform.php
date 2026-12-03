<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_plan_task_operators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('plan_tasks')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('assigned_at')->nullable();
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
            $t->unique(['task_id', 'user_id']);
        });
        Schema::create('execution_task_state_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $t->string('from_state');
            $t->string('to_state');
            $t->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $t->string('changed_by_role')->nullable();
            $t->text('notes')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('created_at');
            $t->index(['task_id', 'created_at'], 'exec_state_task_created_idx');
        });
        Schema::create('execution_task_sla_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $t->string('entered_state')->nullable();
            $t->unsignedInteger('sla_duration_hours')->nullable();
            $t->timestamp('expected_completion_at')->nullable();
            $t->timestamp('overdue_detected_at')->nullable();
            $t->timestamp('notification_sent_at')->nullable();
            $t->string('notified_to_role')->nullable();
            $t->unsignedInteger('escalation_level')->default(0);
            $t->timestamp('resolution_at')->nullable();
            $t->text('notes')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['task_id', 'expected_completion_at'], 'exec_sla_task_expected_idx');
        });
        Schema::create('log_imports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('status')->default('queued');
            $t->string('path');
            $t->string('filename');
            $t->string('sha256', 64);
            $t->json('metadata');
            $t->string('result_path')->nullable();
            $t->text('error')->nullable();
            $t->foreignId('well_test_id')->nullable()->constrained()->restrictOnDelete();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
            $t->index(['status', 'updated_at']);
        });
        Schema::create('equipment_certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('test_vessel_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('reference');
            $t->date('issued_on');
            $t->date('expires_on');
            $t->string('path')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['test_vessel_id', 'expires_on']);
        });
        Schema::create('operation_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('operator_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('test_vessel_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->string('title');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('status')->default('confirmed');
            $t->text('handover_notes')->nullable();
            $t->timestamps();
            $t->index(['operator_id', 'starts_at', 'ends_at']);
            $t->index(['test_vessel_id', 'starts_at', 'ends_at']);
        });
        Schema::create('report_revisions', function (Blueprint $t) {
            $t->id();
            $t->string('report_type');
            $t->unsignedBigInteger('report_id');
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->string('decision');
            $t->text('reason')->nullable();
            $t->json('snapshot');
            $t->string('sha256', 64);
            $t->timestamps();
            $t->unique(['report_type', 'report_id', 'revision']);
        });
    }

    public function down(): void
    {
        foreach (['execution_task_sla_histories', 'execution_task_state_histories', 'report_revisions', 'operation_reservations', 'equipment_certificates', 'log_imports', 'legacy_plan_task_operators'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
