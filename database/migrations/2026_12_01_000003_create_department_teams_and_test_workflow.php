<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_appointments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->string('job', 30);
            $t->timestamps();
            $t->unique(['user_id', 'department_id']);
        });
        Schema::create('operation_teams', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->foreignId('supervisor_id')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('operation_team_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operation_team_id')->constrained('operation_teams')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('job', 30);
            $t->json('capabilities');
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'released_at']);
        });
        Schema::create('operation_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('event');
            $t->string('subject_type');
            $t->unsignedBigInteger('subject_id');
            $t->json('details');
            $t->timestamps();
        });
        Schema::table('tv_test_request_wells', function (Blueprint $t) {
            $t->foreignId('supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('operator_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('assistant_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('team_id')->nullable()->constrained('operation_teams')->restrictOnDelete();
        });
        Schema::create('tv_choke_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tv_test_request_well_id')->constrained('tv_test_request_wells')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->decimal('choke_64ths', 8, 3);
            $t->dateTime('started_at');
            $t->dateTime('ended_at')->nullable();
            $t->string('label');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('tv_choke_simulations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tv_test_request_well_id')->constrained('tv_test_request_wells')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('model');
            $t->json('inputs');
            $t->json('results');
            $t->timestamps();
        });
        Schema::table('tv_test_readings', function (Blueprint $t) {
            $t->foreignId('choke_step_id')->nullable()->constrained('tv_choke_steps')->restrictOnDelete();
            foreach (['api_gravity', 'bsw', 'gas_sg', 'water_sg'] as $c) {
                $t->decimal($c, 9, 4)->nullable();
            }
        });
        Schema::table('test_vessel_tests', function (Blueprint $t) {
            foreach (['api_gravity', 'bsw', 'gas_sg', 'water_sg'] as $c) {
                $t->decimal($c, 9, 4)->nullable();
            }$t->json('reading_selection')->nullable();
        });
        foreach (config('operations.departments') as $code => $name) {
            DB::table('departments')->updateOrInsert(['code' => $code], ['name' => $name, 'is_active' => true, 'updated_at' => now()]);
        }
        // Migrate only explicit departmental supervisor roles. Global privileges stay in their existing roles.
        foreach (['mpfm_supervisor' => 'MPFM', 'well_testing_supervisor' => 'WELL_TESTING', 'well_integrity_supervisor' => 'WELL_INTEGRITY'] as $role => $code) {
            $dept = DB::table('departments')->where('code', $code)->value('id');
            $ids = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->where('roles.name', $role)->where('model_type', App\Models\User::class)->pluck('model_id');
            foreach ($ids as $id) {
                DB::table('department_appointments')->insertOrIgnore(['user_id' => $id, 'department_id' => $dept, 'job' => 'supervisor', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('test_vessel_tests', fn (Blueprint $t) => $t->dropColumn(['api_gravity', 'bsw', 'gas_sg', 'water_sg', 'reading_selection']));
        Schema::table('tv_test_readings', function (Blueprint $t) {
            $t->dropConstrainedForeignId('choke_step_id');
            $t->dropColumn(['api_gravity', 'bsw', 'gas_sg', 'water_sg']);
        });
        Schema::dropIfExists('tv_choke_simulations');
        Schema::dropIfExists('tv_choke_steps');
        Schema::table('tv_test_request_wells', function (Blueprint $t) {
            foreach (['supervisor_id', 'operator_id', 'assistant_id', 'team_id'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
        });
        foreach (['operation_audits', 'operation_team_members', 'operation_teams', 'department_appointments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
