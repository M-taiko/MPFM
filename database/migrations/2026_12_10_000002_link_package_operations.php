<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operation_teams', fn (Blueprint $t) => $t->foreignId('equipment_package_id')->nullable()->unique()->constrained('equipment_packages')->restrictOnDelete());
        Schema::table('crew_change_requests', fn (Blueprint $t) => $t->foreignId('target_package_id')->nullable()->constrained('equipment_packages')->restrictOnDelete());
        Schema::table('package_assignments', fn (Blueprint $t) => $t->json('capabilities')->nullable());
        Schema::table('test_vessels', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->constrained()->restrictOnDelete());
        $role = DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')->first();
        if ($role && ! DB::table('roles')->where('name', 'super_admin')->where('guard_name', 'web')->exists()) {
            DB::table('roles')->where('id', $role->id)->update(['name' => 'super_admin']);
        }
    }

    public function down(): void
    {
        Schema::table('test_vessels', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::table('package_assignments', fn (Blueprint $t) => $t->dropColumn('capabilities'));
        Schema::table('crew_change_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('target_package_id'));
        Schema::table('operation_teams', function (Blueprint $t) {
            $t->dropForeign(['equipment_package_id']);
            $t->dropUnique(['equipment_package_id']);
            $t->dropColumn('equipment_package_id');
        });
    }
};
