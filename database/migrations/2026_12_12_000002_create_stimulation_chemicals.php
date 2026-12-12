<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stimulation module — phase 2: chemicals catalogue, site stock (by batch), append-only movement ledger, supply requests.
 *
 * Stock is held at SITES (towers). A package carries "on-board" stock loaded from a site store for a job.
 * Balances are never stored: they are the sum of the ledger (site_delta / package_delta), so they cannot drift.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chemicals', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 160);
            $t->string('category', 30)->index();
            $t->string('unit', 10);
            $t->string('concentration', 80)->nullable();
            $t->decimal('density_sg', 6, 3)->nullable();
            $t->string('hazard_class', 80)->nullable();
            $t->decimal('reorder_level', 14, 3)->nullable();
            $t->text('storage_notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('chemical_lots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chemical_id')->constrained()->restrictOnDelete();
            $t->foreignId('tower_id')->constrained()->restrictOnDelete();
            $t->string('batch_no', 80);
            $t->date('expires_on')->nullable()->index();
            $t->timestamps();
            $t->unique(['chemical_id', 'tower_id', 'batch_no'], 'chem_lot_unique');
        });

        Schema::create('chemical_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_no', 30)->unique();
            $t->foreignId('tower_id')->constrained()->restrictOnDelete();
            $t->foreignId('equipment_package_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('status', 24)->default('requested')->index();
            $t->date('needed_by')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->text('decision_note')->nullable();
            $t->timestamps();
        });

        Schema::create('chemical_request_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chemical_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('chemical_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
            $t->unique(['chemical_request_id', 'chemical_id'], 'chem_req_line_unique');
        });

        Schema::create('chemical_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chemical_id')->constrained()->restrictOnDelete();
            $t->foreignId('chemical_lot_id')->constrained()->restrictOnDelete();
            $t->foreignId('tower_id')->constrained()->restrictOnDelete();
            $t->foreignId('equipment_package_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('type', 20)->index();            // receipt | load | return | adjustment | consumption
            $t->decimal('quantity', 14, 3);             // always positive; direction lives in the deltas
            $t->decimal('site_delta', 14, 3)->default(0);
            $t->decimal('package_delta', 14, 3)->default(0);
            $t->dateTime('occurred_at')->index();
            $t->string('reference_no', 80)->nullable();   // delivery note / waybill
            $t->string('source_warehouse', 120)->nullable();
            $t->foreignId('chemical_request_line_id')->nullable()->constrained('chemical_request_lines')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['chemical_lot_id', 'tower_id'], 'chem_mv_lot_site');
            $t->index(['equipment_package_id', 'chemical_id'], 'chem_mv_pkg_chem');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chemical_movements');
        Schema::dropIfExists('chemical_request_lines');
        Schema::dropIfExists('chemical_requests');
        Schema::dropIfExists('chemical_lots');
        Schema::dropIfExists('chemicals');
    }
};
