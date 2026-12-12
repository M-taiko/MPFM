<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stimulation module — phase 1 (department, equipment register, package ↔ equipment).
 *
 * Stimulation equipment lives in its own table on purpose: `test_vessels` feeds the
 * well-testing pickers and dashboards, and pumping/acid equipment must never show up there.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('departments')->updateOrInsert(
            ['code' => 'STIMULATION'],
            ['name' => 'Stimulation', 'description' => 'Well stimulation: acidizing, fracturing, nitrogen and coiled-tubing services', 'is_active' => true, 'display_order' => 8, 'updated_at' => now(), 'created_at' => now()]
        );

        Schema::create('stimulation_equipment', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 160);
            $t->string('equipment_type', 30)->index();
            $t->string('manufacturer', 120)->nullable();
            $t->string('equipment_model', 120)->nullable();
            $t->string('serial_number', 120)->nullable()->index();
            $t->decimal('capacity', 12, 2)->nullable();
            $t->string('capacity_unit', 12)->nullable();
            $t->unsignedInteger('max_pressure_psi')->nullable();
            $t->decimal('max_rate_bpm', 8, 2)->nullable();
            $t->unsignedInteger('rated_hhp')->nullable();
            $t->unsignedSmallInteger('year_built')->nullable();
            $t->string('status', 20)->default('active')->index();
            $t->string('certificate_no', 80)->nullable();
            $t->date('certificate_expires_on')->nullable()->index();
            $t->date('last_inspection_on')->nullable();
            $t->date('next_inspection_on')->nullable();
            $t->json('specs')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('package_stimulation_equipment', function (Blueprint $t) {
            $t->id();
            $t->foreignId('equipment_package_id')->constrained()->restrictOnDelete();
            $t->foreignId('stimulation_equipment_id')->constrained('stimulation_equipment')->restrictOnDelete();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['stimulation_equipment_id', 'starts_at', 'ends_at'], 'pkg_stim_equipment_period');
            $t->index(['equipment_package_id', 'ends_at'], 'pkg_stim_package_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_stimulation_equipment');
        Schema::dropIfExists('stimulation_equipment');
        // Keep the department when people or packages already belong to it — they hold foreign keys to it.
        $id = DB::table('departments')->where('code', 'STIMULATION')->value('id');
        if ($id && ! DB::table('equipment_packages')->where('department_id', $id)->exists() && ! DB::table('department_appointments')->where('department_id', $id)->exists()
            && ! DB::table('users')->where('department_id', $id)->exists()) {
            DB::table('departments')->where('id', $id)->delete();
        }
    }
};
