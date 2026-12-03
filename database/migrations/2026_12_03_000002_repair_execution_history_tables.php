<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (! Schema::hasTable('execution_task_state_histories')) Schema::create('execution_task_state_histories', function (Blueprint $t) {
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
        if (! Schema::hasTable('execution_task_sla_histories')) Schema::create('execution_task_sla_histories', function (Blueprint $t) {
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

        if (! Schema::hasIndex('execution_task_sla_histories','exec_sla_task_expected_idx')) Schema::table('execution_task_sla_histories', fn(Blueprint $t)=>$t->index(['task_id','expected_completion_at'],'exec_sla_task_expected_idx'));
    }
    public function down(): void {
        // This repairs an earlier installation; retain audit history on rollback.
    }
};
