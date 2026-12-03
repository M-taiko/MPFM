<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tv_test_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tv_test_request_id')->constrained('tv_test_requests')->restrictOnDelete();
            $table->foreignId('tv_test_request_well_id')->constrained('tv_test_request_wells')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('batch_id');
            $table->unsignedSmallInteger('batch_row');
            $table->string('payload_hash', 64);
            $table->string('source', 10);
            $table->dateTime('recorded_at'); // UTC; entry and display use well_testing.timezone.
            $table->decimal('oil_rate', 12, 2);
            $table->decimal('gas_rate', 12, 2);
            $table->decimal('water_cut', 5, 2);
            $table->decimal('pressure', 10, 2);
            $table->decimal('temperature', 7, 2);
            $table->decimal('gor', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tv_test_request_id', 'batch_id', 'batch_row'], 'tv_readings_batch_unique');
            $table->index(['tv_test_request_id', 'id'], 'tv_readings_feed');
            $table->index(['tv_test_request_well_id', 'recorded_at'], 'tv_readings_well_time');
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $view = Permission::findOrCreate('view_live_well_tests', 'web');
        Permission::findOrCreate('record_live_well_tests', 'web');
        Role::findOrCreate('dsl', 'web')->givePermissionTo($view);
        foreach (Role::where('guard_name', 'web')->whereIn('name', config('well_testing.viewer_roles'))->get() as $role) {
            $role->givePermissionTo($view);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('tv_test_readings');
        // Preserve roles and permissions: they may already have been assigned to real users.
    }
};
