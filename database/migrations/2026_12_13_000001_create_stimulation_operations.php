<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stimulation module — phase 3: operations (plan → execute → approve → evaluate), stages, pumping readings,
 * and the link from chemical consumption back to the operation that used the chemicals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stimulation_operations', function (Blueprint $t) {
            $t->id();
            $t->string('operation_no', 30)->unique();
            $t->string('operation_type', 30)->index();
            $t->string('status', 20)->default('planned')->index();   // planned | in_progress | completed | approved | cancelled
            $t->foreignId('oil_string_id')->constrained('oil_strings')->restrictOnDelete();
            $t->foreignId('equipment_package_id')->constrained()->restrictOnDelete();
            $t->text('objective')->nullable();
            $t->string('formation', 120)->nullable();
            $t->decimal('interval_top_m', 9, 2)->nullable();
            $t->decimal('interval_bottom_m', 9, 2)->nullable();
            $t->unsignedInteger('max_treating_pressure_psi')->nullable();
            $t->decimal('design_rate_bpm', 8, 2)->nullable();
            $t->decimal('displacement_volume_bbl', 10, 2)->nullable(); // volume to reach the interval (drives the wellbore animation)
            $t->date('planned_date')->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->text('summary')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('approved_at')->nullable();
            $t->text('approval_note')->nullable();
            $t->text('return_note')->nullable();
            $t->dateTime('returned_at')->nullable();
            $t->text('cancel_reason')->nullable();
            // evaluation (after the job)
            $t->string('pre_ref', 20)->nullable();
            $t->string('post_ref', 20)->nullable();
            $t->decimal('pre_oil_rate', 10, 2)->nullable();
            $t->decimal('pre_gas_rate', 10, 2)->nullable();
            $t->decimal('pre_water_cut', 6, 2)->nullable();
            $t->decimal('post_oil_rate', 10, 2)->nullable();
            $t->decimal('post_gas_rate', 10, 2)->nullable();
            $t->decimal('post_water_cut', 6, 2)->nullable();
            $t->decimal('skin_before', 8, 2)->nullable();
            $t->decimal('skin_after', 8, 2)->nullable();
            $t->decimal('pi_before', 10, 3)->nullable();
            $t->decimal('pi_after', 10, 3)->nullable();
            $t->string('outcome', 20)->nullable();                    // successful | partial | unsuccessful
            $t->text('evaluation_notes')->nullable();
            $t->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('evaluated_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['oil_string_id', 'started_at']);
            $t->index(['equipment_package_id', 'status']);
        });

        Schema::create('stimulation_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stimulation_operation_id')->constrained('stimulation_operations')->cascadeOnDelete();
            $t->unsignedSmallInteger('seq');
            $t->string('name', 120);
            $t->string('stage_type', 20);
            $t->string('fluid', 160)->nullable();
            $t->foreignId('chemical_id')->nullable()->constrained('chemicals')->nullOnDelete();
            $t->decimal('planned_volume_bbl', 10, 2)->nullable();
            $t->decimal('planned_rate_bpm', 8, 2)->nullable();
            $t->unsignedInteger('planned_max_pressure_psi')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['stimulation_operation_id', 'seq'], 'stim_stage_seq');
        });

        Schema::create('stimulation_readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stimulation_operation_id')->constrained('stimulation_operations')->cascadeOnDelete();
            $t->foreignId('stimulation_stage_id')->nullable()->constrained('stimulation_stages')->nullOnDelete();
            $t->dateTime('recorded_at');
            $t->decimal('treating_pressure_psi', 9, 1);
            $t->decimal('annulus_pressure_psi', 9, 1)->nullable();
            $t->decimal('bhp_psi', 9, 1)->nullable();
            $t->decimal('rate_bpm', 8, 2);
            $t->decimal('cumulative_volume_bbl', 10, 2);
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['stimulation_operation_id', 'recorded_at'], 'stim_reading_time');
        });

        Schema::table('chemical_movements', function (Blueprint $t) {
            $t->foreignId('stimulation_operation_id')->nullable()->after('equipment_package_id')->constrained('stimulation_operations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('chemical_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('stimulation_operation_id'));
        Schema::dropIfExists('stimulation_readings');
        Schema::dropIfExists('stimulation_stages');
        Schema::dropIfExists('stimulation_operations');
    }
};
